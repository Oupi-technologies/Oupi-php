<?php

declare(strict_types=1);

namespace Oupi\SDK;

use Oupi\SDK\Exceptions\{AuthException, CreditsException, OupiException, RateLimitException, ValidationException};
use Generator;

class HttpClient
{
    private const DEFAULT_BASE_URL = 'https://api.oupi.ai/v1';
    private const DEFAULT_TIMEOUT = 60;
    private const MAX_RETRIES = 3;

    private string $apiKey;
    private string $baseUrl;
    private int $timeout;
    private int $maxRetries;

    public function __construct(
        string $apiKey,
        ?string $baseUrl = null,
        int $timeout = self::DEFAULT_TIMEOUT,
        int $maxRetries = self::MAX_RETRIES,
    ) {
        if (empty($apiKey)) {
            throw new AuthException('API key is required. Get yours at https://app.oupi.ai/api-keys');
        }

        $this->apiKey = $apiKey;
        $this->baseUrl = rtrim($baseUrl ?? self::DEFAULT_BASE_URL, '/');
        $this->timeout = $timeout;
        $this->maxRetries = $maxRetries;
    }

    private function headers(): array
    {
        return [
            'Authorization: Bearer ' . $this->apiKey,
            'Content-Type: application/json',
            'Accept: application/json',
            'User-Agent: oupi-php/1.0.0',
        ];
    }

    private function handleError(int $statusCode, array $body): void
    {
        $message = $body['message'] ?? $body['error'] ?? "HTTP {$statusCode}";

        match (true) {
            $statusCode === 401, $statusCode === 403 => throw new AuthException($message),
            $statusCode === 419 => throw new CreditsException($message),
            $statusCode === 422 => throw new ValidationException($message, $body['errors'] ?? []),
            $statusCode === 429 => throw new RateLimitException($message, $body['retry_after'] ?? null),
            default => throw new OupiException($message, $statusCode, $body),
        };
    }

    public function request(string $method, string $path, ?array $data = null, ?array $params = null): array
    {
        $url = $this->baseUrl . $path;
        if ($params) {
            $filtered = array_filter($params, fn($v) => $v !== null);
            if ($filtered) {
                $url .= '?' . http_build_query($filtered);
            }
        }

        $lastError = null;

        for ($attempt = 0; $attempt < $this->maxRetries; $attempt++) {
            $ch = curl_init($url);
            curl_setopt_array($ch, [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_HTTPHEADER     => $this->headers(),
                CURLOPT_TIMEOUT        => $this->timeout,
                CURLOPT_CUSTOMREQUEST  => $method,
                CURLOPT_FOLLOWLOCATION => true,
            ]);

            if ($data !== null) {
                curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($data));
            }

            $response = curl_exec($ch);
            $statusCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
            $curlError = curl_error($ch);
            curl_close($ch);

            if ($curlError) {
                throw new OupiException("Connection error: {$curlError}");
            }

            if ($statusCode === 429 || $statusCode >= 500) {
                $lastError = ['status' => $statusCode, 'body' => json_decode($response, true) ?: []];
                $wait = (int) (1000000 * pow(2, $attempt)); // microseconds
                usleep($wait);
                continue;
            }

            $body = json_decode($response, true) ?: [];

            if ($statusCode >= 400) {
                $this->handleError($statusCode, $body);
            }

            return $body;
        }

        if ($lastError) {
            $this->handleError($lastError['status'], $lastError['body']);
        }

        throw new OupiException('Max retries exceeded');
    }

    public function get(string $path, ?array $params = null): array
    {
        return $this->request('GET', $path, null, $params);
    }

    public function post(string $path, ?array $data = null): array
    {
        return $this->request('POST', $path, $data);
    }

    public function put(string $path, ?array $data = null): array
    {
        return $this->request('PUT', $path, $data);
    }

    public function patch(string $path, ?array $data = null): array
    {
        return $this->request('PATCH', $path, $data);
    }

    public function delete(string $path, ?array $data = null): array
    {
        return $this->request('DELETE', $path, $data);
    }

    /**
     * SSE streaming request. Yields text chunks.
     *
     * @return Generator<string>
     */
    public function stream(string $path, array $data): Generator
    {
        $url = $this->baseUrl . $path;

        $ch = curl_init($url);
        $headers = $this->headers();
        $headers[] = 'Accept: text/event-stream';

        $buffer = '';

        curl_setopt_array($ch, [
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => json_encode($data),
            CURLOPT_HTTPHEADER     => $headers,
            CURLOPT_TIMEOUT        => $this->timeout * 3,
            CURLOPT_RETURNTRANSFER => false,
            CURLOPT_WRITEFUNCTION  => function ($ch, $chunk) use (&$buffer) {
                $buffer .= $chunk;
                return strlen($chunk);
            },
        ]);

        curl_exec($ch);
        curl_close($ch);

        foreach (explode("\n", $buffer) as $line) {
            $line = trim($line);
            if (empty($line)) continue;

            if (str_starts_with($line, 'data: ')) {
                $payload = substr($line, 6);
                if ($payload === '[DONE]') return;

                try {
                    $parsed = json_decode($payload, true, 512, JSON_THROW_ON_ERROR);
                    if (isset($parsed['choices'][0]['delta']['content'])) {
                        yield $parsed['choices'][0]['delta']['content'];
                    } elseif (isset($parsed['text'])) {
                        yield $parsed['text'];
                    } else {
                        yield $payload;
                    }
                } catch (\JsonException) {
                    yield $payload;
                }
            }
        }
    }
}

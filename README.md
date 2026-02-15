# OUPI SDK for PHP

<p align="center">
  <img src="https://oupi.ai/images/logo-dark.svg" alt="OUPI" width="120">
  <br>
  <strong>Unified access to 40+ AI models through one European-hosted API.</strong>
  <br>
  <a href="https://docs.oupi.ai">Documentation</a> · <a href="https://api.oupi.ai/docs">API Reference</a> · <a href="https://app.oupi.ai">Dashboard</a>
</p>

---

[![Packagist Version](https://img.shields.io/packagist/v/oupi/sdk)](https://packagist.org/packages/oupi/sdk)
[![PHP 8.1+](https://img.shields.io/badge/php-8.1+-blue.svg)](https://www.php.net/)
[![License: MIT](https://img.shields.io/badge/License-MIT-green.svg)](LICENSE)

## Why OUPI?

- **One API, 40+ models** — GPT-4o, Claude, Gemini, DeepSeek, Mistral, Llama…
- **PHP 8.1+ with typed exceptions** — Modern PHP, enums, generators
- **Laravel-friendly** — Works standalone or with any framework
- **SSE Streaming** — Real-time responses via PHP generators
- **European-hosted** — GDPR-compliant, data stays in Europe
- **cURL only** — No Guzzle or other HTTP library required

## Installation

```bash
composer require oupi/sdk
```

Or install from GitHub (add to `composer.json`):

```json
{
    "repositories": [
        { "type": "vcs", "url": "https://github.com/oupi-tech/oupi-php" }
    ],
    "require": {
        "oupi/sdk": "dev-main"
    }
}
```

## Quick Start

```php
use Oupi\SDK\OupiClient;

$client = new OupiClient('your-api-token');

$response = $client->chat()->create('gpt-4o-mini', [
    ['role' => 'user', 'content' => 'What is the capital of France?']
]);

echo $response['choices'][0]['message']['content'];
```

## Features

### Chat Completions (OpenAI-compatible)

```php
$response = $client->chat()->create('claude-sonnet-4-5-20250929', [
    ['role' => 'system', 'content' => 'You are a helpful assistant.'],
    ['role' => 'user', 'content' => 'Explain quantum computing simply.'],
], [
    'temperature' => 0.7,
    'max_tokens' => 1000,
]);

echo $response['choices'][0]['message']['content'];
```

### Streaming

```php
// Perfect for real-time output in CLI or SSE endpoints
foreach ($client->chat()->stream('gemini-2.0-flash', $messages) as $chunk) {
    echo $chunk;
    ob_flush();
    flush();
}
```

**Laravel SSE endpoint:**

```php
// routes/api.php
Route::post('/chat/stream', function (Request $request) {
    $client = new OupiClient(config('services.oupi.key'));

    return response()->stream(function () use ($client, $request) {
        foreach ($client->chat()->stream('gpt-4o', $request->messages) as $chunk) {
            echo "data: " . json_encode(['text' => $chunk]) . "\n\n";
            ob_flush();
            flush();
        }
        echo "data: [DONE]\n\n";
    }, 200, [
        'Content-Type' => 'text/event-stream',
        'Cache-Control' => 'no-cache',
    ]);
});
```

### Image Generation

```php
$result = $client->images()->generate('A serene Japanese garden at sunset', [
    'model' => 'dall-e-3',
    'size' => '1024x1024',
    'quality' => 'hd',
]);

echo $result['data'][0]['url'];
```

### AI Writer (Templates)

```php
// List templates
$templates = $client->writer()->templates();

// Generate content
$result = $client->writer()->generate('blog-post', [
    'title' => 'The Future of AI',
    'keywords' => 'AI, technology, innovation',
], [
    'language' => 'en',
    'creativity' => 0.8,
]);
```

### RAG (Knowledge Bases)

```php
$results = $client->rag()->search('kb_123', 'deployment process', 5);

foreach ($results['results'] as $r) {
    echo sprintf("Score: %.2f — %s\n", $r['score'], $r['content']);
}
```

### Workflows

```php
$run = $client->workflows()->execute('wf_abc123', [
    'topic' => 'machine learning',
    'format' => 'summary',
]);

echo "Status: " . $run['status'];
```

### Account & Usage

```php
$usage = $client->account()->usage();
echo "Credits remaining: " . $usage['credits_remaining'];

$models = $client->account()->models();
foreach ($models as $m) {
    echo "{$m['name']} ({$m['engine']})\n";
}
```

## Error Handling

```php
use Oupi\SDK\OupiClient;
use Oupi\SDK\Exceptions\{AuthException, CreditsException, RateLimitException, OupiException};

$client = new OupiClient('your-token');

try {
    $response = $client->chat()->create('gpt-4o', $messages);
} catch (AuthException $e) {
    // 401 — Invalid or expired token
    echo "Auth error: " . $e->getMessage();
} catch (CreditsException $e) {
    // 419 — Insufficient credits
    echo "Out of credits — upgrade at https://app.oupi.ai/pricing";
} catch (RateLimitException $e) {
    // 429 — Rate limited
    echo "Rate limited, retry after: " . $e->retryAfter . "s";
} catch (OupiException $e) {
    // Other API errors
    echo "Error {$e->getStatusCode()}: {$e->getMessage()}";
}
```

All 429 and 5xx errors are automatically retried with exponential backoff (3 attempts).

## Supported Models

| Provider | Models |
|----------|--------|
| OpenAI | gpt-4o, gpt-4o-mini, o1, o3, gpt-5 |
| Anthropic | claude-sonnet-4-5, claude-opus-4-5, claude-haiku |
| Google | gemini-2.0-flash, gemini-2.5-pro |
| DeepSeek | deepseek-chat, deepseek-reasoner |
| xAI | grok-2, grok-3 |
| Meta | llama-3.3-70b |
| Mistral | mistral-large, codestral |

## Configuration

```php
$client = new OupiClient(
    apiKey: 'your-token',
    baseUrl: 'https://api.oupi.ai/v1', // default
    timeout: 60,                         // seconds, default 60
    maxRetries: 3,                       // retry on 429/5xx, default 3
);
```

## Laravel Integration

### Service Provider (optional)

```php
// config/services.php
'oupi' => [
    'key' => env('OUPI_API_KEY'),
],

// app/Providers/AppServiceProvider.php
public function register()
{
    $this->app->singleton(OupiClient::class, function () {
        return new OupiClient(config('services.oupi.key'));
    });
}

// Usage via dependency injection
public function chat(OupiClient $oupi, Request $request)
{
    $response = $oupi->chat()->create('gpt-4o-mini', $request->messages);
    return response()->json($response);
}
```

### .env

```
OUPI_API_KEY=your-token-here
```

## Requirements

- PHP 8.1+
- ext-curl
- ext-json

## Resources

- [OUPI Dashboard](https://app.oupi.ai) — Get your API token
- [API Documentation](https://docs.oupi.ai) — Full endpoint reference
- [Status Page](https://status.oupi.ai) — Service availability

## License

MIT — see [LICENSE](LICENSE) for details.

---

Built with ❤️ by [OUPI Technologies SAS](https://oupi.ai) — European AI Platform

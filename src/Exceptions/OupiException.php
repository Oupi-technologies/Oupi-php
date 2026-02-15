<?php

declare(strict_types=1);

namespace Oupi\SDK\Exceptions;

class OupiException extends \RuntimeException
{
    protected ?int $statusCode;
    protected array $response;

    public function __construct(string $message = '', ?int $statusCode = null, array $response = [])
    {
        parent::__construct($message);
        $this->statusCode = $statusCode;
        $this->response = $response;
    }

    public function getStatusCode(): ?int { return $this->statusCode; }
    public function getResponse(): array { return $this->response; }
}

class AuthException extends OupiException
{
    public function __construct(string $message = 'Invalid or expired API token')
    {
        parent::__construct($message, 401);
    }
}

class CreditsException extends OupiException
{
    public function __construct(string $message = 'Insufficient credits. Please upgrade your plan.')
    {
        parent::__construct($message, 419);
    }
}

class RateLimitException extends OupiException
{
    public ?float $retryAfter;

    public function __construct(string $message = 'Rate limit exceeded', ?float $retryAfter = null)
    {
        parent::__construct($message, 429);
        $this->retryAfter = $retryAfter;
    }
}

class ValidationException extends OupiException
{
    public array $errors;

    public function __construct(string $message = 'Validation error', array $errors = [])
    {
        parent::__construct($message, 422);
        $this->errors = $errors;
    }
}

<?php

namespace App\Services\Pixelforge;

use RuntimeException;

class PixelforgeException extends RuntimeException
{
    public function __construct(
        string $message,
        public readonly string $errorCode = 'pixelforge_error',
        public readonly ?string $param = null,
        public readonly int $status = 0,
        public readonly bool $nothingWasCreated = false,
    ) {
        parent::__construct($message);
    }

    public static function fromResponse(array $body, int $status): self
    {
        $error = $body['error'] ?? [];

        return new self(
            $error['message'] ?? 'Pixelforge rejected the request.',
            $error['code'] ?? 'pixelforge_error',
            $error['param'] ?? null,
            $status,
            nothingWasCreated: in_array($status, [400, 422], true),
        );
    }

    public function userMessage(): string
    {
        return match ($this->errorCode) {
            'content_policy_violation' => 'Pixelforge rejected this prompt: '.$this->getMessage(),
            'validation_failed' => 'Pixelforge rejected the request: '.$this->getMessage(),
            'daily_limit_exceeded' => 'Pixelforge\'s daily generation quota is used up. Try again tomorrow (UTC).',
            'rate_limit_exceeded' => 'Pixelforge is rate limiting us right now. Try again in a moment.',
            'concurrency_limit_exceeded' => 'Too many generations are in flight. Try again in a few seconds.',
            'overloaded' => 'Pixelforge is overloaded right now. Nothing was created or billed, try again shortly.',
            default => 'Pixelforge error: '.$this->getMessage(),
        };
    }
}

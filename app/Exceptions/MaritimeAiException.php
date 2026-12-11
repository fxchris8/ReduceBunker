<?php

namespace App\Exceptions;

use RuntimeException;

class MaritimeAiException extends RuntimeException
{
    public function __construct(
        string $message,
        public readonly string $errorCode = 'provider_error',
        public readonly int $statusCode = 502,
        public readonly ?int $retryAfter = null,
        ?\Throwable $previous = null,
    ) {
        parent::__construct($message, 0, $previous);
    }

    public static function notConfigured(): self
    {
        return new self(
            'Ringkasan AI belum diaktifkan atau API key belum diisi.',
            'not_configured',
            503,
        );
    }

    public static function dailyLimitReached(int $maxCalls): self
    {
        return new self(
            "Batas pengaman panggilan AI harian ({$maxCalls} kali) telah tercapai. Ringkasan baru dapat dibuat kembali besok.",
            'daily_limit_reached',
            429,
        );
    }

    public static function rateLimited(?int $retryAfter = null): self
    {
        $wait = $retryAfter !== null && $retryAfter > 0
            ? " Coba lagi dalam {$retryAfter} detik."
            : ' Coba lagi beberapa saat lagi.';

        return new self(
            'Kuota sementara layanan AI sedang penuh.'.$wait,
            'rate_limited',
            429,
            $retryAfter,
        );
    }

    public static function timeout(?\Throwable $previous = null): self
    {
        return new self(
            'Layanan AI terlalu lama merespons. Silakan coba muat ulang.',
            'timeout',
            504,
            null,
            $previous,
        );
    }

    public static function providerError(string $message = 'Layanan AI sedang tidak dapat dihubungi. Silakan coba muat ulang.', ?\Throwable $previous = null): self
    {
        return new self($message, 'provider_error', 502, null, $previous);
    }

    public static function invalidResponse(string $message = 'Format jawaban layanan AI tidak sesuai. Silakan coba muat ulang.'): self
    {
        return new self($message, 'invalid_response', 502);
    }
}

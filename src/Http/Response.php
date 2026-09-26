<?php

declare(strict_types=1);

namespace App\Http;

final class Response
{
    /**
     * @param array<string, string> $headers
     */
    public function __construct(
        private int $statusCode,
        private string $body,
        private array $headers = [],
    ) {
    }

    /**
     * @param array<string, string> $headers
     */
    public static function json(
        mixed $data,
        int $statusCode = 200,
        array $headers = [],
    ): self {
        $body = json_encode(
            $data,
            JSON_UNESCAPED_UNICODE
                | JSON_UNESCAPED_SLASHES
                | JSON_THROW_ON_ERROR,
        );

        return new self(
            statusCode: $statusCode,
            body: $body,
            headers: [
                'Content-Type' => 'application/json; charset=utf-8',
                ...$headers,
            ],
        );
    }

    /**
     * @param array<string, string> $headers
     */
    public static function text(
        string $body,
        int $statusCode = 200,
        array $headers = [],
    ): self {
        return new self(
            statusCode: $statusCode,
            body: $body,
            headers: [
                'Content-Type' => 'text/plain; charset=utf-8',
                ...$headers,
            ],
        );
    }

    public function send(): void
    {
        http_response_code($this->statusCode);

        foreach ($this->headers as $name => $value) {
            header($name . ': ' . $value);
        }

        echo $this->body;
    }
}

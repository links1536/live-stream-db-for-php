<?php

declare(strict_types=1);

namespace App\Infrastructure\Platform\TwitCasting;

final class TwitCastingAccessTokenProvider
{
    public function __construct(
        private string $authorization,
    ) {
    }

    public static function fromAccessToken(
        string $token,
    ): TwitCastingAccessTokenProvider {
        return new self(
            'Bearer ' . $token,
        );
    }

    public static function fromClientCredentials(
        string $clientId,
        string $clientSecret,
    ): TwitCastingAccessTokenProvider {
        $credentials = $clientId . ':' . $clientSecret;
        return new self(
            'Basic ' . base64_encode($credentials),
        );
    }

    public function getAuthorization(): string
    {
        return $this->authorization;
    }
}

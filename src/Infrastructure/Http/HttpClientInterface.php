<?php

declare(strict_types=1);

namespace App\Infrastructure\Http;

interface HttpClientInterface
{
    /**
     * @param string[] $headers
     */
    public function get(string $url, array $headers): HttpResponse;

    /**
     * @param string[] $headers
     */
    public function post(string $url, string $body, array $headers): HttpResponse;

    /**
     * @param string[] $headers
     */
    public function delete(string $url, array $headers): HttpResponse;
}

<?php

declare(strict_types=1);

namespace App\Infrastructure\Http;

use RuntimeException;

final class CurlHttpClient implements HttpClientInterface
{
    public function get(string $url, array $headers): HttpResponse
    {
        return $this->request($url, $headers);
    }

    public function post(string $url, string $body, array $headers): HttpResponse
    {
        return $this->request(
            $url,
            $headers,
            [
                CURLOPT_POST => true,
                CURLOPT_POSTFIELDS => $body,
            ],
        );
    }

    public function delete(string $url, array $headers): HttpResponse
    {
        return $this->request(
            $url,
            $headers,
            [
                CURLOPT_CUSTOMREQUEST => "DELETE",
            ],
        );
    }

    /**
     * @param string[] $headers
     * @param array<int, mixed> $options
     */
    private function request(string $url, array $headers, array $options = []): HttpResponse
    {
        $curl = curl_init($url);

        if ($curl === false) {
            throw new RuntimeException('cURLの初期化に失敗しました');
        }

        /** @var array<string, string> $responseHeaders */
        $responseHeaders = [];

        curl_setopt_array(
            $curl,
            $options + [
                CURLOPT_HEADERFUNCTION => static function ($curl, string $line) use (&$responseHeaders): int {
                    if (str_starts_with($line, 'HTTP/')) {
                        // 100 Continue等の後に続く、最終レスポンスのヘッダーだけを残す
                        $responseHeaders = [];
                    } elseif (str_contains($line, ':')) {
                        [$name, $value] = explode(':', $line, 2);
                        $responseHeaders[strtolower(trim($name))] = trim($value);
                    }

                    return strlen($line);
                },
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_CONNECTTIMEOUT => 10,
                CURLOPT_TIMEOUT => 30,
                CURLOPT_HTTPHEADER => $headers,
            ],
        );

        $body = curl_exec($curl);

        if ($body === false) {
            $errorMessage = curl_error($curl);

            throw new RuntimeException($errorMessage);
        }

        $statusCode = curl_getinfo($curl, CURLINFO_RESPONSE_CODE);

        return new HttpResponse($statusCode, $body, $responseHeaders);
    }
}

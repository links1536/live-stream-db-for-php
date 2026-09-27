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

        curl_setopt_array(
            $curl,
            $options + [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_CONNECTTIMEOUT => 10,
                CURLOPT_TIMEOUT => 30,
                CURLOPT_HTTPHEADER => $headers,
            ],
        );

        $body = curl_exec($curl);

        if ($body === false) {
            $errorMessage = curl_error($curl);
            curl_close($curl);

            throw new RuntimeException($errorMessage);
        }

        $statusCode = curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
        curl_close($curl);

        return new HttpResponse($statusCode, $body);
    }
}

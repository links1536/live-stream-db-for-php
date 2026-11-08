<?php

declare(strict_types=1);

// 接続可能になるまで待つための確認であり、測定結果の検証には使用しない。
$curl = curl_init('http://nginx/api/schedules?key=benchmark-only-key');
curl_setopt_array($curl, [
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_CONNECTTIMEOUT_MS => 1000,
    CURLOPT_TIMEOUT_MS => 10000,
    CURLOPT_PROXY => '',
    CURLOPT_FOLLOWLOCATION => false,
]);
$body = curl_exec($curl);
exit(is_string($body) && curl_getinfo($curl, CURLINFO_RESPONSE_CODE) === 200 ? 0 : 1);

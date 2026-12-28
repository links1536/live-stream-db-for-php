<?php

declare(strict_types=1);

namespace App\Infrastructure\Platform\TwitCasting;

use App\Infrastructure\Http\HttpResponse;
use Closure;

/**
 * 直近のレスポンスヘッダーから、次のリクエストまでの待機時間を決める
 */
final class TwitCastingRateLimiter
{
    private const int DEFAULT_WAIT_SECONDS = 60;

    // 上限の計測単位は60秒。時計のずれで長時間待たないための上限
    private const int MAX_WAIT_SECONDS = 65;

    private ?int $remaining = null;

    private ?int $resetAt = null;

    /** @var Closure(): int */
    private Closure $clock;

    /** @var Closure(int): void */
    private Closure $sleeper;

    /**
     * @param (Closure(): int)|null $clock 現在のUNIX時間を返す
     * @param (Closure(int): void)|null $sleeper 指定秒数だけ待機する
     */
    public function __construct(?Closure $clock = null, ?Closure $sleeper = null)
    {
        $this->clock = $clock ?? static fn (): int => time();
        $this->sleeper = $sleeper ?? static function (int $seconds): void {
            sleep($seconds);
        };
    }

    public function update(HttpResponse $response): void
    {
        $this->remaining = self::parseHeader($response, 'X-RateLimit-Remaining');
        $this->resetAt = self::parseHeader($response, 'X-RateLimit-Reset');
    }

    /**
     * 次のリクエストを送る前に必要な待機秒数。待機不要なら0
     */
    public function getWaitSeconds(): int
    {
        if ($this->remaining !== 0) {
            return 0;
        }

        return $this->secondsUntilReset() ?? 0;
    }

    /**
     * 上限到達で拒否された後、再試行までに必要な待機秒数
     */
    public function getRetryWaitSeconds(): int
    {
        return $this->secondsUntilReset() ?? self::DEFAULT_WAIT_SECONDS;
    }

    public function wait(int $seconds): void
    {
        ($this->sleeper)($seconds);

        // 待機前の値で再び待たないように破棄する
        $this->remaining = null;
        $this->resetAt = null;
    }

    /**
     * リセット時刻の1秒後までの秒数。リセット時刻が不明または経過済みならnull
     */
    private function secondsUntilReset(): ?int
    {
        if ($this->resetAt === null) {
            return null;
        }

        $seconds = $this->resetAt - ($this->clock)() + 1;

        return $seconds > 0 ? min($seconds, self::MAX_WAIT_SECONDS) : null;
    }

    private static function parseHeader(HttpResponse $response, string $name): ?int
    {
        $value = $response->getHeader($name);

        return $value !== null && ctype_digit($value) ? (int) $value : null;
    }
}

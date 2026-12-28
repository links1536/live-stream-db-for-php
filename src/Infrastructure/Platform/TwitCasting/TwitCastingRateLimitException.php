<?php

declare(strict_types=1);

namespace App\Infrastructure\Platform\TwitCasting;

use RuntimeException;

/**
 * API実行回数の上限到達（HTTP 403、エラーコード2000）を表す
 */
final class TwitCastingRateLimitException extends RuntimeException
{
}

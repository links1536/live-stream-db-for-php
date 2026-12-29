<?php

declare(strict_types=1);

namespace App\Infrastructure\Platform\TwitCasting;

use RuntimeException;

/**
 * 対象のコンテンツが存在しないこと（HTTP 404、エラーコード404）を表す
 */
final class TwitCastingNotFoundException extends RuntimeException
{
}

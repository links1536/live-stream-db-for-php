<?php

declare(strict_types=1);

namespace App\Http\Controller;

use App\Application\Schedule\GetSchedules;
use App\Http\Response;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use DateTimeImmutable;
use DateTimeZone;

final class ScheduleController
{
    const int START_AT_DAYS = 1;
    const int END_AT_DAYS = 7;

    public function __construct(
        private GetSchedules $getSchedules,
    ) {
    }

    public function index(ServerRequestInterface $request): ResponseInterface
    {
        $jst = new DateTimeZone('Asia/Tokyo');
        $utc = new DateTimeZone('UTC');

        // 更新日時は今日を使用する
        $now = new DateTimeImmutable('now', $utc);
        $iso8601 = $now->format('Y-m-d\TH:i:s') . 'Z';

        // 2日前のJST 0:00より前に終了した配信を削除対象とする
        $today = new DateTimeImmutable('today', $jst);
        $startLimitAt = $today
            ->modify('-' . self::START_AT_DAYS . ' days')
            ->setTimezone($utc);
        $endLimitAt = $today
            ->modify('+' . self::END_AT_DAYS . ' days')
            ->setTimezone($utc);

        $schedules = $this->getSchedules->execute($startLimitAt, $endLimitAt);

        return Response::json([
            "updated_at" => $iso8601,
            "all_schedules" => $schedules,
        ]);
    }
}

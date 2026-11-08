<?php

declare(strict_types=1);

namespace Benchmark;

use JsonException;

final class ScheduleResponse
{
    public static function isValid(string $body, int $expectedRows, ?string $agency): bool
    {
        try {
            $response = json_decode($body, true, 64, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            return false;
        }
        if (
            !is_array($response)
            || !is_string($response['updated_at'] ?? null)
            || !is_array($response['all_schedules'] ?? null)
            || !array_is_list($response['all_schedules'])
            || count($response['all_schedules']) !== $expectedRows
        ) {
            return false;
        }
        $ids = [];
        foreach ($response['all_schedules'] as $row) {
            if (
                !is_array($row)
                || !is_string($row['video_id'] ?? null)
                || !in_array($row['platform'] ?? null, ['youtube', 'twitcasting', 'twitch'], true)
                || !is_string($row['title'] ?? null)
                || !is_string($row['agency'] ?? null)
                || ($agency !== null && $row['agency'] !== $agency)
            ) {
                return false;
            }
            $id = $row['platform'] . ':' . $row['video_id'];
            if (isset($ids[$id])) {
                return false;
            }
            $ids[$id] = true;
        }
        return true;
    }
}

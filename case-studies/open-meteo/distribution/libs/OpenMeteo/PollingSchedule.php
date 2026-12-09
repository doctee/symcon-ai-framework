<?php

declare(strict_types=1);

namespace SAEF\CaseStudy\OpenMeteo;

use InvalidArgumentException;

final class PollingSchedule
{
    public const MAXIMUM_RETRY_JITTER_SECONDS = 10;

    public static function secondsUntilNextPoll(int $instanceId, int $intervalMinutes, int $now): int
    {
        if ($intervalMinutes < 1 || $instanceId < 1) {
            throw new InvalidArgumentException('Polling requires a positive interval and instance ID.');
        }

        // Use seconds 1–59 of every minute, keeping the busy minute boundaries free.
        $hash = (int) hexdec(substr(hash('sha256', 'open-meteo:poll:' . $instanceId), 0, 7));
        $slot = $hash % ($intervalMinutes * 59);
        $phase = intdiv($slot, 59) * 60 + ($slot % 59) + 1;
        $interval = $intervalMinutes * 60;
        $delay = $phase - ($now % $interval);

        return $delay > 0 ? $delay : $delay + $interval;
    }

    public static function retryJitterSeconds(): int
    {
        return random_int(0, self::MAXIMUM_RETRY_JITTER_SECONDS);
    }
}

<?php
declare(strict_types=1);

namespace NaqlaPHP\Core;

use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;
use Throwable;

final class Timezone
{
    public const DEFAULT = 'Africa/Cairo';

    public static function configure(string $timezoneName): DateTimeZone
    {
        $timezoneName = trim($timezoneName);
        if ($timezoneName === '') {
            throw new InvalidArgumentException('APP_TIMEZONE must not be empty');
        }

        try {
            $timezone = new DateTimeZone($timezoneName);
        } catch (Throwable $throwable) {
            throw new InvalidArgumentException('APP_TIMEZONE is not a valid timezone identifier', 0, $throwable);
        }

        if (!date_default_timezone_set($timezone->getName())) {
            throw new InvalidArgumentException('APP_TIMEZONE could not be applied');
        }

        return $timezone;
    }

    public static function databaseOffset(
        DateTimeZone $timezone,
        ?DateTimeImmutable $at = null,
    ): string {
        $at = ($at ?? new DateTimeImmutable('now'))->setTimezone($timezone);
        $offset = $at->format('P');

        if (
            preg_match(
                '/^(?:-(?:0[0-9]|1[0-2]):[0-5][0-9]|-13:[0-5][0-9]|\+(?:0[0-9]|1[0-3]):[0-5][0-9]|\+14:00)$/',
                $offset,
            ) !== 1
        ) {
            throw new InvalidArgumentException(
                'APP_TIMEZONE resolves outside the offset range supported by MySQL 8.0',
            );
        }

        return $offset;
    }
}

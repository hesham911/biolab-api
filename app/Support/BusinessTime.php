<?php

namespace App\Support;

use Carbon\CarbonImmutable;
use DateTimeInterface;

/**
 * Centralized access to the single business timezone (Asia/Aden).
 *
 * Absolute timestamps - created_at, requested_at, OTP expiry, job cutoffs -
 * stay in the application timezone (UTC) and must not go through this class.
 * Use it only for business-calendar questions ("today" in Yemen, month
 * boundaries), for interpreting user-entered local date-times, and for
 * presenting an instant in Yemen local time.
 *
 * Every method that produces a boundary for a database comparison returns the
 * instant already converted to the application timezone, so the result can be
 * compared directly against stored UTC columns.
 */
final class BusinessTime
{
    /**
     * The business / display timezone, e.g. "Asia/Aden".
     */
    public static function timezone(): string
    {
        return (string) config('app.display_timezone', 'Asia/Aden');
    }

    /**
     * The application (storage) timezone, e.g. "UTC".
     */
    public static function storageTimezone(): string
    {
        return (string) config('app.timezone', 'UTC');
    }

    /**
     * The current instant expressed in Yemen local time.
     */
    public static function now(): CarbonImmutable
    {
        return CarbonImmutable::now(self::timezone());
    }

    /**
     * Today's calendar date in Yemen, as "Y-m-d".
     */
    public static function today(): string
    {
        return self::now()->toDateString();
    }

    /**
     * A Yemen calendar date offset by a number of days, as "Y-m-d".
     */
    public static function dateInDays(int $days): string
    {
        return self::now()->addDays($days)->toDateString();
    }

    /**
     * Interpret a value as a Yemen local date/time.
     *
     * A value that already carries an explicit offset (…Z or …+03:00) is an
     * absolute instant and is respected as-is; anything else is assumed to be
     * Yemen wall-clock time.
     */
    public static function parseLocal(DateTimeInterface|string $value): CarbonImmutable
    {
        if ($value instanceof DateTimeInterface) {
            return CarbonImmutable::instance($value)->setTimezone(self::storageTimezone());
        }

        $timezone = self::hasExplicitOffset($value) ? null : self::timezone();

        return CarbonImmutable::parse($value, $timezone)->setTimezone(self::storageTimezone());
    }

    /**
     * Start of a Yemen calendar day, as a storage-timezone instant.
     *
     * Yemen 2026-09-03 00:00 +03:00 becomes 2026-09-02 21:00 UTC.
     */
    public static function startOfDay(DateTimeInterface|string|null $date = null): CarbonImmutable
    {
        return self::inBusinessTimezone($date)->startOfDay()->setTimezone(self::storageTimezone());
    }

    /**
     * End of a Yemen calendar day, as a storage-timezone instant.
     */
    public static function endOfDay(DateTimeInterface|string|null $date = null): CarbonImmutable
    {
        return self::inBusinessTimezone($date)->endOfDay()->setTimezone(self::storageTimezone());
    }

    /**
     * Start of the Yemen calendar month, as a storage-timezone instant.
     */
    public static function startOfMonth(DateTimeInterface|string|null $date = null): CarbonImmutable
    {
        return self::inBusinessTimezone($date)->startOfMonth()->setTimezone(self::storageTimezone());
    }

    /**
     * End of the Yemen calendar month, as a storage-timezone instant.
     */
    public static function endOfMonth(DateTimeInterface|string|null $date = null): CarbonImmutable
    {
        return self::inBusinessTimezone($date)->endOfMonth()->setTimezone(self::storageTimezone());
    }

    /**
     * Present an absolute instant in Yemen local time.
     */
    public static function display(DateTimeInterface|string|null $value): ?CarbonImmutable
    {
        if ($value === null || $value === '') {
            return null;
        }

        $instant = $value instanceof DateTimeInterface
            ? CarbonImmutable::instance($value)
            : CarbonImmutable::parse($value);

        return $instant->setTimezone(self::timezone());
    }

    /**
     * Whether a raw string already pins itself to a UTC offset.
     */
    private static function hasExplicitOffset(string $value): bool
    {
        return (bool) preg_match('/(Z|[+-]\d{2}:?\d{2})$/i', trim($value));
    }

    /**
     * Resolve a value to Yemen local time, defaulting to now.
     */
    private static function inBusinessTimezone(DateTimeInterface|string|null $date): CarbonImmutable
    {
        if ($date === null || $date === '') {
            return self::now();
        }

        if ($date instanceof DateTimeInterface) {
            return CarbonImmutable::instance($date)->setTimezone(self::timezone());
        }

        return self::hasExplicitOffset($date)
            ? CarbonImmutable::parse($date)->setTimezone(self::timezone())
            : CarbonImmutable::parse($date, self::timezone());
    }
}

<?php

declare(strict_types=1);

namespace App\Services\TimeEntries;

use App\Models\TimeEntry;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

class TimeEntryLimitService
{
    /**
     * The shortest and longest single entry, in minutes.
     */
    public const MIN_MINUTES = 1;

    public const MAX_MINUTES = 1440;

    /**
     * The most a user can log in one day, in minutes (24 hours).
     */
    public const DAILY_LIMIT_MINUTES = 1440;

    /**
     * Take a row lock on the user so two requests for the same user cannot
     * both pass the daily limit check. Must run inside a transaction.
     */
    public function lockUser(int $userId): void
    {
        User::query()->whereKey($userId)->lockForUpdate()->value('id');
    }

    /**
     * Minutes already logged by the user on the date, optionally ignoring
     * one entry (the one being updated).
     */
    public function minutesLogged(int $userId, string $date, ?int $ignoreId = null): int
    {
        $day = Carbon::parse($date);

        return (int) TimeEntry::query()
            ->where('user_id', $userId)
            ->where('entry_date', '>=', $day->toDateString())
            ->where('entry_date', '<', $day->copy()->addDay()->toDateString())
            ->when($ignoreId !== null, fn ($query) => $query->whereKeyNot($ignoreId))
            ->sum('duration_minutes');
    }

    /**
     * Minutes the user can still log on the date.
     */
    public function remainingMinutes(int $userId, string $date, ?int $ignoreId = null): int
    {
        return max(0, self::DAILY_LIMIT_MINUTES - $this->minutesLogged($userId, $date, $ignoreId));
    }

    /**
     * Whether adding the minutes would take the user over 24 hours for the date.
     */
    public function exceedsDailyLimit(int $userId, string $date, int $minutes, ?int $ignoreId = null): bool
    {
        return $this->minutesLogged($userId, $date, $ignoreId) + $minutes > self::DAILY_LIMIT_MINUTES;
    }

    /**
     * The validation message for a day that is full.
     */
    public function limitMessage(int $userId, string $date, ?int $ignoreId = null): string
    {
        $remaining = $this->remainingMinutes($userId, $date, $ignoreId);

        return "You can log at most 24 hours a day. Only {$remaining} minute(s) can still be added for {$date}.";
    }

    /**
     * Refuse an entry that would take the user over 24 hours for the date.
     *
     * @throws ValidationException
     */
    public function assertWithinDailyLimit(int $userId, string $date, int $minutes, ?int $ignoreId = null): void
    {
        if ($this->exceedsDailyLimit($userId, $date, $minutes, $ignoreId)) {
            throw ValidationException::withMessages([
                'duration_minutes' => $this->limitMessage($userId, $date, $ignoreId),
            ]);
        }
    }
}

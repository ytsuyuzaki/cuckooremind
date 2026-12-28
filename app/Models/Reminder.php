<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Laravel\Jetstream\Jetstream;

class Reminder extends Model
{
    use HasFactory;

    protected $fillable = [
        'title',
        'description',

        'time',
        'to',

        'type', // TODO: 定数化する

        'compleded_at',
        'team_id',
    ];

    protected $casts = [
        'compleded_at' => 'datetime',
    ];

    /**
     * Get the team that the invitation belongs to.
     */
    public function team(): BelongsTo
    {
        return $this->belongsTo(Jetstream::teamModel());
    }

    protected function repeatText(): Attribute
    {
        return Attribute::make(
            get: function (mixed $value, array $attributes): string {
                [$key, $typeValue] = $this->parseRepeatType((string) $attributes['type']);

                if ($key === 'day') {
                    return '毎日';
                }

                if ($key === 'week') {
                    $weeks = ['日', '月', '火', '水', '木', '金', '土'];
                    $nums = explode(',', $typeValue);

                    $array = [];
                    foreach ($nums as $num) {
                        $array[] = $weeks[(int) $num];
                    }

                    return '毎週'.implode(',', $array).'曜日';
                }
                if ($key === 'month') {
                    return '毎月'.$typeValue.'日';
                }
                if ($key === 'once') {
                    $date = now()->createFromFormat('Y-m-d', $typeValue);

                    return $date->format('Y年m月d日');
                }

                return (string) $attributes['type'];
            },
        );
    }

    protected function nextSend(): Attribute
    {
        return Attribute::make(
            get: function (mixed $value, array $attributes): ?Carbon {
                [$hour, $minute] = array_map('intval', explode(':', (string) $attributes['time']));
                [$type, $typeValue] = $this->parseRepeatType((string) $attributes['type']);

                $date = now()->setTime($hour, $minute, 0, 0);
                $updatedAt = isset($attributes['updated_at']) ? Carbon::parse($attributes['updated_at']) : null;

                return match ($type) {
                    'day' => $this->nextDaySend($date, $updatedAt),
                    'week' => $this->nextWeekSend($date, $typeValue, $updatedAt),
                    'month' => $this->nextMonthSend($date, (int) $typeValue, $updatedAt),
                    'once' => $this->nextOnceSend($date, $typeValue, $attributes['compleded_at'] ?? null),
                    default => $date,
                };
            },
        );
    }

    /** @return array{0: string, 1: string} */
    private function parseRepeatType(string $type): array
    {
        return array_pad(explode(':', $type, 2), 2, '');
    }

    private function nextDaySend(Carbon $date, ?Carbon $updatedAt): Carbon
    {
        if ($updatedAt !== null && $date->lessThan($updatedAt)) {
            $date->addDay();
        }

        return $date;
    }

    private function nextWeekSend(Carbon $date, string $weekdays, ?Carbon $updatedAt): Carbon
    {
        $candidates = [];
        foreach (explode(',', $weekdays) as $weekday) {
            $candidate = $date->copy()->weekday((int) $weekday);
            if ($updatedAt !== null && $candidate->lessThan($updatedAt)) {
                $candidate->addWeek();
            }
            $candidates[] = $candidate;
        }

        return collect($candidates)->min() ?? $date;
    }

    private function nextMonthSend(Carbon $date, int $day, ?Carbon $updatedAt): Carbon
    {
        $this->setClampedDay($date, $day);
        if ($updatedAt !== null && $date->lessThan($updatedAt)) {
            $this->setClampedDay($date->addMonthNoOverflow(), $day);
        }

        return $date;
    }

    private function setClampedDay(Carbon $date, int $day): void
    {
        $date->day = min(max($day, 1), $date->daysInMonth);
    }

    private function nextOnceSend(Carbon $date, string $scheduledDate, mixed $completedAt): ?Carbon
    {
        $scheduled = Carbon::createFromFormat('!Y-m-d', $scheduledDate);
        $scheduled->setTime($date->hour, $date->minute, 0, 0);

        if ($completedAt !== null && $scheduled->lessThanOrEqualTo(Carbon::parse($completedAt))) {
            return null;
        }

        return $scheduled;
    }
}

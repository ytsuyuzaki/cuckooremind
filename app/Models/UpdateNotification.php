<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class UpdateNotification extends Model
{
    protected $fillable = ['user_id', 'version', 'status', 'sent_at'];

    protected $casts = ['sent_at' => 'datetime'];

    public static function claim(User $admin, string $version): ?self
    {
        $record = self::firstOrCreate([
            'user_id' => $admin->id,
            'version' => 'v'.ltrim($version, 'vV'),
        ], ['status' => 'processing']);

        if ($record->wasRecentlyCreated) {
            return $record;
        }

        // A conditional update lets only one worker retry a failed or abandoned send.
        $claimed = self::whereKey($record->id)
            ->where(function ($query) {
                $query->where('status', 'failed')
                    ->orWhere(fn ($query) => $query->where('status', 'processing')
                        ->where('updated_at', '<=', now()->subHour()));
            })
            ->update(['status' => 'processing']);

        return $claimed ? $record->refresh() : null;
    }
}

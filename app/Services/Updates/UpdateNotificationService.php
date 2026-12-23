<?php

namespace App\Services\Updates;

use App\Models\UpdateNotification;
use App\Models\User;
use App\Notifications\ApplicationUpdateAvailable;
use Throwable;

class UpdateNotificationService
{
    public function __construct(private readonly GitHubReleaseService $releases) {}

    public function send(): bool
    {
        $admins = User::where('is_system_admin', true)
            ->where('update_notification_enabled', true);

        if (! config('update.enabled') || ! $admins->exists()) {
            return true;
        }

        try {
            $release = $this->releases->availableUpdate(true);
        } catch (Throwable $exception) {
            report($exception);

            return false;
        }

        if (! $release) {
            return true;
        }

        $success = true;
        foreach ($admins->lazyById() as $admin) {
            $record = UpdateNotification::claim($admin, $release['version']);
            if (! $record) {
                continue;
            }

            try {
                $admin->notify(new ApplicationUpdateAvailable(
                    $release['version'], $release['published_at'], $release['body']
                ));
            } catch (Throwable $exception) {
                $record->update(['status' => 'failed']);
                report($exception);
                $success = false;

                continue;
            }

            $record->update(['status' => 'sent', 'sent_at' => now()]);
        }

        return $success;
    }
}

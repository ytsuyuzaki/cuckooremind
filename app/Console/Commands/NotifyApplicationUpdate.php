<?php

namespace App\Console\Commands;

use App\Services\Updates\UpdateNotificationService;
use Illuminate\Console\Command;

class NotifyApplicationUpdate extends Command
{
    protected $signature = 'app:notify-update';

    protected $description = 'CuckooRemind の更新を確認してシステム管理者に通知します';

    public function handle(UpdateNotificationService $notifications): int
    {
        return $notifications->send() ? self::SUCCESS : self::FAILURE;
    }
}

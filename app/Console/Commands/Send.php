<?php

namespace App\Console\Commands;

use App\Models\Reminder;
use App\Notifications\SendMail;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Notification;

class Send extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'app:send';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Command description';

    /**
     * Execute the console command.
     */
    public function handle()
    {
        $now = now();
        $now->second(0);
        $today = $now->toDateString();
        Reminder::query()
            ->where(function ($query) use ($now, $today) {
                $query->where('time', '<=', $now->format('H:i').':59')
                    ->orWhere(function ($query) use ($today) {
                        // 過去日に期限がある once は現在時刻より後の time でも送信対象になり得る
                        $query->where('type', 'like', 'once:%')
                            ->whereRaw('substr(type, 6) < ?', [$today]);
                    })
                    ->orWhere(function ($query) use ($today) {
                        // week / month は今週・今月の過去日が次回送信になり得る
                        $query->where(function ($query) use ($today) {
                            $query->where('updated_at', '<', $today)
                                ->orWhereNull('updated_at');
                        })->where(function ($query) {
                            $query->where('type', 'like', 'week:%')
                                ->orWhere('type', 'like', 'month:%');
                        });
                    });
            })
            ->chunkById(100, function ($reminders) use ($now) {
                foreach ($reminders as $reminder) {
                    if (! $reminder->next_send) {
                        continue;
                    }
                    if ($now < $reminder->next_send) {
                        continue;
                    }

                    Notification::route('mail', $reminder->to)
                        ->notify(new SendMail($reminder));
                    $reminder->compleded_at = $now;
                    $reminder->save();
                }
            });
    }
}

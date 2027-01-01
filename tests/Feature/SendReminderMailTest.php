<?php

namespace Tests\Feature;

use App\Models\Reminder;
use App\Models\Team;
use App\Notifications\SendMail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class SendReminderMailTest extends TestCase
{
    use RefreshDatabase;

    public function test_due_reminder_is_sent_by_mail_and_marked_as_completed(): void
    {
        $this->travelTo(now()->create(2026, 3, 30, 10, 0, 34));

        Notification::fake();

        $team = Team::factory()->create();
        $reminder = Reminder::query()->create([
            'team_id' => $team->id,
            'title' => '朝のリマインド',
            'description' => "1行目\n2行目",
            'time' => '10:00',
            'to' => 'due@example.com',
            'type' => 'once:2026-03-30',
        ]);

        $this->artisan('app:send')->assertExitCode(0);

        Notification::assertSentOnDemand(SendMail::class, function (SendMail $notification, array $channels, AnonymousNotifiable $notifiable) use ($reminder) {
            $mail = $notification->toMail($notifiable);

            return $channels === ['mail']
                && $notifiable->routes['mail'] === $reminder->to
                && $mail->subject === $reminder->title
                && $mail->replyTo[0][0] === $reminder->to;
        });

        Notification::assertSentOnDemandTimes(SendMail::class, 1);

        $this->assertTrue($reminder->fresh()->compleded_at->equalTo(now()->copy()->second(0)));
    }

    public function test_due_daily_reminder_is_sent_on_the_scheduled_minute(): void
    {
        $this->travelTo(now()->create(2026, 3, 30, 10, 0, 34));

        Notification::fake();

        $team = Team::factory()->create();
        $reminder = Reminder::query()->create([
            'team_id' => $team->id,
            'title' => '毎日のリマインド',
            'description' => null,
            'time' => '10:00',
            'to' => 'daily@example.com',
            'type' => 'day:1',
        ]);
        $reminder->forceFill(['updated_at' => '2026-03-30 08:00:00']);
        $reminder->timestamps = false;
        $reminder->save();

        $this->artisan('app:send')->assertExitCode(0);

        Notification::assertSentOnDemandTimes(SendMail::class, 1);
        $this->assertTrue($reminder->fresh()->compleded_at->equalTo(now()->copy()->second(0)));
    }

    public function test_non_due_and_already_completed_reminders_are_not_sent(): void
    {
        $this->travelTo(now()->create(2026, 3, 30, 10, 0, 34));

        Notification::fake();

        $team = Team::factory()->create();

        $futureReminder = Reminder::query()->create([
            'team_id' => $team->id,
            'title' => '未来のリマインド',
            'description' => 'まだ送らない',
            'time' => '10:00',
            'to' => 'future@example.com',
            'type' => 'once:2026-03-31',
        ]);

        $completedReminder = Reminder::query()->create([
            'team_id' => $team->id,
            'title' => '送信済みリマインド',
            'description' => '再送しない',
            'time' => '10:00',
            'to' => 'completed@example.com',
            'type' => 'once:2026-03-30',
            'compleded_at' => '2026-03-30 10:00:00',
        ]);

        $this->artisan('app:send')->assertExitCode(0);

        Notification::assertNothingSent();
        $this->assertNull($futureReminder->fresh()->compleded_at);
        $this->assertTrue($completedReminder->fresh()->compleded_at->equalTo(now()->copy()->second(0)));
    }

    public function test_time_filter_preserves_which_reminders_are_sent_across_formats_and_repeat_types(): void
    {
        $this->travelTo(now()->create(2026, 3, 30, 10, 0, 34));

        Notification::fake();

        $team = Team::factory()->create();
        $recipes = [
            'due-once' => ['time' => '10:00', 'type' => 'once:2026-03-30'],
            'due-seconds' => ['time' => '10:00:30', 'type' => 'day:'],
            'future-minute' => ['time' => '10:01', 'type' => 'day:'],
            'future-seconds' => ['time' => '10:01:00', 'type' => 'week:1'],
            'future-month' => ['time' => '23:59', 'type' => 'month:30'],
            'future-date-early-time' => ['time' => '09:00', 'type' => 'once:2026-03-31'],
            'completed' => ['time' => '10:00', 'type' => 'once:2026-03-30', 'compleded_at' => '2026-03-30 10:00:00'],
        ];

        $reminders = [];
        foreach ($recipes as $name => $recipe) {
            $reminders[$name] = Reminder::query()->create(array_merge([
                'team_id' => $team->id,
                'title' => $name,
                'description' => null,
                'to' => $name.'@example.com',
            ], $recipe));
        }
        $reminders['due-seconds']->forceFill(['updated_at' => '2026-03-30 08:00:00']);
        $reminders['due-seconds']->timestamps = false;
        $reminders['due-seconds']->save();

        $this->artisan('app:send')->assertExitCode(0);

        $sentTo = [];
        Notification::assertSentOnDemand(SendMail::class, function (SendMail $notification, array $channels, AnonymousNotifiable $notifiable) use (&$sentTo) {
            $sentTo[] = $notifiable->routes['mail'];

            return $channels === ['mail'];
        });
        sort($sentTo);
        $this->assertSame(['due-once@example.com', 'due-seconds@example.com'], $sentTo);
        Notification::assertSentOnDemandTimes(SendMail::class, 2);

        $this->assertNotNull($reminders['due-once']->fresh()->compleded_at);
        $this->assertNotNull($reminders['due-seconds']->fresh()->compleded_at);
        foreach (['future-minute', 'future-seconds', 'future-month', 'future-date-early-time'] as $name) {
            $this->assertNull($reminders[$name]->fresh()->compleded_at);
        }
        $this->assertTrue($reminders['completed']->fresh()->compleded_at->equalTo('2026-03-30 10:00:00'));
    }

    public function test_overdue_reminders_with_later_time_of_day_are_still_sent(): void
    {
        // 2026-04-22 は水曜日。今週の月曜日 (04-20) と今月 5 日は過去日。
        $this->travelTo(now()->create(2026, 4, 22, 10, 0, 34));

        Notification::fake();

        $team = Team::factory()->create();
        $recipes = [
            'overdue-once' => ['time' => '23:00', 'type' => 'once:2026-04-21', 'updated_at' => '2026-04-19 08:00:00'],
            'overdue-week' => ['time' => '23:00', 'type' => 'week:1', 'updated_at' => '2026-04-19 08:00:00'],
            'overdue-week-null-updated' => ['time' => '23:00', 'type' => 'week:1', 'updated_at' => null],
            'overdue-month' => ['time' => '23:00', 'type' => 'month:5', 'updated_at' => '2026-04-01 08:00:00'],
            'future-week' => ['time' => '23:00', 'type' => 'week:5', 'updated_at' => '2026-04-19 08:00:00'],
            'future-month' => ['time' => '23:00', 'type' => 'month:25', 'updated_at' => '2026-04-01 08:00:00'],
            'future-once' => ['time' => '23:00', 'type' => 'once:2026-04-23', 'updated_at' => '2026-04-19 08:00:00'],
        ];

        $reminders = [];
        foreach ($recipes as $name => $recipe) {
            $updatedAt = $recipe['updated_at'];
            unset($recipe['updated_at']);
            $reminders[$name] = Reminder::query()->create(array_merge([
                'team_id' => $team->id,
                'title' => $name,
                'description' => null,
                'to' => $name.'@example.com',
            ], $recipe));
            $reminders[$name]->forceFill(['updated_at' => $updatedAt]);
            $reminders[$name]->timestamps = false;
            $reminders[$name]->save();
        }

        $this->artisan('app:send')->assertExitCode(0);

        $sentTo = [];
        Notification::assertSentOnDemand(SendMail::class, function (SendMail $notification, array $channels, AnonymousNotifiable $notifiable) use (&$sentTo) {
            $sentTo[] = $notifiable->routes['mail'];

            return $channels === ['mail'];
        });
        sort($sentTo);
        $this->assertSame([
            'overdue-month@example.com',
            'overdue-once@example.com',
            'overdue-week-null-updated@example.com',
            'overdue-week@example.com',
        ], $sentTo);
        Notification::assertSentOnDemandTimes(SendMail::class, 4);

        foreach (['future-week', 'future-month', 'future-once'] as $name) {
            $this->assertNull($reminders[$name]->fresh()->compleded_at);
        }
    }

    public function test_does_not_hydrate_reminders_with_future_send_times(): void
    {
        $this->travelTo(now()->create(2026, 3, 30, 10, 0, 34));

        Notification::fake();

        $team = Team::factory()->create();
        $times = ['10:00', '10:01', '10:02', '10:03', '10:04', '10:05'];
        foreach ($times as $index => $time) {
            Reminder::query()->create([
                'team_id' => $team->id,
                'title' => 'Reminder '.$index,
                'description' => null,
                'time' => $time,
                'to' => 'r'.$index.'@example.com',
                'type' => 'once:2026-03-30',
            ]);
        }

        $hydrated = 0;
        Reminder::retrieved(function () use (&$hydrated) {
            $hydrated++;
        });

        try {
            $this->artisan('app:send')->assertExitCode(0);
        } finally {
            Reminder::flushEventListeners();
        }

        $this->assertSame(1, $hydrated);
        Notification::assertSentOnDemandTimes(SendMail::class, 1);
    }
}

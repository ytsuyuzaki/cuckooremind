<?php

namespace Tests\Feature;

use App\Models\UpdateNotification;
use App\Models\User;
use App\Notifications\ApplicationUpdateAvailable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\Events\NotificationSending;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class NotifyApplicationUpdateTest extends TestCase
{
    use RefreshDatabase;

    public function test_new_release_is_emailed_to_system_admins_only(): void
    {
        $admins = User::factory()->count(2)->systemAdmin()->create();
        $user = User::factory()->create();
        $version = $this->cuckooRemindVersionAfter();
        $this->fakeRelease($version);
        Notification::fake();

        $this->artisan('app:notify-update')->assertSuccessful();

        Notification::assertSentTo($admins, ApplicationUpdateAvailable::class,
            function (ApplicationUpdateAvailable $notification, array $channels, User $admin) use ($version): bool {
                $message = $notification->toMail($admin);

                return $channels === ['mail']
                    && str_contains($message->subject, $version)
                    && $message->actionUrl === route('system-updates.index');
            });
        Notification::assertNothingSentTo($user);
    }

    public function test_current_release_does_not_trigger_a_notification(): void
    {
        User::factory()->systemAdmin()->create();
        $this->fakeRelease(cuckooremind_version());
        Notification::fake();

        $this->artisan('app:notify-update')->assertSuccessful();

        Notification::assertNothingSent();
    }

    public function test_only_new_versions_are_sent_even_after_cache_clear(): void
    {
        $admin = User::factory()->systemAdmin()->create();
        Notification::fake();
        config(['update.enabled' => true]);
        $release = ['draft' => false, 'prerelease' => false, 'tag_name' => $this->cuckooRemindVersionAfter()];
        Http::fakeSequence()->push([$release])->push([$release])
            ->push([$release, ['tag_name' => $this->cuckooRemindVersionAfter(2)] + $release]);

        $this->artisan('app:notify-update')->assertSuccessful();
        Cache::clear();
        $this->artisan('app:notify-update')->assertSuccessful();
        Notification::assertCount(1);
        $this->artisan('app:notify-update')->assertSuccessful();
        Notification::assertCount(2);
        $this->actingAs($admin)->get(route('system-updates.index'))
            ->assertSee('最終通知：')->assertSee($this->cuckooRemindVersionAfter(2));
    }

    public function test_only_admins_can_change_their_own_preference(): void
    {
        $admin = User::factory()->systemAdmin()->create();
        $url = route('system-updates.notifications');
        $this->actingAs(User::factory()->create())->post($url, ['enabled' => 0])->assertForbidden();
        $this->actingAs($admin)->post($url, ['enabled' => 0])->assertRedirect(route('system-updates.index'));
        $this->assertFalse($admin->refresh()->update_notification_enabled);
        Notification::fake();
        $this->fakeRelease($this->cuckooRemindVersionAfter());
        $this->artisan('app:notify-update')->assertSuccessful();
        Http::assertNothingSent();
        $other = User::factory()->systemAdmin()->create();
        $this->artisan('app:notify-update')->assertSuccessful();
        Notification::assertNothingSentTo($admin);
        Notification::assertSentTo($other, ApplicationUpdateAvailable::class);
        $this->post($url, ['enabled' => 1])->assertRedirect();
        $this->assertTrue($admin->refresh()->update_notification_enabled);
    }

    public function test_disabled_updates_do_not_fetch_releases(): void
    {
        User::factory()->systemAdmin()->create();
        config(['update.enabled' => false]);
        Http::fake();
        Notification::fake();
        $this->artisan('app:notify-update')->assertSuccessful();
        Http::assertNothingSent();
        Notification::assertNothingSent();
    }

    public function test_api_failure_and_unpublished_or_preview_releases_do_not_send_mail(): void
    {
        User::factory()->systemAdmin()->create();
        config(['update.enabled' => true]);
        Notification::fake();
        Http::fakeSequence()->pushStatus(503)->push([
            ['draft' => true, 'prerelease' => false, 'tag_name' => $this->cuckooRemindVersionAfter()],
            ['draft' => false, 'prerelease' => true, 'tag_name' => $this->cuckooRemindVersionAfter(2)],
        ]);
        $this->artisan('app:notify-update')->assertFailed();
        $this->artisan('app:notify-update')->assertSuccessful();
        Notification::assertNothingSent();
        $this->assertDatabaseCount('update_notifications', 0);
    }

    public function test_active_claim_blocks_other_senders_and_abandoned_claim_is_retried(): void
    {
        $admin = User::factory()->systemAdmin()->create();
        $version = $this->cuckooRemindVersionAfter();
        UpdateNotification::claim($admin, ltrim($version, 'v'));
        $this->fakeRelease($version);
        Notification::fake();
        $this->artisan('app:notify-update')->assertSuccessful();
        Notification::assertNothingSent();
        $this->travel(61)->minutes();
        $this->artisan('app:notify-update')->assertSuccessful();
        Notification::assertCount(1);
    }

    public function test_send_failure_does_not_block_other_admins_and_only_failed_mail_is_retried(): void
    {
        $first = User::factory()->systemAdmin()->create();
        $second = User::factory()->systemAdmin()->create();
        $this->fakeRelease($this->cuckooRemindVersionAfter());
        config(['mail.default' => 'array']);
        Event::listen(NotificationSending::class, function ($event) use ($first) {
            if ($event->notifiable->is($first)) {
                throw new \RuntimeException('Mail unavailable');
            }
        });

        $this->artisan('app:notify-update')->assertFailed();
        $this->assertDatabaseHas('update_notifications', ['user_id' => $first->id, 'status' => 'failed']);
        $this->assertDatabaseHas('update_notifications', ['user_id' => $second->id, 'status' => 'sent']);
        Notification::fake();
        $this->artisan('app:notify-update')->assertSuccessful();
        Notification::assertSentTo($first, ApplicationUpdateAvailable::class);
        Notification::assertNothingSentTo($second);
        $this->assertDatabaseHas('update_notifications', ['user_id' => $first->id, 'status' => 'sent']);
    }

    public function test_mail_includes_release_details_without_embedded_html_or_external_links(): void
    {
        $mail = new ApplicationUpdateAvailable($this->cuckooRemindVersionAfter(), '2026-12-22T06:00:00Z',
            '**改善** [詳細](https://example.invalid) <script>alert(1)</script>');
        $html = (string) $mail->toMail(new User)->render();
        $this->assertStringContainsString(cuckooremind_version(), $html);
        $this->assertStringContainsString('2026年12月22日', $html);
        $this->assertStringContainsString('改善', $html);
        $this->assertStringNotContainsString('example.invalid', $html);
        $this->assertStringNotContainsString('<script>', $html);
    }

    private function fakeRelease(string $version): void
    {
        config(['update.enabled' => true]);

        Http::fake(['*' => Http::response([[
            'tag_name' => $version,
            'draft' => false,
            'prerelease' => false,
        ]])]);
    }
}

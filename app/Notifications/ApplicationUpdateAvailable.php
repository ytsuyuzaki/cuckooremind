<?php

namespace App\Notifications;

use App\Services\Updates\ReleaseNotesRenderer;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

class ApplicationUpdateAvailable extends Notification
{
    public function __construct(
        public readonly string $version,
        private readonly ?string $publishedAt,
        private readonly string $body,
    ) {}

    /** @return array<int, string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $message = (new MailMessage)
            ->subject('【CuckooRemind】新しいバージョン '.$this->version.' が公開されました')
            ->greeting('CuckooRemind の更新のお知らせ')
            ->line('現在のバージョン：'.cuckooremind_version())
            ->line('最新のバージョン：'.$this->version);

        if ($this->publishedAt) {
            $date = Carbon::parse($this->publishedAt)->timezone(config('app.timezone'));
            $message->line('公開日：'.$date->format('Y年n月j日'));
        }

        $html = app(ReleaseNotesRenderer::class)->render($this->body);
        $excerpt = Str::limit(Str::squish(html_entity_decode(strip_tags($html))), 300);
        if ($excerpt !== '') {
            // The notification template renders Markdown again. Keep the excerpt plain text.
            $message->line('更新内容：'.preg_replace('/([[:punct:]])/u', '\\\\$1', $excerpt));
        }

        return $message->action('更新内容を確認する', route('system-updates.index'))
            ->line('システム更新画面からアップデートの実行とメール通知の設定変更ができます。');
    }
}

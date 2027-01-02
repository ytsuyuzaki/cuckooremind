<?php

namespace Tests\Feature;

use App\Models\Reminder;
use App\Models\Team;
use App\Models\User;
use DOMDocument;
use DOMElement;
use DOMXPath;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\MessageBag;
use Illuminate\Support\ViewErrorBag;
use Tests\TestCase;

class ReminderFormViewTest extends TestCase
{
    use RefreshDatabase;

    public function test_create_form_renders_defaults_and_cancel_button(): void
    {
        $this->travelTo(now()->setSecond(0));
        $user = $this->createUserWithCurrentTeam();
        $now = now();

        $response = $this->actingAs($user)->get(route('reminders.create'));
        $response->assertOk();

        $form = $this->form($response->getContent());

        $this->assertSame(route('reminders.store'), $form->getAttribute('action'));
        $this->assertNull($this->field($form, 'input', '_method'));
        $this->assertSame('', $this->value($this->field($form, 'input', 'title')));
        $this->assertSame('', $this->value($this->field($form, 'textarea', 'description')));
        $this->assertSame('month', $this->selectedOption($form, 'type_mode'));
        $this->assertSame((string) $now->day, $this->selectedOption($form, 'month'));
        $this->assertSame([(string) $now->dayOfWeek], $this->checkedValues($form, 'week[]'));
        $this->assertSame($now->copy()->addDay()->format('Y-m-d'), $this->value($this->field($form, 'input', 'once')));
        $this->assertSame($now->copy()->subMinute()->format('H:i'), $this->value($this->field($form, 'input', 'time')));
        $this->assertSame($user->email, $this->value($this->field($form, 'input', 'to')));
        $this->assertNotNull($this->field($form, 'input', null, 'reset'));
    }

    public function test_edit_form_renders_stored_monthly_reminder(): void
    {
        $user = $this->createUserWithCurrentTeam();
        $reminder = $this->createReminder($user->currentTeam, [
            'title' => 'Monthly report',
            'description' => 'Send summary',
            'time' => '09:15',
            'to' => 'report@example.com',
            'type' => 'month:5',
        ]);

        $response = $this->actingAs($user)->get(route('reminders.edit', $reminder));
        $response->assertOk();

        $form = $this->form($response->getContent());

        $this->assertSame(route('reminders.update', [$reminder]), $form->getAttribute('action'));
        $this->assertSame('put', $this->value($this->field($form, 'input', '_method')));
        $this->assertSame('Monthly report', $this->value($this->field($form, 'input', 'title')));
        $this->assertSame('Send summary', $this->value($this->field($form, 'textarea', 'description')));
        $this->assertSame('month', $this->selectedOption($form, 'type_mode'));
        $this->assertSame('5', $this->selectedOption($form, 'month'));
        $this->assertSame([], $this->checkedValues($form, 'week[]'));
        $this->assertSame('', $this->value($this->field($form, 'input', 'once')));
        $this->assertSame('09:15', $this->value($this->field($form, 'input', 'time')));
        $this->assertSame('report@example.com', $this->value($this->field($form, 'input', 'to')));
        $this->assertNull($this->field($form, 'input', null, 'reset'));
    }

    public function test_edit_form_renders_stored_weekly_reminder(): void
    {
        $user = $this->createUserWithCurrentTeam();
        $reminder = $this->createReminder($user->currentTeam, ['type' => 'week:1,3,5']);

        $response = $this->actingAs($user)->get(route('reminders.edit', $reminder));
        $response->assertOk();

        $form = $this->form($response->getContent());

        $this->assertSame('week', $this->selectedOption($form, 'type_mode'));
        $this->assertSame(['1', '3', '5'], $this->checkedValues($form, 'week[]'));
    }

    public function test_edit_form_renders_stored_once_reminder(): void
    {
        $user = $this->createUserWithCurrentTeam();
        $reminder = $this->createReminder($user->currentTeam, ['type' => 'once:2026-04-15']);

        $response = $this->actingAs($user)->get(route('reminders.edit', $reminder));
        $response->assertOk();

        $form = $this->form($response->getContent());

        $this->assertSame('once', $this->selectedOption($form, 'type_mode'));
        $this->assertSame('2026-04-15', $this->value($this->field($form, 'input', 'once')));
    }

    public function test_form_renders_validation_errors_and_old_input(): void
    {
        $user = $this->createUserWithCurrentTeam();

        $response = $this->actingAs($user)
            ->withSession([
                'errors' => (new ViewErrorBag)->put('default', new MessageBag(['title' => 'タイトルは必須です。'])),
                '_old_input' => [
                    'title' => 'Old title',
                    'description' => 'Old description',
                    'type_mode' => 'week',
                    'week' => ['0', '2'],
                    'time' => '07:30',
                    'to' => 'old@example.com',
                ],
            ])
            ->get(route('reminders.create'));
        $response->assertOk()
            ->assertSee('送信内容に 1 つのエラーがありました')
            ->assertSee('タイトルは必須です。');

        $form = $this->form($response->getContent());
        $this->assertSame('Old title', $this->value($this->field($form, 'input', 'title')));
        $this->assertSame('Old description', $this->value($this->field($form, 'textarea', 'description')));
        $this->assertSame('week', $this->selectedOption($form, 'type_mode'));
        $this->assertSame(['0', '2'], $this->checkedValues($form, 'week[]'));
        $this->assertSame('07:30', $this->value($this->field($form, 'input', 'time')));
        $this->assertSame('old@example.com', $this->value($this->field($form, 'input', 'to')));
    }

    public function test_edit_form_renders_validation_errors_and_old_input(): void
    {
        $user = $this->createUserWithCurrentTeam();
        $reminder = $this->createReminder($user->currentTeam, ['type' => 'month:5']);

        $response = $this->actingAs($user)
            ->withSession([
                'errors' => (new ViewErrorBag)->put('default', new MessageBag(['to' => 'メールアドレスが不正です。'])),
                '_old_input' => [
                    'title' => 'Edited title',
                    'type_mode' => 'once',
                    'once' => '2027-02-20',
                    'to' => 'invalid',
                ],
            ])
            ->get(route('reminders.edit', $reminder));
        $response->assertOk()
            ->assertSee('送信内容に 1 つのエラーがありました')
            ->assertSee('メールアドレスが不正です。');

        $form = $this->form($response->getContent());
        $this->assertSame('Edited title', $this->value($this->field($form, 'input', 'title')));
        $this->assertSame('once', $this->selectedOption($form, 'type_mode'));
        $this->assertSame('2027-02-20', $this->value($this->field($form, 'input', 'once')));
        $this->assertSame('invalid', $this->value($this->field($form, 'input', 'to')));
    }

    private function createUserWithCurrentTeam(): User
    {
        $user = User::factory()->create();
        $user->currentTeam()->associate(Team::factory()->create());
        $user->save();

        return $user;
    }

    /** @param array<string, mixed> $attributes */
    private function createReminder(Team $team, array $attributes = []): Reminder
    {
        return Reminder::query()->create(array_merge([
            'team_id' => $team->id,
            'title' => 'Reminder',
            'description' => null,
            'time' => '08:00',
            'to' => 'notify@example.com',
            'type' => 'month:10',
        ], $attributes));
    }

    private function form(string $html): DOMElement
    {
        $document = new DOMDocument;
        $previous = libxml_use_internal_errors(true);
        $document->loadHTML('<?xml encoding="UTF-8"?>'.$html);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        $form = (new DOMXPath($document))->query('//form[.//*[@name="title"]]')->item(0);
        $this->assertInstanceOf(DOMElement::class, $form);

        return $form;
    }

    private function field(DOMElement $form, string $tag, ?string $name, ?string $type = null): ?DOMElement
    {
        foreach ((new DOMXPath($form->ownerDocument))->query('.//'.$tag) as $element) {
            if (! $element instanceof DOMElement) {
                continue;
            }
            if ($name !== null && $element->getAttribute('name') !== $name) {
                continue;
            }
            if ($type !== null && $element->getAttribute('type') !== $type) {
                continue;
            }

            return $element;
        }

        return null;
    }

    private function value(?DOMElement $element): ?string
    {
        if ($element === null) {
            return null;
        }

        return $element->tagName === 'textarea' ? $element->textContent : $element->getAttribute('value');
    }

    private function selectedOption(DOMElement $form, string $name): ?string
    {
        $document = new DOMXPath($form->ownerDocument);
        $nodes = $document->query('.//select[@name="'.$name.'"]/option[@selected]');

        return $nodes->length > 0 ? $nodes->item(0)?->getAttribute('value') : null;
    }

    /** @return array<int, string> */
    private function checkedValues(DOMElement $form, string $name): array
    {
        $document = new DOMXPath($form->ownerDocument);
        $values = [];
        foreach ($document->query('.//input[@name="'.$name.'" and @checked]') as $element) {
            if ($element instanceof DOMElement) {
                $values[] = $element->getAttribute('value');
            }
        }

        return $values;
    }
}

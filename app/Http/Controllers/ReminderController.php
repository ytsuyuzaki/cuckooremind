<?php

namespace App\Http\Controllers;

use App\Models\Reminder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use JsonException;

class ReminderController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index(Request $request)
    {
        $model = Reminder::query()
            ->where('team_id', Auth::user()->currentTeam->id);

        if ($search = $request->input('search')) {
            $model->where(function ($query) use ($search) {
                $query->where('title', 'LIKE', '%'.$search.'%')
                    ->orWhere('description', 'LIKE', '%'.$search.'%');
            });
        }

        $reminders = $model->paginate();

        return view('reminders.index', [
            'reminders' => $reminders,
        ]);
    }

    /**
     * Show the form for creating a new resource.
     */
    public function create()
    {
        return view('reminders.create');
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request)
    {
        $request->validate($this->validationRules());

        Reminder::create(array_merge($this->reminderAttributes($request), [
            'team_id' => Auth::user()->currentTeam->id,
        ]));

        return redirect()->to(route('reminders.index'))->with('success', '作成完了');
    }

    /**
     * Display the specified resource.
     */
    public function show(Reminder $reminder)
    {
        $reminder->load(['team']);

        $valid = true;
        foreach (Auth::user()->allTeams() as $team) {
            if ($reminder->team->id === $team->id) {
                $valid = false;
                Auth::user()->switchTeam($team);
            }
        }
        if ($valid) {
            return abort(403);
        }

        return view('reminders.show', [
            'reminder' => $reminder,
        ]);
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(Reminder $reminder)
    {
        if (! Auth::user()->isCurrentTeam($reminder->team)) {
            return abort(403);
        }

        return view('reminders.edit', [
            'reminder' => $reminder,
        ]);
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, Reminder $reminder)
    {
        if (! Auth::user()->isCurrentTeam($reminder->team)) {
            return abort(403);
        }

        $request->validate($this->validationRules());

        $reminder->update($this->reminderAttributes($request));

        return back()->with('success', '更新完了');
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(Reminder $reminder)
    {
        if (! Auth::user()->isCurrentTeam($reminder->team)) {
            return abort(403);
        }

        $reminder->delete();

        return redirect()->to(route('reminders.index'))->with('success', '削除が完了しました');
    }

    public function export(Request $request)
    {
        $json = Reminder::query()
            ->where('team_id', Auth::user()->currentTeam->id)
            ->get()
            ->toJson();

        return response($json)
            ->withHeaders([
                'Content-Type' => 'application/force-download',
                'Content-Disposition' => 'attachment; filename="data.json"',
            ]);
    }

    public function import(Request $request)
    {
        $request->validate([
            'json' => ['required', 'file', 'max:2048'],
        ]);

        try {
            $records = json_decode(
                (string) file_get_contents($request->file('json')->getRealPath()),
                true,
                512,
                JSON_THROW_ON_ERROR
            );
        } catch (JsonException) {
            throw ValidationException::withMessages(['json' => 'インポートファイルは有効な JSON ではありません。']);
        }

        if (! is_array($records) || ! array_is_list($records) || count($records) > 1000) {
            throw ValidationException::withMessages(['json' => 'インポートデータの形式または件数が不正です。']);
        }

        $teamId = Auth::user()->currentTeam->id;

        DB::transaction(function () use ($records, $teamId): void {
            foreach ($records as $record) {
                if (! is_array($record)) {
                    throw ValidationException::withMessages(['json' => 'インポートデータの形式が不正です。']);
                }

                try {
                    $validated = Validator::make($record, [
                        'title' => ['required', 'string', 'max:255'],
                        'description' => ['nullable', 'string', 'max:10000'],
                        'time' => ['required', 'date_format:H:i,H:i:s'],
                        'to' => ['required', 'email', 'max:255'],
                        'type' => ['required', 'string', 'max:255'],
                    ])->validate();
                } catch (ValidationException $exception) {
                    throw ValidationException::withMessages([
                        'json' => $exception->validator->errors()->first(),
                    ]);
                }

                Reminder::create(array_merge($validated, ['team_id' => $teamId]));
            }
        });

        return back()->with('success', 'インポートデータの登録が完了しました');
    }

    /** @return array<string, string> */
    private function validationRules(): array
    {
        return [
            'title' => 'required|string',
            'description' => 'nullable|string',
            'time' => 'required',
            'to' => 'required|email',
            'type_mode' => 'required',
            'month' => 'required_if:type_mode,month',
            'week' => 'required_if:type_mode,week',
            'once' => 'required_if:type_mode,once',
        ];
    }

    /** @return array<string, mixed> */
    private function reminderAttributes(Request $request): array
    {
        return array_merge($request->only(['title', 'description', 'time', 'to']), [
            'type' => $this->buildRepeatType($request),
        ]);
    }

    private function buildRepeatType(Request $request): string
    {
        $typeMode = $request->get('type_mode');
        $type = $typeMode.':';

        return match ($typeMode) {
            'month' => $type.$request->get('month'),
            'week' => $type.implode(',', $request->get('week')),
            'once' => $type.$request->get('once'),
            default => $type,
        };
    }
}

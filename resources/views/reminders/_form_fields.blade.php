@php
    $typeMode = 'month';
    $typeMonth = now()->day;
    $typeWeeks = [now()->dayOfWeek];
    $typeOnce = null;

    if (isset($reminder)) {
        [$storedMode, $storedValue] = array_pad(explode(':', (string) $reminder->type, 2), 2, '');
        $typeMode = $storedMode;
        $typeMonth = $storedMode === 'month' ? (int) $storedValue : null;
        $typeWeeks = $storedMode === 'week' ? array_map('intval', explode(',', $storedValue)) : [];
        $typeOnce = $storedMode === 'once' ? $storedValue : '';
    }
@endphp

<div
    class="space-y-8 border-b border-gray-900/10 pb-12 sm:space-y-0 sm:divide-y sm:divide-gray-900/10 sm:pb-0">

    <div class="sm:grid sm:grid-cols-3 sm:items-start sm:gap-4 sm:py-6">
        <label for="title" class="block text-sm font-medium leading-6 text-gray-900 sm:pt-1.5">Title</label>
        <div class="mt-2 sm:col-span-2 sm:mt-0">
            <input type="text" name="title" id="title" autocomplete="title"
                value="{{ old('title', $reminder->title ?? '') }}"
                class="block w-full rounded-md border-0 py-1.5 text-gray-900 shadow-sm ring-1 ring-inset ring-gray-300 placeholder:text-gray-400 focus:ring-2 focus:ring-inset focus:ring-indigo-600 sm:max-w-xl sm:text-sm sm:leading-6">
        </div>
    </div>

    <div class="sm:grid sm:grid-cols-3 sm:items-start sm:gap-4 sm:py-6">
        <label for="description"
            class="block text-sm font-medium leading-6 text-gray-900 sm:pt-1.5">Description</label>
        <div class="mt-2 sm:col-span-2 sm:mt-0">
            <textarea id="description" name="description" rows="3"
                class="block w-full rounded-md border-0 py-1.5 text-gray-900 shadow-sm ring-1 ring-inset ring-gray-300 placeholder:text-gray-400 focus:ring-2 focus:ring-inset focus:ring-indigo-600 sm:max-w-xl sm:text-sm sm:leading-6">{{ old('description', $reminder->description ?? '') }}</textarea>
            <p class="mt-3 text-sm leading-6 text-gray-600">
                通知内容の詳細を記載
            </p>
        </div>
    </div>

    <fieldset x-data="{ type_mode: '{{ old('type_mode', $typeMode) }}' }">
        <legend class="sr-only">通知頻度</legend>
        <div class="sm:grid sm:grid-cols-3 sm:items-baseline sm:gap-4 sm:py-6">
            <div class="text-sm font-medium leading-6 text-gray-900" aria-hidden="true">
                通知頻度
            </div>
            <div class="mt-1 sm:col-span-2 sm:mt-0">
                <div class="max-w-lg">
                    <p class="text-sm leading-6 text-gray-600">
                    </p>

                    <div class="space-y-6">
                        <div class="flex items-center gap-x-3">

                            <select x-model="type_mode" id="type_mode" name="type_mode"
                                class="block rounded-md border-0 py-1.5 text-gray-900 shadow-sm ring-1 ring-inset ring-gray-300 focus:ring-2 focus:ring-inset focus:ring-indigo-600 sm:max-w-xs sm:text-sm sm:leading-6">

                                @foreach (['month' => '毎月', 'week' => '毎週', 'day' => '毎日', 'once' => '一回'] as $mode => $value)
                                <option value="{{ $mode }}" @if(old('type_mode', $typeMode)==$mode) selected
                                    @endif>
                                    {{ $value }}
                                </option>
                                @endforeach
                            </select>

                            <div x-show="type_mode === 'month'" class="flex items-center gap-x-3">
                                <select id="month" name="month" autocomplete="month"
                                    class="block w-full rounded-md border-0 py-1.5 text-gray-900 shadow-sm ring-1 ring-inset ring-gray-300 focus:ring-2 focus:ring-inset focus:ring-indigo-600 sm:max-w-xs sm:text-sm sm:leading-6">

                                    @foreach (range(1, 31) as $monthDay)
                                    <option value="{{ $monthDay }}" @if(old('month', $typeMonth)==$monthDay) selected
                                        @endif>
                                        {{ $monthDay }}
                                    </option>
                                    @endforeach
                                </select>
                                日
                            </div>

                            <div x-show="type_mode === 'week'"
                                class="flex items-center gap-x-3 whitespace-nowrap">

                                @foreach (['日', '月', '火', '水', '木', '金', '土'] as $i => $week)

                                <div class="relative flex items-start">
                                    <div class="flex h-6 items-center">
                                      <input id="{{ $week }}"
                                      value="{{ $i }}"
                                      name="week[]"
                                      @checked(in_array($i, old('week', $typeWeeks)))
                                      type="checkbox" class="h-4 w-4 rounded border-gray-300 text-indigo-600 focus:ring-indigo-600">
                                    </div>
                                    <div class="ml-3 text-sm leading-6">
                                      <label for="{{ $week }}" class="font-medium text-gray-900">{{ $week }}</label>
                                    </div>
                                  </div>

                                @endforeach
                            </div>

                            <div x-show="type_mode === 'once'"
                            class="flex items-center gap-x-3 whitespace-nowrap">

                                <div class="mt-2 sm:col-span-2 sm:mt-0">
                                    <input type="date" name="once" id="once" autocomplete="once"
                                        value="{{ old('once', $typeOnce) ?? now()->add('1 day')->format('Y-m-d') }}"
                                        class="block w-full rounded-md border-0 py-1.5 text-gray-900 shadow-sm ring-1 ring-inset ring-gray-300 placeholder:text-gray-400 focus:ring-2 focus:ring-inset focus:ring-indigo-600 sm:max-w-xs sm:text-sm sm:leading-6">
                                </div>

                            </div>

                        </div>
                    </div>
                </div>
            </div>
        </div>
    </fieldset>

    <div class="sm:grid sm:grid-cols-3 sm:items-start sm:gap-4 sm:py-6">
        <label for="time" class="block text-sm font-medium leading-6 text-gray-900 sm:pt-1.5">
            通知時間
        </label>
        <div class="mt-2 sm:col-span-2 sm:mt-0">
            <input type="time" name="time" id="time" autocomplete="time"
                value="{{ old('time', $reminder->time ?? now()->sub('1 minute')->format('H:i')) }}"
                class="block w-full rounded-md border-0 py-1.5 text-gray-900 shadow-sm ring-1 ring-inset ring-gray-300 placeholder:text-gray-400 focus:ring-2 focus:ring-inset focus:ring-indigo-600 sm:max-w-xs sm:text-sm sm:leading-6">
        </div>
    </div>

    <div class="sm:grid sm:grid-cols-3 sm:items-start sm:gap-4 sm:py-6">
        <label for="to" class="block text-sm font-medium leading-6 text-gray-900 sm:pt-1.5">
            通知の送信先メールアドレス
        </label>
        <div class="mt-2 sm:col-span-2 sm:mt-0">
            <input id="to" name="to" type="email" autocomplete="to"
                value="{{ old('to', $reminder->to ?? Auth::user()->email) }}"
                class="block w-full rounded-md border-0 py-1.5 text-gray-900 shadow-sm ring-1 ring-inset ring-gray-300 placeholder:text-gray-400 focus:ring-2 focus:ring-inset focus:ring-indigo-600 sm:max-w-md sm:text-sm sm:leading-6">
        </div>
    </div>

</div>

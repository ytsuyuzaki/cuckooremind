<x-app-layout>

    <x-slot name="header">
        <div class="sm:flex sm:items-center">
            <div class="sm:flex-auto">
                <h1 class="text-base font-semibold leading-6 text-gray-900">Reminder 更新</h1>
                <p class="mt-2 text-sm text-gray-700">
                    通知内容の更新
                </p>
            </div>

            <div class="mt-4 sm:ml-16 sm:mt-0 sm:flex-none">
                @include('reminders._form_errors')
            </div>
        </div>
    </x-slot>

    <form action="{{ route('reminders.update', [$reminder]) }}" method="POST" class="flow-root">
        @csrf
        @method('put')

        <div class="space-y-12 sm:space-y-16">
            @include('reminders._form_fields')
        </div>

        <div class="mt-6 flex items-center justify-end gap-x-6">

            <button type="submit"
                class="inline-flex justify-center rounded-md bg-indigo-600 px-3 py-2 text-sm font-semibold text-white shadow-sm hover:bg-indigo-500 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-indigo-600">Save</button>
        </div>
    </form>

</x-app-layout>

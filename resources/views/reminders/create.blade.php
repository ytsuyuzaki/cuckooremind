<x-app-layout>

    <x-slot name="header">
        <div class="sm:flex sm:items-center">
            <div class="sm:flex-auto">
                <h1 class="font-semibold text-xl text-gray-800 leading-tight">Reminder 作成</h1>
                <p class="mt-2 text-sm text-gray-700">
                    通知内容の新規作成
                </p>
            </div>

            <div class="mt-4 sm:ml-16 sm:mt-0 sm:flex-none">
                @include('reminders._form_errors')
            </div>
        </div>
    </x-slot>

    <form action="{{ route('reminders.store') }}" method="POST" class="flow-root">
        @csrf

        <div class="space-y-12 sm:space-y-16">
            @include('reminders._form_fields')
        </div>

        <div class="mt-6 flex items-center justify-end gap-x-6">

            <input type="reset"
                class="rounded-md bg-white px-3 py-2 text-sm font-semibold text-gray-900 shadow-sm ring-1 ring-inset ring-gray-300 hover:bg-gray-50"
                value="Cancel">

            <button type="submit"
                class="inline-flex justify-center rounded-md bg-indigo-600 px-3 py-2 text-sm font-semibold text-white shadow-sm hover:bg-indigo-500 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-indigo-600">Save</button>
        </div>
    </form>

</x-app-layout>

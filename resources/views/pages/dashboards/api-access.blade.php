@php
    $text = fn (string $key, array $replace = []) => __('dashboard/api-access/index.' . $key, $replace);

    // Highest role a partner site may receive, lowest first (Guest: public content only)
    $roleOptions = collect(\App\Enums\Role::cases())->mapWithKeys(fn ($role) => [$role->value => $role->label()])->all();
    $fieldErrors = $errors->getBag('apiClient');
@endphp

<x-layout noindex darkOnly class="bg-slate-900" textColor="text-white">

    <!-- dashboards/api-access.blade.php (Administrators only) -->

    <x-slot name="title">{{ $text('title') }}</x-slot>

    <h2 class='text-right text-2xl font-bold pt-18 pb-6'>{{ __('dashboard/index.welcome', ['name' => $user->name]) }}
    </h2>

    <!-- UI - Left sidebar with main area -->
    <div x-data="{ sidebarOpen: true }" class="flex min-h-screen text-white">

        <x-dashboards::left-column />

        <!-- Right Column: Interactive Work Space Context -->
        <main :class="sidebarOpen ? 'hidden md:block' : 'block'" class="flex-1 min-w-0 pl-6 overflow-y-auto space-y-6">

            <!-- UI Segment: API Access -->
            <div class="w-full border rounded-sm border-slate-100">

                <div class="p-4">
                    <h2 class="text-lg font-bold text-slate-100">{{ $text('title') }}</h2>
                    <p class="mt-1 text-sm text-slate-300">{{ $text('intro') }}</p>
                </div>

                @if (session('status'))
                    <div class="mx-4 mb-4 w-fit p-2 border rounded-sm border-emerald-600 text-emerald-400 text-sm">
                        {{ session('status') }}
                    </div>
                @endif

                <!-- The token just created: shown on this response only (never stored, see ApiClientController) -->
                @if ($issued)
                    <div x-data="{ copied: false }" class="mx-4 mb-4 p-4 border-2 rounded-sm border-amber-400 bg-amber-950/40">
                        <p class="font-bold text-amber-200">{{ $text('issued_title', ['name' => $issued['name']]) }}</p>
                        <p class="mt-1 text-sm text-amber-100">{{ $text('issued_warning') }}</p>

                        <div class="mt-3 flex flex-col sm:flex-row gap-2">
                            <input id="issued_token" type="text" readonly value="{{ $issued['token'] }}" autocomplete="off" spellcheck="false"
                                @focus="$el.select()"
                                class="flex-1 min-w-0 p-2 font-mono text-sm bg-slate-950 border rounded-sm border-slate-300">
                            <button type="button"
                                @click="navigator.clipboard.writeText(document.getElementById('issued_token').value).then(() => copied = true)"
                                class="px-4 py-2 bg-sky-900 hover:bg-sky-950 text-white text-sm font-medium rounded outline-1 outline-white hover:outline-2 cursor-pointer">
                                <i class="fa-solid" :class="copied ? 'fa-check' : 'fa-copy'"></i>
                                <span x-text="copied ? @js($text('copied')) : @js($text('copy'))">{{ $text('copy') }}</span>
                            </button>
                        </div>
                    </div>
                @endif

                <!-- Partner websites -->
                <div class="px-4 pb-4">
                    <h3 class="text-base font-bold text-slate-100 mb-2">{{ $text('clients') }}</h3>

                    @if ($clients->isEmpty())
                        <p class="text-sm text-slate-400">{{ $text('none') }}</p>
                    @else
                        <div class="overflow-x-auto">
                            <table class="w-full text-sm text-left">
                                <thead>
                                    <tr class="border-b border-slate-100 text-slate-300 uppercase text-xs tracking-wider">
                                        <th class="py-2 px-2">{{ $text('name') }}</th>
                                        <th class="py-2 px-2">{{ $text('max_role') }}</th>
                                        <th class="py-2 px-2">{{ $text('created') }}</th>
                                        <th class="py-2 px-2">{{ $text('last_used') }}</th>
                                        <th class="py-2 px-2"></th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach ($clients as $client)
                                        @php($token = $client->tokens->first())
                                        <tr class="border-b border-slate-700">
                                            <td class="py-2 px-2 font-medium">{{ $client->name }}</td>
                                            <td class="py-2 px-2">{{ $client->max_role->label() }}</td>
                                            <td class="py-2 px-2 whitespace-nowrap">{{ $token?->created_at?->isoFormat('lll') ?? '—' }}</td>
                                            <td class="py-2 px-2 whitespace-nowrap">{{ $token?->last_used_at?->isoFormat('lll') ?? $text('never_used') }}</td>
                                            <td class="py-2 px-2 text-right">
                                                <form method="POST" action="{{ route('api-access.destroy', $client) }}"
                                                    @submit="if (!confirm(@js($text('revoke_confirm', ['name' => $client->name])))) $event.preventDefault()">
                                                    @csrf
                                                    @method('DELETE')
                                                    <button type="submit"
                                                        class="px-3 py-1.5 bg-red-900 hover:bg-red-950 text-white text-xs font-medium rounded outline-1 outline-white hover:outline-2 cursor-pointer">
                                                        <i class="fa-solid fa-ban mr-1"></i>{{ $text('revoke') }}
                                                    </button>
                                                </form>
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    @endif
                </div>
            </div>

            <!-- Create a token, or replace a site's token -->
            <div class="w-full border rounded-sm border-slate-100 p-4">
                <h3 class="text-base font-bold text-slate-100">{{ $text('new_token') }}</h3>
                <p class="mt-1 mb-4 text-xs text-slate-400">{{ $text('new_token_hint') }}</p>

                <form method="POST" action="{{ route('api-access.store') }}" class="max-w-lg">
                    @csrf

                    <x-inputs.text class="mb-4" id="api_client_name" name="name" bag="apiClient"
                        :label="$text('name')" :placeholder="$text('name_placeholder')" />

                    <x-inputs.select id="api_client_max_role" name="max_role" bag="apiClient" :value="old('max_role', 'guest')"
                        :options="$roleOptions" :label="$text('max_role')" />

                    @if ($fieldErrors->any())
                        <p class="mb-3 text-sm text-red-400">{{ $fieldErrors->first() }}</p>
                    @endif

                    <x-submit class="sm:w-auto">{{ $text('create') }}</x-submit>
                </form>
            </div>

        </main>
    </div>

</x-layout>

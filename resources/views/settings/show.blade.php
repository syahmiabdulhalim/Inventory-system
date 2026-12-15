<x-shop-layout title="Settings">
    <div class="grid items-start gap-3 lg:grid-cols-[14rem_minmax(0,1fr)] lg:[&>*:nth-child(n+3)]:col-start-2">
        <nav aria-label="Settings" class="flex gap-1 overflow-x-auto rounded-2xl border border-rule bg-white p-2 shadow-card lg:sticky lg:top-[4.75rem] lg:flex-col">
            @foreach (App\Support\Settings::MODULES as $key => $label)
                <a href="{{ route('settings.show', $key) }}" @if ($key === $module) aria-current="page" @endif
                    class="whitespace-nowrap rounded-lg px-3 py-2 text-sm font-medium focus-visible:outline focus-visible:outline-2 focus-visible:outline-board {{ $key === $module ? 'bg-board/10 text-board' : 'text-steel hover:bg-mist hover:text-ink' }}">{{ $label }}</a>
            @endforeach
        </nav>

        @if ($module === 'roles')
            @include('settings.roles')
        @elseif ($module === 'activity')
            @include('settings.activity')
        @else
        <x-panel aria-labelledby="settings-heading">
            <h2 id="settings-heading" class="font-semibold">{{ App\Support\Settings::MODULES[$module] }}</h2>
            @if ($module === 'marketplaces')
                <p class="mt-1 text-sm text-steel">Keys saved here are used instead of the ones in the server's .env file. Connect each shop on the <a href="{{ route('channels.index') }}" class="font-medium text-board underline underline-offset-4">Marketplaces</a> page.</p>
            @endif

            <form action="{{ route('settings.update', $module) }}" method="POST" class="mt-4 max-w-xl space-y-5">
                @csrf
                @method('PUT')
                @foreach ($fields as $key => $field)
                    @php($name = str_replace('.', '_', $key))
                    @php($value = App\Support\Settings::get($key))
                    @if ($field['type'] === 'bool')
                        <div class="flex items-start gap-3">
                            <input type="hidden" name="{{ $name }}" value="0">
                            <input type="checkbox" id="{{ $name }}" name="{{ $name }}" value="1" @checked(old($name, $value)) @if ($field['hint']) aria-describedby="{{ $name }}-hint" @endif
                                class="mt-0.5 h-5 w-5 rounded border-steel text-board focus:ring-board">
                            <div>
                                <label for="{{ $name }}" class="text-sm font-medium">{{ $field['label'] }}</label>
                                @if ($field['hint'])<p id="{{ $name }}-hint" class="text-sm text-steel">{{ $field['hint'] }}</p>@endif
                            </div>
                        </div>
                    @elseif ($field['type'] === 'choice')
                        <div>
                            <label for="{{ $name }}" class="text-sm font-medium">{{ $field['label'] }}</label>
                            <select id="{{ $name }}" name="{{ $name }}" class="mt-1 block w-full rounded-lg border-steel bg-white text-sm focus:border-board focus:ring-board">
                                @foreach ($field['choices'] as $choice => $text)
                                    <option value="{{ $choice }}" @selected(old($name, $value) === $choice)>{{ $text }}</option>
                                @endforeach
                            </select>
                        </div>
                    @elseif ($field['type'] === 'secret')
                        @php($saved = App\Support\Settings::isSaved($key))
                        <div>
                            {{-- Secrets are never sent back to the browser. --}}
                            <x-product-field :name="$name" :label="$field['label']" type="password" autocomplete="new-password" maxlength="255"
                                :hint="$saved ? 'Saved. '.$field['hint'] : (filled($value) ? 'Set in .env. Save one here to replace it.' : 'Not set.')" />
                            @if ($saved)
                                <label class="mt-1 flex items-center gap-2 text-sm"><input type="checkbox" name="clear_{{ $name }}" value="1" class="rounded border-steel text-reorder focus:ring-reorder">Remove the saved one</label>
                            @endif
                        </div>
                    @else
                        <x-product-field :name="$name" :label="$field['label']" :type="$field['type'] === 'int' ? 'number' : 'text'" :value="$value" :hint="$field['hint']"
                            :min="$field['type'] === 'int' ? 0 : null" maxlength="255" />
                    @endif
                @endforeach
                <x-shop-button>Save {{ strtolower(App\Support\Settings::MODULES[$module]) }} settings</x-shop-button>
            </form>
        </x-panel>
        @endif

        @if ($module === 'stock')
            @include('settings.stock-reasons')
        @endif
    </div>
</x-shop-layout>

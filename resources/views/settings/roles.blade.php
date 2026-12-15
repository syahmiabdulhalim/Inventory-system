@php
    $modules = App\Support\Access::MODULES;
    $open = (int) request('open');
    $box = 'h-5 w-5 rounded border-steel text-board focus:ring-board disabled:opacity-50';
@endphp
{{-- One grid cell beside the settings menu, so the cards stack without gaps. --}}
<div class="min-w-0 space-y-3">
<x-panel aria-labelledby="settings-heading">
    <h2 id="settings-heading" class="font-semibold">User types</h2>
    <p class="mt-1 max-w-prose text-sm text-steel">
        Each person has one type. Its ticks decide which modules they see and what they can change, and whether they see their own branch or all of them.
        Give people a type on the <a href="{{ route('branches.index', ['tab' => 'people']) }}" class="font-medium text-board underline underline-offset-4">Branches</a> page.
    </p>
    <p class="mt-2 max-w-prose text-sm text-steel">"Settings: change" lets someone change every type, their own included. Keep it for the people who run the shop.</p>
    <x-shop-button type="button" data-dialog="add-type" class="mt-4"><x-icon name="plus" class="!h-4 !w-4" />Add user type</x-shop-button>
</x-panel>

@foreach ($roles as $role)
    @php
        $bag = $errors->getBag('type'.$role->id);
        $has = $role->permissions->pluck('name')->all();
        $locked = $role->name === 'admin';
        $builtIn = in_array($role->name, ['admin', 'manager', 'staff']);
        $count = $locked ? count(App\Support\Access::permissions()) : count($has);
    @endphp
    <x-panel>
        <details @if ($open === $role->id || $bag->any()) open @endif class="group">
            <summary class="flex cursor-pointer list-none flex-wrap items-center gap-x-3 gap-y-1 rounded-lg focus-visible:outline focus-visible:outline-2 focus-visible:outline-board [&::-webkit-details-marker]:hidden">
                <x-icon name="chevron" class="!h-4 !w-4 text-steel transition-transform group-open:rotate-90" />
                <span class="font-semibold">{{ ucfirst($role->name) }}</span>
                <span class="text-sm text-steel">{{ App\Support\Access::SCOPES[$locked ? 'all' : $role->branch_scope] }} · {{ $count }} of {{ count(App\Support\Access::permissions()) }} ticks · {{ $role->users_count }} {{ Str::plural('person', $role->users_count) }}</span>
            </summary>

            @if ($locked)
                <p class="mt-4 text-sm text-steel">Admins always see and change everything in every branch, so the shop can never be locked out. It can't be changed or removed.</p>
            @else
                <form action="{{ route('roles.update', $role) }}" method="POST" class="mt-4 space-y-5"
                    x-data="{ ticks: {{ Js::from(old('permissions', $has)) }} }">
                    @csrf
                    @method('PUT')
                    @if ($bag->any())
                        <p role="alert" class="text-sm font-medium text-reorder">{{ $bag->first() }}</p>
                    @endif
                    @unless ($builtIn)
                        <div class="max-w-sm">
                            <label for="name-{{ $role->id }}" class="text-sm font-medium">Name</label>
                            <input id="name-{{ $role->id }}" name="name" value="{{ old('name', $role->name) }}" required minlength="2" maxlength="40"
                                class="mt-1 block w-full rounded-lg border-steel text-sm focus:border-board focus:ring-board">
                        </div>
                    @endunless
                    <fieldset>
                        <legend class="text-sm font-medium">Branches</legend>
                        <div class="mt-1 flex flex-wrap gap-x-6 gap-y-2">
                            @foreach (App\Support\Access::SCOPES as $value => $label)
                                <label class="flex items-center gap-2 text-sm">
                                    <input type="radio" name="branch_scope" value="{{ $value }}" @checked(old('branch_scope', $role->branch_scope) === $value) class="h-4 w-4 border-steel text-board focus:ring-board">{{ $label }}
                                </label>
                            @endforeach
                        </div>
                    </fieldset>

                    <x-table caption="What {{ ucfirst($role->name) }} can do" :columns="['Module', 'See' => 'right', 'Change' => 'right']">
                        @foreach ($modules as $key => [$name, $see, $change])
                            <tr class="border-t border-rule align-top">
                                <td class="py-2.5 pr-4">
                                    <span class="font-medium">{{ $name }}</span>
                                    <span class="block text-sm text-steel">{{ $see }}@if ($see && $change)<br>@endif{{ $change ? 'Change: '.lcfirst($change) : '' }}</span>
                                </td>
                                @foreach (['view' => $see, 'manage' => $change] as $level => $text)
                                    <td class="py-2.5 pl-4 text-right">
                                        @if ($text)
                                            @php($perm = $key.'.'.$level)
                                            <label class="inline-flex"><span class="sr-only">{{ $name }}: {{ $level === 'view' ? 'see' : 'change' }}</span>
                                                <input type="checkbox" name="permissions[]" value="{{ $perm }}" x-model="ticks" class="{{ $box }}"
                                                    @if ($level === 'manage' && $see) @change="if ($event.target.checked && ! ticks.includes('{{ $key }}.view')) ticks.push('{{ $key }}.view')" @endif
                                                    @if ($level === 'view' && $change) @change="if (! $event.target.checked) ticks = ticks.filter(t => t !== '{{ $key }}.manage')" @endif>
                                            </label>
                                        @else
                                            <span class="text-steel" aria-hidden="true">—</span>
                                        @endif
                                    </td>
                                @endforeach
                            </tr>
                        @endforeach
                    </x-table>
                    <p class="text-sm text-steel">Ticking Change ticks See too: you can't change what you can't open.</p>

                    <div class="flex flex-wrap items-center gap-3">
                        <x-shop-button>Save {{ ucfirst($role->name) }}</x-shop-button>
                    </div>
                </form>
                @unless ($builtIn)
                    <form action="{{ route('roles.destroy', $role) }}" method="POST" class="mt-3" data-confirm="Remove the {{ $role->name }} type?" data-confirm-detail="Nobody has it now. You can make it again from a preset." data-confirm-button="Remove type">
                        @csrf
                        @method('DELETE')
                        <button type="submit" class="text-sm font-medium text-reorder underline-offset-4 hover:underline">Remove {{ $role->name }}</button>
                    </form>
                @endunless
            @endif
        </details>
    </x-panel>
@endforeach

@php($bag = $errors->getBag('newType'))
<x-popout id="add-type" title="Add a user type" :open="$bag->any()">
    <p class="text-sm text-steel">Start from the layer in your organisation closest to it, then change its ticks.</p>
    <form action="{{ route('roles.store') }}" method="POST" class="mt-4 space-y-4">
        @csrf
        <div>
            <label for="new-type-name" class="text-sm font-medium">Name</label>
            <input id="new-type-name" name="name" value="{{ old('name') }}" required minlength="2" maxlength="40" placeholder="Like Cashier or Storekeeper" autocomplete="off" autofocus
                class="mt-1 block w-full rounded-lg text-sm focus:border-board focus:ring-board {{ $bag->has('name') ? 'border-reorder' : 'border-steel' }}"
                @if ($bag->has('name')) aria-invalid="true" aria-describedby="new-type-name-error" @endif>
            @if ($bag->has('name'))<p id="new-type-name-error" class="mt-1 text-sm font-medium text-reorder">{{ $bag->first('name') }}</p>@endif
        </div>
        <div>
            <label for="new-type-preset" class="text-sm font-medium">Start from</label>
            <select id="new-type-preset" name="preset" class="mt-1 block w-full rounded-lg border-steel bg-white text-sm focus:border-board focus:ring-board">
                @foreach (App\Support\Access::presets() as $key => [$label, $scope])
                    <option value="{{ $key }}" @selected(old('preset', 'branch_staff') === $key)>{{ $label }} ({{ strtolower(App\Support\Access::SCOPES[$scope]) }})</option>
                @endforeach
            </select>
            @if ($bag->has('preset'))<p class="mt-1 text-sm font-medium text-reorder">{{ $bag->first('preset') }}</p>@endif
        </div>
        <div class="flex items-center gap-3">
            <x-shop-button><x-icon name="plus" class="!h-4 !w-4" />Add type</x-shop-button>
            <button type="button" data-dialog-close class="rounded-lg px-2 py-1.5 text-sm font-medium underline-offset-4 hover:underline focus-visible:outline focus-visible:outline-2 focus-visible:outline-board">Cancel</button>
        </div>
    </form>
</x-popout>
</div>

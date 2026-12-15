<x-shop-layout title="Branches">
    @php
        $select = 'rounded-lg border-steel py-1.5 text-sm focus:border-board focus:ring-board';
        $link = 'rounded-lg px-2 py-1.5 text-sm font-medium text-board underline-offset-4 hover:underline focus-visible:outline focus-visible:outline-2 focus-visible:outline-board';
        $filtered = filled($filters['search']) || filled($filters['branch'] ?? null) || filled($filters['role'] ?? null);
        $viewing = App\Models\Branches\Branch::current();
    @endphp
    @if ($tab !== 'shopify')
        <x-slot:actions>
            <x-shop-button type="button" data-dialog="{{ $tab === 'people' ? 'add-person' : 'add-branch' }}"><x-icon name="plus" class="!h-4 !w-4" />{{ $tab === 'people' ? 'Add person' : 'Add branch' }}</x-shop-button>
        </x-slot:actions>
    @endif

    {{-- One thing at a time: each tab is its own address, so filters, pages and Back keep working. --}}
    <nav aria-label="Branches sections" class="flex gap-1 overflow-x-auto border-b border-rule">
        @foreach (['branches' => ['Branches', $allBranches->count(), 'store'], 'people' => ['People', $peopleCount, 'user'], 'shopify' => ['Shopify', null, 'globe']] as $key => [$label, $count, $icon])
            <a href="{{ route('branches.index', ['tab' => $key]) }}" @if ($tab === $key) aria-current="page" @endif
                class="-mb-px flex items-center gap-2 whitespace-nowrap border-b-2 px-3 py-2.5 text-sm font-medium focus-visible:outline focus-visible:outline-2 focus-visible:outline-board {{ $tab === $key ? 'border-board text-board' : 'border-transparent text-steel hover:text-ink' }}">
                <x-icon :name="$icon" class="!h-4 !w-4" />{{ $label }}
                @if ($count !== null)<span class="rounded-full bg-mist px-1.5 text-xs tabular-nums text-steel">{{ number_format($count) }}</span>@endif
            </a>
        @endforeach
    </nav>

    <div class="space-y-3">
        @if ($tab === 'branches')
        <x-popout id="add-branch" title="Add a branch" :open="$errors->has('branch_name')">
            <form action="{{ route('branches.store') }}" method="POST" class="space-y-4">
                @csrf
                <x-product-field name="branch_name" label="Name" hint="Every product starts at 0 there." required maxlength="100" autocomplete="off" autofocus />
                <div class="flex items-center gap-3">
                    <x-shop-button><x-icon name="plus" class="!h-4 !w-4" />Add branch</x-shop-button>
                    <button type="button" data-dialog-close class="rounded-lg px-2 py-1.5 text-sm font-medium underline-offset-4 hover:underline focus-visible:outline focus-visible:outline-2 focus-visible:outline-board">Cancel</button>
                </div>
            </form>
        </x-popout>
        <x-panel aria-labelledby="branches-heading" class="min-w-0"
            x-data="{ open: {{ Js::from($branches->count() <= 3 ? $branches->pluck('id')->mapWithKeys(fn ($id) => [$id => true]) : (object) []) }} }">
            <x-list-header id="branches-heading" :title="number_format($branches->total()).' '.Str::plural('branch', $branches->total())">
                <x-list-search :action="route('branches.index')" name="branch_search" :value="$branchSearch" :keep="['tab' => 'branches']" placeholder="Search branches" />
            </x-list-header>

            @if ($branches->isEmpty())
                <p class="mt-6">No branch matches "{{ $branchSearch }}". <a href="{{ route('branches.index', ['tab' => 'branches']) }}" class="font-medium text-board underline underline-offset-4 hover:text-ink">Show all branches</a></p>
            @else
                <x-table class="mt-3" caption="Branches with their people, stock and where they sell"
                    :columns="['Branch', 'People' => 'right wide', 'In stock' => 'right', 'To reorder' => 'right', 'Stock value' => 'right wide', 'Sells on' => 'left wide']">
                    @foreach ($branches as $branch)
                        @php
                            // The branch's sales channels, each with how it is doing.
                            $channels = collect([
                                ['Shopify', $branch->shopify_location_id ? 'Linked' : null, route('branches.index', ['tab' => 'shopify']), false],
                                ['Walmart', $branch->walmart_linked ? 'Linked' : null, route('walmart.index'), false],
                            ])->filter(fn ($c) => $c[1])->merge(($connections[$branch->id] ?? collect())->map(fn ($c) => [
                                $c->label().($c->shop_name ? ' · '.$c->shop_name : ''), $c->last_error ? 'Needs attention' : 'Connected', route('channels.index'), (bool) $c->last_error,
                            ]));
                        @endphp
                        {{-- Parent row: the branch. --}}
                        <tr class="border-t border-rule align-middle hover:bg-mist">
                            <td class="py-3 pr-4">
                                <button type="button" @click="open[{{ $branch->id }}] = ! open[{{ $branch->id }}]" :aria-expanded="(!! open[{{ $branch->id }}]).toString()" aria-controls="branch-{{ $branch->id }}-children"
                                    class="flex items-center gap-2 rounded-lg text-left focus-visible:outline focus-visible:outline-2 focus-visible:outline-board">
                                    <x-icon name="chevron" class="!h-4 !w-4 shrink-0 text-steel transition-transform" x-bind:class="open[{{ $branch->id }}] && 'rotate-90'" />
                                    <span class="break-words font-medium">{{ $branch->name }}</span>
                                    @if ($viewing?->is($branch))
                                        <span class="rounded-full bg-board/10 px-2 py-0.5 text-xs font-medium text-board">Viewing</span>
                                    @endif
                                </button>
                            </td>
                            <td class="py-3 pl-4 text-right max-sm:hidden">{{ number_format($branch->users_count) }}</td>
                            <td class="py-3 pl-4 text-right font-semibold">{{ number_format((int) $branch->units) }}</td>
                            <td class="py-3 pl-4 text-right {{ $branch->reorder_count ? 'font-semibold text-reorder' : 'text-steel' }}">{{ number_format($branch->reorder_count) }}</td>
                            <td class="py-3 pl-4 text-right max-sm:hidden">{{ App\Support\Settings::money($branch->stock_value) }}</td>
                            <td class="py-3 pl-6 max-sm:hidden">
                                @forelse ($channels as [$name])
                                    <span class="mr-1 inline-block rounded-full bg-mist px-2 py-0.5 text-xs font-medium">{{ Str::before($name, ' · ') }}</span>
                                @empty
                                    <span class="text-steel">In shop only</span>
                                @endforelse
                            </td>
                        </tr>
                        {{-- Children: who works there, and where its stock is sold. --}}
                        <tr id="branch-{{ $branch->id }}-children" x-show="open[{{ $branch->id }}]" x-cloak>
                            <td colspan="6" class="pb-4 pl-6 pt-1 max-sm:pl-2">
                                <div class="grid grid-cols-1 gap-3 border-l-2 border-rule pl-4 md:grid-cols-2">
                                    <section aria-label="People at {{ $branch->name }}">
                                        <div class="flex items-baseline justify-between gap-3">
                                            <h3 class="text-xs font-semibold uppercase tracking-wider text-steel">People</h3>
                                            <a href="{{ route('branches.index', ['tab' => 'people', 'branch' => $branch->id]) }}" class="text-sm font-medium text-board underline-offset-4 hover:underline">Manage<span class="sr-only"> people at {{ $branch->name }}</span></a>
                                        </div>
                                        <ul class="mt-1">
                                            @forelse ($branch->users as $person)
                                                <li class="flex items-center justify-between gap-3 py-1.5">
                                                    <span class="min-w-0 break-words">{{ $person->name }}{{ $person->is(auth()->user()) ? ' (you)' : '' }}</span>
                                                    <span class="shrink-0 rounded-full bg-mist px-2 py-0.5 text-xs font-medium">{{ ucfirst($person->getRoleNames()->first() ?? 'No role') }}</span>
                                                </li>
                                            @empty
                                                <li class="py-1.5 text-steel">No one works here yet.</li>
                                            @endforelse
                                        </ul>
                                    </section>
                                    <section aria-label="Where {{ $branch->name }} sells">
                                        <div class="flex items-baseline justify-between gap-3">
                                            <h3 class="text-xs font-semibold uppercase tracking-wider text-steel">Sells on</h3>
                                            <a href="{{ route('channels.index') }}" class="text-sm font-medium text-board underline-offset-4 hover:underline">Connect a shop</a>
                                        </div>
                                        <ul class="mt-1">
                                            <li class="flex items-center justify-between gap-3 py-1.5"><span>In shop</span><span class="text-xs font-medium text-steel">Always</span></li>
                                            @foreach ($channels as [$name, $status, $url, $problem])
                                                <li class="flex items-center justify-between gap-3 py-1.5">
                                                    <a href="{{ $url }}" class="min-w-0 break-words underline-offset-4 hover:underline">{{ $name }}</a>
                                                    <span class="shrink-0 rounded-full px-2 py-0.5 text-xs font-medium {{ $problem ? 'bg-reorder/10 text-reorder' : 'bg-board/10 text-board' }}">{{ $status }}</span>
                                                </li>
                                            @endforeach
                                        </ul>
                                    </section>
                                </div>
                            </td>
                        </tr>
                    @endforeach
                </x-table>
                <div class="mt-2 flex flex-wrap items-center justify-between gap-3">
                    <p class="text-xs text-steel">Open a branch to see its people and where it sells. Stock value is at cost price; products without a cost count as 0.</p>
                    <div class="flex gap-1">
                        <button type="button" @click="{{ $branches->pluck('id')->map(fn ($id) => "open[$id] = true")->implode('; ') }}" class="{{ $link }}">Open all</button>
                        <button type="button" @click="open = {}" class="{{ $link }}">Close all</button>
                    </div>
                </div>
                @if ($unassigned)
                    <p class="mt-3 rounded-lg bg-warn/10 px-3 py-2 text-sm">
                        {{ number_format($unassigned) }} {{ Str::plural('person', $unassigned) }} not in a branch yet.
                        <a href="{{ route('branches.index', ['tab' => 'people', 'branch' => 'none']) }}" class="font-medium text-board underline underline-offset-4">Put them in one</a>
                    </p>
                @endif
            @endif
            {{ $branches->links() }}
        </x-panel>
        @endif

        @if ($tab === 'people')
        @if (session('temporary_password'))
            {{-- The email failed: shown once, to pass on in person. --}}
            <div role="alert" class="rounded-2xl border border-warn bg-white px-5 py-4 shadow-card">
                <p class="font-semibold">The email to {{ session('temporary_password')['name'] }} could not be sent.</p>
                <p class="mt-1 text-sm">Give them this temporary password yourself, in person or by phone. It is shown only now and works for {{ App\Models\User::TEMP_PASSWORD_HOURS }} hours.</p>
                <p class="mt-2 font-mono text-lg tracking-wider">{{ session('temporary_password')['password'] }}</p>
                <p class="mt-1 text-sm text-steel">Check the mail settings (MAIL_ in .env) so the next one goes by email.</p>
            </div>
        @endif
        <x-panel aria-labelledby="people-heading" class="min-w-0">
            <x-list-header id="people-heading" :title="number_format($people->total()).' '.Str::plural('person', $people->total())" />
            <p class="mt-1 text-sm text-steel">Staff only see and change stock at their own branch. Admins and managers can switch to any branch.</p>

            <form action="{{ route('branches.index') }}" method="GET" role="search" class="mt-3 flex flex-wrap items-end gap-2">
                <input type="hidden" name="tab" value="people">
                <div class="min-w-[12rem] flex-1">
                    <label for="people-search" class="text-sm font-medium">Name or email</label>
                    <input type="search" id="people-search" name="search" value="{{ $filters['search'] }}" maxlength="255" autocomplete="off"
                        class="mt-1 block w-full rounded-lg border-steel py-1.5 text-sm focus:border-board focus:ring-board">
                </div>
                <div>
                    <label for="people-branch" class="text-sm font-medium">Branch</label>
                    <select id="people-branch" name="branch" class="{{ $select }} mt-1 block">
                        <option value="">All branches</option>
                        <option value="none" @selected(($filters['branch'] ?? null) === 'none')>No branch</option>
                        @foreach ($allBranches as $option)
                            <option value="{{ $option->id }}" @selected((string) ($filters['branch'] ?? '') === (string) $option->id)>{{ $option->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label for="people-role" class="text-sm font-medium">Role</label>
                    <select id="people-role" name="role" class="{{ $select }} mt-1 block">
                        <option value="">All roles</option>
                        @foreach (App\Http\Controllers\Users\UserController::roles() as $value => $label)
                            <option value="{{ $value }}" @selected(($filters['role'] ?? null) === $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <button type="submit" class="rounded-lg border border-steel bg-white px-3 py-1.5 text-sm font-medium hover:bg-mist focus-visible:outline focus-visible:outline-2 focus-visible:outline-board">Filter</button>
                @if ($filtered)
                    <a href="{{ route('branches.index', ['tab' => 'people']) }}" class="{{ $link }}">Clear</a>
                @endif
            </form>

            <x-table :columns="['Person', 'Role', 'Branch', '']" caption="People, their role and branch" class="mt-3" stack>
                @forelse ($people as $person)
                    @php($bag = $errors->getBag('person'.$person->id))
                    @php($form = 'person-'.$person->id)
                    <tr class="border-t border-rule align-top hover:bg-mist max-sm:grid max-sm:grid-cols-2 max-sm:gap-x-2 max-sm:gap-y-2 max-sm:py-3">
                        <td class="py-2 pr-4 max-sm:col-span-2 max-sm:p-0">
                            <p class="break-words font-medium {{ $person->isActive() ? '' : 'text-steel line-through' }}">{{ $person->name }}{{ $person->is(auth()->user()) ? ' (you)' : '' }}</p>
                            <p class="break-words text-steel">{{ $person->email }}</p>
                            <p class="mt-0.5 text-xs">
                                @if (! $person->isActive())
                                    <span class="font-semibold text-reorder">Turned off {{ $person->deactivated_at->tz(config('app.shop_timezone'))->format('j M Y') }}</span>
                                @elseif ($person->must_change_password)
                                    <span class="font-semibold {{ $person->password_expires_at?->isPast() ? 'text-reorder' : 'text-ink' }}">{{ $person->password_expires_at?->isPast() ? 'Temporary password ran out' : 'Not signed in yet' }}</span>
                                @else
                                    <span class="text-steel">{{ $person->last_login_at ? 'Last signed in '.$person->last_login_at->diffForHumans() : 'Never signed in' }}</span>
                                @endif
                            </p>
                            @if ($bag->any())
                                <p id="{{ $form }}-error" class="mt-1 font-medium text-reorder">{{ $bag->first() }}</p>
                            @endif
                        </td>
                        <td class="py-2 pr-4 max-sm:p-0">
                            <label for="role-{{ $person->id }}" class="sr-only">Role for {{ $person->name }}</label>
                            <select id="role-{{ $person->id }}" name="role" form="{{ $form }}" class="{{ $select }} max-sm:w-full" @if ($bag->any()) aria-describedby="{{ $form }}-error" @endif>
                                @if (! $person->getRoleNames()->first())<option value="" selected>No role</option>@endif
                                @foreach (App\Http\Controllers\Users\UserController::roles() as $value => $label)
                                    <option value="{{ $value }}" @selected($person->hasRole($value))>{{ $label }}</option>
                                @endforeach
                            </select>
                        </td>
                        <td class="py-2 pr-4 max-sm:p-0">
                            <label for="branch-{{ $person->id }}" class="sr-only">Branch for {{ $person->name }}</label>
                            <select id="branch-{{ $person->id }}" name="branch_id" form="{{ $form }}" class="{{ $select }} max-sm:w-full">
                                <option value="">No branch</option>
                                @foreach ($allBranches as $option)
                                    <option value="{{ $option->id }}" @selected($person->branch_id === $option->id)>{{ $option->name }}</option>
                                @endforeach
                            </select>
                        </td>
                        <td class="py-2 text-right max-sm:col-span-2 max-sm:p-0 max-sm:text-left">
                            {{-- Row inputs join this form through their form attribute; a form can't wrap a table row. --}}
                            <form id="{{ $form }}" action="{{ route('users.update', $person) }}" method="POST">
                                @csrf
                                @method('PUT')
                                <button type="submit" class="{{ $link }}">Save<span class="sr-only"> {{ $person->name }}</span></button>
                            </form>
                            {{-- On- and off-boarding. Your own account is changed on your Profile; only admins change admins. --}}
                            @if (! $person->is(auth()->user()) && (! $person->hasRole('admin') || auth()->user()->hasRole('admin')))
                                <div class="mt-1 flex flex-wrap justify-end gap-x-1 max-sm:justify-start">
                                    @if ($person->isActive())
                                        <form action="{{ route('users.temporary-password', $person) }}" method="POST"
                                            data-confirm="Send {{ $person->name }} a new temporary password?" data-confirm-detail="Their current password stops working. They choose a new one when they sign in." data-confirm-button="Send" data-confirm-tone="go">
                                            @csrf
                                            <button type="submit" class="{{ $link }} text-xs">New password<span class="sr-only"> for {{ $person->name }}</span></button>
                                        </form>
                                        <form action="{{ route('users.deactivate', $person) }}" method="POST"
                                            data-confirm="Turn off {{ $person->name }}?" data-confirm-detail="They are signed out everywhere and can't sign in. Alerts and emails to them stop. Their history stays, and you can turn them on again." data-confirm-button="Turn off">
                                            @csrf
                                            <button type="submit" class="{{ $link }} text-xs !text-reorder">Turn off<span class="sr-only"> {{ $person->name }}</span></button>
                                        </form>
                                    @else
                                        <form action="{{ route('users.reactivate', $person) }}" method="POST"
                                            data-confirm="Turn {{ $person->name }} on again?" data-confirm-detail="They get a new temporary password by email." data-confirm-button="Turn on" data-confirm-tone="go">
                                            @csrf
                                            <button type="submit" class="{{ $link }} text-xs">Turn on again<span class="sr-only"> {{ $person->name }}</span></button>
                                        </form>
                                    @endif
                                </div>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr class="border-t border-rule"><td colspan="4" class="py-4 text-steel">No one matches. <a href="{{ route('branches.index', ['tab' => 'people']) }}" class="font-medium text-board underline underline-offset-4">Show everyone</a></td></tr>
                @endforelse
            </x-table>
            {{ $people->links() }}
        </x-panel>

        {{-- Opened by "Add person" at the top. --}}
        <x-popout id="add-person" title="Add a person" :open="$errors->getBag('newPerson')->any()">
            <form action="{{ route('users.store') }}" method="POST" class="space-y-4">
                @csrf
                <div class="grid gap-4 sm:grid-cols-2">
                    <x-product-field name="name" id="new_name" label="Name" bag="newPerson" required maxlength="255" autocomplete="off" autofocus />
                    <x-product-field name="email" id="new_email" label="Email" type="email" bag="newPerson" hint="They get an email here with a temporary password, to change when they first sign in." required maxlength="255" autocomplete="off" />
                    @foreach (['role' => ['Role', App\Http\Controllers\Users\UserController::roles()], 'branch_id' => ['Branch', $allBranches->pluck('name', 'id')->all()]] as $field => [$label, $options])
                        @php($error = $errors->getBag('newPerson')->first($field))
                        <div>
                            <label for="new_{{ $field }}" class="text-sm font-medium">{{ $label }}</label>
                            <select id="new_{{ $field }}" name="{{ $field }}" @if ($field === 'role') required @endif @if ($error) aria-invalid="true" aria-describedby="new_{{ $field }}-error" @endif
                                class="mt-1 block w-full rounded-lg bg-white text-sm focus:border-board focus:ring-board {{ $error ? 'border-reorder' : 'border-steel' }}">
                                <option value="">{{ $field === 'role' ? 'Choose a role' : 'No branch' }}</option>
                                @foreach ($options as $value => $text)
                                    <option value="{{ $value }}" @selected((string) old($field) === (string) $value)>{{ $text }}</option>
                                @endforeach
                            </select>
                            @if ($error)
                                <p id="new_{{ $field }}-error" class="mt-1 text-sm font-medium text-reorder">{{ $error }}</p>
                            @endif
                        </div>
                    @endforeach
                </div>
                <div class="flex items-center gap-3">
                    <x-shop-button><x-icon name="plus" class="!h-4 !w-4" />Add person</x-shop-button>
                    <button type="button" data-dialog-close class="rounded-lg px-2 py-1.5 text-sm font-medium underline-offset-4 hover:underline focus-visible:outline focus-visible:outline-2 focus-visible:outline-board">Cancel</button>
                </div>
            </form>
        </x-popout>
        @endif

        @if ($tab === 'shopify')
        <x-panel aria-labelledby="shopify-heading">
            <h2 id="shopify-heading" class="font-semibold">Shopify</h2>
            @if ($locations === null)
                <p class="mt-1 text-sm text-steel">Not connected. Linking a branch to a Shopify location keeps their stock the same. Setting it up needs your web developer once.</p>
                <details class="mt-3 text-sm">
                    <summary class="cursor-pointer font-medium text-steel hover:text-ink">Details for your developer</summary>
                    <p class="mt-2 text-steel">Add <code class="text-ink">SHOPIFY_STORE</code>, <code class="text-ink">SHOPIFY_CLIENT_ID</code> and <code class="text-ink">SHOPIFY_CLIENT_SECRET</code> to the server's .env, then run <code class="text-ink">php artisan shopify:webhooks</code>.</p>
                </details>
            @elseif ($locations === false)
                <p class="mt-1 text-sm font-medium text-reorder">Could not reach Shopify. Check the store name and app credentials, then reload this page.</p>
            @else
                <p class="mt-1 text-sm text-steel">Link a branch to a Shopify location to keep their stock the same. Products are matched by SKU. When you link a branch, its numbers here replace the location's numbers in Shopify.</p>
                @error('shopify_location_id')
                    <p class="mt-2 text-sm font-medium text-reorder">{{ $message }}</p>
                @enderror
                <ul class="mt-2">
                    @foreach ($allBranches as $branch)
                        <li class="flex flex-wrap items-center justify-between gap-3 border-b border-rule py-3 last:border-b-0">
                            <span class="break-words font-medium">{{ $branch->name }}</span>
                            <form action="{{ route('branches.shopify.update', $branch) }}" method="POST" class="flex items-center gap-2">
                                @csrf
                                @method('PUT')
                                <label for="location-{{ $branch->id }}" class="sr-only">Shopify location for {{ $branch->name }}</label>
                                <select id="location-{{ $branch->id }}" name="shopify_location_id" class="rounded-lg border-steel py-1.5 text-sm focus:border-board focus:ring-board">
                                    <option value="">Not linked</option>
                                    @foreach ($locations as $id => $name)
                                        <option value="{{ $id }}" @selected($branch->shopify_location_id === $id)>{{ $name }}</option>
                                    @endforeach
                                </select>
                                <button type="submit" class="rounded-lg px-2 py-1.5 text-sm font-medium text-board underline-offset-4 hover:underline focus-visible:outline focus-visible:outline-2 focus-visible:outline-board">Save<span class="sr-only"> Shopify location for {{ $branch->name }}</span></button>
                            </form>
                        </li>
                    @endforeach
                </ul>
            @endif
        </x-panel>
        @endif
    </div>
</x-shop-layout>

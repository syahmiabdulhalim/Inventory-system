<x-shop-layout title="Branches">
    <div class="grid items-start gap-3 xl:grid-cols-[22rem_minmax(0,1fr)]">
        <x-panel aria-labelledby="branches-heading">
            <h2 id="branches-heading" class="font-semibold">{{ $branches->count() }} {{ Str::plural('branch', $branches->count()) }}</h2>
            <ul class="mt-1">
                @foreach ($branches as $branch)
                    <li class="flex justify-between gap-4 border-b border-rule py-3 last:border-b-0">
                        <span class="break-words font-medium">{{ $branch->name }}</span>
                        <span class="shrink-0 text-sm text-steel">{{ $branch->users_count }} {{ Str::plural('person', $branch->users_count) }}</span>
                    </li>
                @endforeach
            </ul>
            <form action="{{ route('branches.store') }}" method="POST" class="mt-4 space-y-4 border-t border-rule pt-4">
                @csrf
                <x-product-field name="name" label="New branch name" hint="Every product starts at 0 there." required maxlength="255" />
                <x-shop-button><x-icon name="plus" class="!h-4 !w-4" />Add branch</x-shop-button>
            </form>
        </x-panel>

        <x-panel aria-labelledby="people-heading">
            <h2 id="people-heading" class="font-semibold">Who works where</h2>
            <p class="mt-1 text-sm text-steel">Staff only see and change stock at their own branch. Admins and managers can switch to any branch.</p>
            <ul class="mt-2">
                @foreach ($people as $person)
                    <li class="flex flex-wrap items-center justify-between gap-3 border-b border-rule py-3 last:border-b-0">
                        <div class="min-w-0">
                            <p class="break-words font-medium">{{ $person->name }}</p>
                            <p class="text-sm text-steel">{{ ucfirst($person->getRoleNames()->first() ?? 'View only') }}</p>
                        </div>
                        <form action="{{ route('users.branch.update', $person) }}" method="POST" class="flex items-center gap-2">
                            @csrf
                            @method('PUT')
                            <label for="branch-{{ $person->id }}" class="sr-only">Branch for {{ $person->name }}</label>
                            <select id="branch-{{ $person->id }}" name="branch_id" class="rounded-lg border-steel py-1.5 text-sm focus:border-board focus:ring-board">
                                <option value="">No branch</option>
                                @foreach ($branches as $branch)
                                    <option value="{{ $branch->id }}" @selected($person->branch_id === $branch->id)>{{ $branch->name }}</option>
                                @endforeach
                            </select>
                            <button type="submit" class="rounded-lg px-2 py-1.5 text-sm font-medium text-board underline-offset-4 hover:underline focus-visible:outline focus-visible:outline-2 focus-visible:outline-board">Save<span class="sr-only"> branch for {{ $person->name }}</span></button>
                        </form>
                    </li>
                @endforeach
            </ul>
        </x-panel>

        <x-panel aria-labelledby="shopify-heading" class="xl:col-span-2">
            <h2 id="shopify-heading" class="font-semibold">Shopify</h2>
            @if ($locations === null)
                <p class="mt-1 text-sm text-steel">Not set up. Add SHOPIFY_STORE, SHOPIFY_CLIENT_ID and SHOPIFY_CLIENT_SECRET to the server's .env, then run <code>php artisan shopify:webhooks</code>.</p>
            @elseif ($locations === false)
                <p class="mt-1 text-sm font-medium text-reorder">Could not reach Shopify. Check the store name and app credentials, then reload this page.</p>
            @else
                <p class="mt-1 text-sm text-steel">Link a branch to a Shopify location to keep their stock the same. Products are matched by SKU. When you link a branch, its numbers here replace the location's numbers in Shopify.</p>
                @error('shopify_location_id')
                    <p class="mt-2 text-sm font-medium text-reorder">{{ $message }}</p>
                @enderror
                <ul class="mt-2">
                    @foreach ($branches as $branch)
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
    </div>
</x-shop-layout>

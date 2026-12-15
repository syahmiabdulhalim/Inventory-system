<x-shop-layout title="Marketplaces">
    @php($isAdmin = auth()->user()->can('channels.manage'))

    @error('channel')
        <p role="alert" class="mb-3 rounded-lg border border-reorder bg-white p-3 text-sm font-medium text-reorder">{{ $message }}</p>
    @enderror

    <div class="grid items-start gap-3 lg:grid-cols-2 2xl:grid-cols-3">
        @foreach ($channels as $channel => ['label' => $label, 'enabled' => $enabled, 'connection' => $connection])
            <x-panel aria-labelledby="{{ $channel }}-heading">
                <div class="flex items-start justify-between gap-3">
                    <h2 id="{{ $channel }}-heading" class="font-semibold">{{ $label }}</h2>
                    <span class="rounded-full px-2 py-0.5 text-xs font-medium {{ $connection ? ($connection->last_error ? 'bg-reorder/10 text-reorder' : 'bg-board/10 text-board') : 'bg-mist text-steel' }}">
                        {{ $connection ? ($connection->last_error ? 'Needs attention' : 'Connected') : 'Not connected' }}
                    </span>
                </div>

                @if (! $enabled)
                    <ol class="mt-3 space-y-2 text-sm">
                        @foreach ([
                            "Create an app on the {$label} developer site. Your web developer can help; it is free.",
                            'Save the app\'s keys in Settings, Marketplaces.',
                            "Come back here and press Connect {$label}.",
                        ] as $i => $step)
                            <li class="flex gap-3">
                                <span class="inline-flex h-6 w-6 shrink-0 items-center justify-center rounded-full bg-mist text-xs font-semibold tabular-nums" aria-hidden="true">{{ $i + 1 }}</span>
                                <span class="pt-0.5">{{ $step }}</span>
                            </li>
                        @endforeach
                    </ol>
                    @if ($isAdmin)
                        <x-shop-button :href="route('settings.show', 'marketplaces')" class="mt-4">Open Settings, Marketplaces</x-shop-button>
                    @endif
                    <details class="mt-4 text-sm">
                        <summary class="cursor-pointer font-medium text-steel hover:text-ink">Details for your developer</summary>
                        <p class="mt-2 text-steel">Callback URL: <code class="break-all text-ink">{{ route('channels.callback', $channel) }}</code></p>
                        <p class="mt-1 text-steel">Keys can also go in the server's .env:
                            <code class="break-words text-ink">{{ ['shopee' => 'SHOPEE_PARTNER_ID, SHOPEE_PARTNER_KEY', 'lazada' => 'LAZADA_APP_KEY, LAZADA_APP_SECRET', 'tiktok' => 'TIKTOK_SHOP_APP_KEY, TIKTOK_SHOP_APP_SECRET, TIKTOK_SHOP_SERVICE_ID'][$channel] }}</code></p>
                    </details>
                @elseif (! $connection)
                    <p class="mt-2 text-sm text-steel">You log in to {{ $label }} and allow SmartBox. Listings are then matched to products by SKU.</p>
                    @if ($isAdmin)
                        <form action="{{ route('channels.connect', $channel) }}" method="POST" class="mt-4">
                            @csrf
                            <x-shop-button>Connect {{ $label }}</x-shop-button>
                        </form>
                    @endif
                @else
                    <dl class="mt-3 grid grid-cols-2 gap-x-4 gap-y-2 text-sm">
                        <dt class="text-steel">Shop</dt><dd class="break-words">{{ $connection->shop_name ?? $connection->shop_id }}</dd>
                        <dt class="text-steel">Listings matched</dt><dd class="tabular-nums">{{ number_format($connection->listings_count) }}</dd>
                        <dt class="text-steel">Orders checked</dt><dd>{{ $connection->orders_synced_at?->diffForHumans() ?? 'Not yet' }}</dd>
                        <dt class="text-steel">Access renews</dt><dd>{{ $connection->access_expires_at?->diffForHumans() ?? 'Unknown' }}</dd>
                    </dl>
                    @if ($connection->last_error)
                        <p class="mt-3 text-sm font-medium text-reorder">Last sync failed: {{ $connection->last_error }}</p>
                    @endif
                    @if ($connection->refresh_expires_at?->isBefore(now()->addDays(7)))
                        <p class="mt-3 text-sm font-medium text-reorder">Access ends {{ $connection->refresh_expires_at->diffForHumans() }}. Disconnect and connect again to keep syncing.</p>
                    @endif

                    @if ($isAdmin)
                        <form action="{{ route('channels.update', $connection) }}" method="POST" class="mt-4 flex flex-wrap items-end gap-2">
                            @csrf
                            @method('PUT')
                            <div class="min-w-0 flex-1">
                                <label for="{{ $channel }}-branch" class="text-sm font-medium">Sells the stock of</label>
                                <select id="{{ $channel }}-branch" name="branch_id" class="mt-1 block w-full rounded-lg border-steel bg-white text-sm focus:border-board focus:ring-board">
                                    @foreach ($branches as $branch)
                                        <option value="{{ $branch->id }}" @selected($connection->branch_id === $branch->id)>{{ $branch->name }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <x-shop-button>Save</x-shop-button>
                        </form>
                        <form action="{{ route('channels.destroy', $connection) }}" method="POST" class="mt-3" data-confirm="Disconnect {{ $label }}?" data-confirm-detail="Stock and orders stop syncing until you connect again." data-confirm-button="Disconnect">
                            @csrf
                            @method('DELETE')
                            <button type="submit" class="text-sm font-medium text-reorder underline-offset-4 hover:underline">Disconnect {{ $label }}</button>
                        </form>
                    @else
                        <p class="mt-3 text-sm text-steel">Sells the stock of {{ $connection->branch?->name ?? 'no branch' }}.</p>
                    @endif
                @endif
            </x-panel>
        @endforeach
    </div>

    @if ($problems->isNotEmpty() || $failedListings->isNotEmpty())
        <x-panel aria-labelledby="problems-heading" class="mt-3">
            <h2 id="problems-heading" class="font-semibold text-reorder">Needs a look</h2>
            <p class="mt-1 text-sm text-steel">Order lines are tried again every 15 minutes, so fixing the cause is enough.</p>
            <ul class="mt-2 text-sm">
                @foreach ($failedListings as $listing)
                    <li class="border-b border-rule py-2 last:border-b-0">
                        <p class="font-medium">{{ $listing->product->name }} on {{ $listing->connection->label() }}: stock not sent</p>
                        <p class="text-steel">{{ $listing->error }}</p>
                    </li>
                @endforeach
                @foreach ($problems as $line)
                    <li class="border-b border-rule py-2 last:border-b-0">
                        <p class="font-medium">Order {{ $line->order_id }}, {{ $line->sku }} × {{ $line->quantity }}</p>
                        <p class="text-steel">{{ $line->problem ?? 'Waiting for the next sync.' }}</p>
                    </li>
                @endforeach
            </ul>
        </x-panel>
    @endif
</x-shop-layout>

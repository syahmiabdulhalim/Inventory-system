<x-shop-layout title="Walmart">
    @php($isAdmin = auth()->user()->can('channels.manage'))
    @php($num = fn ($n) => number_format($n))

    @if (! $enabled)
        <x-panel>
            <h2 class="font-semibold">Walmart is not connected</h2>
            <p class="mt-1 text-sm text-steel">
                In Walmart Seller Center, open Settings, then API Key Management, and copy the Client ID and Client Secret.
                Put them in the server's .env file as WALMART_CLIENT_ID and WALMART_CLIENT_SECRET.
            </p>
        </x-panel>
    @endif

    <div class="mt-3 grid items-start gap-3 xl:grid-cols-[22rem_minmax(0,1fr)]">
        <div class="space-y-3">
            <x-panel aria-labelledby="link-heading">
                <h2 id="link-heading" class="font-semibold">Walmart branch</h2>
                <p class="mt-1 text-sm text-steel">
                    {{ $branch ? "Walmart shows {$branch->name}'s stock. Sales there update it, and Walmart orders are taken off it." : 'No branch sells on Walmart yet.' }}
                </p>
                @if ($isAdmin)
                    <form action="{{ route('walmart.link') }}" method="POST" class="mt-4 space-y-4">
                        @csrf
                        @method('PUT')
                        <div>
                            <label for="branch_id" class="text-sm font-medium">Branch</label>
                            <select id="branch_id" name="branch_id" class="mt-1 block w-full rounded-lg border-steel bg-white text-sm focus:border-board focus:ring-board">
                                <option value="">None</option>
                                @foreach ($branches as $option)
                                    <option value="{{ $option->id }}" @selected($branch?->is($option))>{{ $option->name }}</option>
                                @endforeach
                            </select>
                        </div>
                        <x-product-field name="ship_node" label="Ship node ID (optional)" :value="$branch?->walmart_ship_node"
                            hint="Leave empty to use your default ship node." maxlength="64" pattern="[A-Za-z0-9_\-]+" />
                        <x-shop-button>Save</x-shop-button>
                    </form>
                @endif
            </x-panel>

            @if ($branch)
                <x-panel aria-labelledby="sales-heading">
                    <h2 id="sales-heading" class="font-semibold">Last {{ $days }} days</h2>
                    <p class="mt-2 text-3xl font-semibold tabular-nums">{{ $num($walmartSold) }}</p>
                    <p class="text-sm text-steel">units sold on Walmart. See every sale on the <a href="{{ route('reports.index') }}" class="font-medium text-board underline underline-offset-4">Reports</a> page.</p>
                </x-panel>
            @endif

            @if ($problems->isNotEmpty())
                <x-panel aria-labelledby="problems-heading">
                    <h2 id="problems-heading" class="font-semibold text-reorder">{{ $problems->count() }} Walmart {{ Str::plural('order line', $problems->count()) }} not counted yet</h2>
                    <p class="mt-1 text-sm text-steel">They are tried again every 15 minutes, so fixing the cause is enough.</p>
                    <ul class="mt-2 text-sm">
                        @foreach ($problems as $line)
                            <li class="border-b border-rule py-2 last:border-b-0">
                                <p class="font-medium">Order {{ $line->purchase_order_id }}, {{ $line->sku }} × {{ $line->quantity }}</p>
                                <p class="text-steel">{{ $line->problem ?? 'Waiting for the next sync.' }}</p>
                            </li>
                        @endforeach
                    </ul>
                </x-panel>
            @endif
        </div>

        @if ($branch)
            <x-panel aria-labelledby="stock-heading">
                <h2 id="stock-heading" class="font-semibold">Stock on Walmart</h2>
                <p class="mt-1 text-sm text-steel">Days left is stock divided by the average sold per day over the last {{ $days }} days.</p>
                <div class="mt-2 overflow-x-auto">
                    <table class="w-full text-sm tabular-nums">
                        <thead>
                            <tr class="text-left text-steel">
                                <th class="py-2 pr-4 font-medium">Product</th>
                                <th class="py-2 pl-4 text-right font-medium">Here</th>
                                <th class="py-2 pl-4 text-right font-medium">On Walmart</th>
                                <th class="py-2 pl-4 text-right font-medium">Days left</th>
                                <th class="py-2 pl-4"><span class="sr-only">Actions</span></th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($rows as ['stock' => $stock, 'differs' => $differs, 'daysLeft' => $daysLeft])
                                <tr class="border-t border-rule align-top">
                                    <th scope="row" class="py-2 pr-4 text-left font-medium">
                                        <a href="{{ route('products.show', $stock->product) }}" class="hover:underline">{{ $stock->product->name }}</a>
                                        <span class="block font-normal text-steel">{{ $stock->product->sku }}</span>
                                        @if ($stock->walmart_error)
                                            <span class="block font-normal text-reorder">Walmart error: {{ $stock->walmart_error }}</span>
                                        @endif
                                    </th>
                                    <td class="py-2 pl-4 text-right {{ $stock->quantity <= $stock->low_stock_threshold ? 'font-semibold text-reorder' : '' }}">
                                        {{ $num($stock->quantity) }}
                                        @if ($stock->quantity <= $stock->low_stock_threshold)<span class="block text-xs font-medium">Reorder</span>@endif
                                    </td>
                                    <td class="py-2 pl-4 text-right">
                                        @if (! $stock->walmart_checked_at)
                                            <span class="text-steel">Not checked</span>
                                        @elseif ($stock->walmart_quantity === null)
                                            <span class="text-steel">Not on Walmart</span>
                                        @else
                                            <span class="{{ $differs ? 'font-semibold text-reorder' : '' }}">{{ $num($stock->walmart_quantity) }}</span>
                                            @if ($differs)<span class="block text-xs font-medium text-reorder">Different</span>@endif
                                        @endif
                                    </td>
                                    <td class="py-2 pl-4 text-right {{ $daysLeft !== null && $daysLeft <= 7 ? 'font-semibold text-reorder' : '' }}">
                                        {{ $daysLeft === null ? 'No sales' : $num($daysLeft) }}
                                    </td>
                                    <td class="py-2 pl-4 text-right">
                                        @if ($enabled && ($differs || $stock->walmart_error))
                                            <form action="{{ route('walmart.push', $stock) }}" method="POST">
                                                @csrf
                                                <button type="submit" class="whitespace-nowrap font-medium text-board underline-offset-4 hover:underline focus-visible:outline focus-visible:outline-2 focus-visible:outline-board">
                                                    Send {{ $num($stock->quantity) }} to Walmart<span class="sr-only"> for {{ $stock->product->name }}</span>
                                                </button>
                                            </form>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </x-panel>
        @endif
    </div>
</x-shop-layout>

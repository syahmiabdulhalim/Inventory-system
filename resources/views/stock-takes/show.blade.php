@php
    $counting = $take->status === 'counting';
    $tabs = ['todo' => 'To count', 'counted' => 'Counted'] + ($canApply ? ['differences' => 'Differences'] : []) + ['all' => 'All'];
    // The system's number stays hidden while counting, except on the differences tab.
    $withSystem = $canApply && ($show === 'differences' || ! $counting);
    // One line found by a scan: put the cursor straight in its box.
    $focusLine = $counting && $search !== '' && $lines->total() === 1 ? $lines->first()->id : null;
@endphp
<x-shop-layout :title="$take->number().', '.$take->branch->name">
    <x-panel aria-label="Progress">
        <div class="flex flex-wrap items-start justify-between gap-4">
            <div>
                <span class="inline-block rounded-full px-2 py-0.5 text-xs font-medium {{ ['counting' => 'bg-warn/10 text-warn', 'applied' => 'bg-board/10 text-board', 'cancelled' => 'bg-mist text-steel'][$take->status] }}">{{ App\Models\Stock\StockTake::STATUSES[$take->status] }}</span>
                <p class="mt-2 text-2xl font-semibold tabular-nums">{{ number_format($totals->counted) }} <span class="text-base font-normal text-steel">of {{ number_format($totals->lines) }} counted</span></p>
                <div class="mt-2 h-2 w-64 max-w-full overflow-hidden rounded-full bg-mist" role="progressbar" aria-label="Counted" aria-valuemin="0" aria-valuemax="{{ $totals->lines }}" aria-valuenow="{{ $totals->counted }}">
                    <div class="h-full rounded-full bg-board" style="width: {{ $totals->lines ? round($totals->counted / $totals->lines * 100) : 0 }}%"></div>
                </div>
                <p class="mt-2 text-sm text-steel">
                    Started by {{ $take->user->name ?? 'a deleted user' }} on {{ $take->created_at->tz(config('app.shop_timezone'))->format('j M Y') }}{{ $take->note ? ', '.$take->note : '' }}.
                    @if ($take->applied_at) Applied by {{ $take->appliedBy->name ?? 'a deleted user' }} on {{ $take->applied_at->tz(config('app.shop_timezone'))->format('j M Y, g:i a') }}. @endif
                </p>
            </div>
            @if ($canApply)
                <dl class="grid grid-cols-2 gap-x-6 gap-y-1 text-sm">
                    <dt class="text-steel">Differences</dt><dd class="text-right font-semibold">{{ number_format($totals->differences) }}</dd>
                    <dt class="text-steel">Value at cost</dt><dd class="text-right font-semibold {{ $differenceValue < 0 ? 'text-reorder' : '' }}">{{ ($differenceValue > 0 ? '+' : '').App\Support\Settings::money($differenceValue) }}</dd>
                </dl>
            @endif
        </div>

        @if ($counting && $canApply)
            @error('apply')<p class="mt-3 text-sm font-medium text-reorder">{{ $message }}</p>@enderror
            <div class="mt-4 flex flex-wrap items-center gap-3 border-t border-rule pt-4">
                <form action="{{ route('stock-takes.apply', $take) }}" method="POST"
                    data-confirm="Apply {{ $take->number() }}?" data-confirm-tone="go" data-confirm-button="Apply counts"
                    data-confirm-detail="{{ $totals->differences }} {{ Str::plural('product', $totals->differences) }} change. The {{ $totals->lines - $totals->counted }} not counted stay as they are.">
                    @csrf
                    <x-shop-button>Apply differences</x-shop-button>
                </form>
                <form action="{{ route('stock-takes.cancel', $take) }}" method="POST" class="ml-auto" data-confirm="Cancel {{ $take->number() }}?" data-confirm-detail="The counts are kept for the record; no stock changes." data-confirm-button="Cancel count">
                    @csrf
                    <button type="submit" class="text-sm font-medium text-reorder underline-offset-4 hover:underline">Cancel count</button>
                </form>
            </div>
            <p class="mt-2 text-sm text-steel">Products not counted are left as they are. Sales made while counting are kept.</p>
        @endif
    </x-panel>

    <x-panel aria-labelledby="lines-heading">
        <x-list-header id="lines-heading" :title="number_format($lines->total()).' '.Str::plural('product', $lines->total())">
            <x-list-search :action="route('stock-takes.show', $take)" :value="$search" :keep="['show' => $show]" placeholder="Scan a barcode, or type a name or SKU" class="sm:!w-80"
                :autofocus="$counting && ! $focusLine && (session('scan') || $search === '')" />
            <x-filter-pills label="Lines" :options="collect($tabs)->mapWithKeys(fn ($label, $key) => [route('stock-takes.show', [$take, 'show' => $key]) => [$label, $show === $key]])->all()" />
        </x-list-header>
        @error('counts')<p class="mt-2 text-sm font-medium text-reorder">{{ $message }}</p>@enderror

        @if ($lines->isEmpty())
            <p class="mt-6">
                @if ($search !== '')
                    No product matches "{{ $search }}" here. <a href="{{ route('stock-takes.show', [$take, 'show' => 'all', 'search' => $search]) }}" class="font-medium text-board underline underline-offset-4">Look in All</a>
                @elseif ($show === 'todo')
                    Everything is counted.
                @else
                    Nothing here.
                @endif
            </p>
        @else
            <form action="{{ route('stock-takes.count', $take) }}" method="POST">
                @csrf
                <input type="hidden" name="show" value="{{ $show }}">
                <x-table class="mt-3" caption="Products to count"
                    :columns="array_merge(['Product'], $withSystem ? ['In system' => 'right', 'Difference' => 'right'] : [], ['Counted' => 'right'], ['Counted by' => 'left wide'])">
                    @foreach ($lines as $line)
                        @php($error = $errors->first('counts.'.$line->id))
                        <tr class="border-t border-rule align-top">
                            <td class="py-2 pr-4">
                                <span class="font-medium">{{ $line->product->name }}</span>
                                <span class="block text-sm text-steel">SKU {{ $line->product->sku }}{{ $line->product->barcode ? ' · '.$line->product->barcode : '' }}</span>
                            </td>
                            @if ($withSystem)
                                <td class="py-2 pl-4 pt-3 text-right">{{ $line->expected === null ? '—' : number_format($line->expected) }}</td>
                                <td class="py-2 pl-4 pt-3 text-right font-semibold {{ ($line->difference() ?? 0) < 0 ? 'text-reorder' : '' }}">
                                    {{ $line->difference() === null ? '—' : ($line->difference() > 0 ? '+' : '').number_format($line->difference()) }}
                                </td>
                            @endif
                            <td class="py-2 pl-4 text-right">
                                @if ($counting)
                                    <label for="count-{{ $line->id }}" class="sr-only">Counted: {{ $line->product->name }}</label>
                                    <input type="number" id="count-{{ $line->id }}" name="counts[{{ $line->id }}]" value="{{ old('counts.'.$line->id) }}" min="0" max="1000000" inputmode="numeric"
                                        placeholder="{{ $line->counted ?? '' }}" @if ($focusLine === $line->id) autofocus @endif
                                        class="w-24 rounded-lg bg-white text-right text-sm placeholder:text-ink/60 focus:border-board focus:ring-board {{ $error ? 'border-reorder' : 'border-steel' }}"
                                        @if ($error) aria-invalid="true" aria-describedby="count-{{ $line->id }}-error" @endif>
                                    @if ($error)<p id="count-{{ $line->id }}-error" class="mt-1 max-w-[14rem] text-left text-sm font-medium text-reorder">{{ $error }}</p>@endif
                                @else
                                    {{ $line->counted === null ? 'Not counted' : number_format($line->counted) }}
                                @endif
                            </td>
                            <td class="py-2 pl-6 pt-3 text-sm text-steel max-sm:hidden">{{ $line->counter?->name ?? '—' }}{{ $line->counted_at ? ', '.$line->counted_at->tz(config('app.shop_timezone'))->format('j M, g:i a') : '' }}</td>
                        </tr>
                    @endforeach
                </x-table>
                @if ($counting)
                    <div class="mt-4 flex flex-wrap items-center gap-3">
                        <x-shop-button>Save counts</x-shop-button>
                        <p class="text-sm text-steel">Count what is on the shelf now. A grey number is an earlier count; typing a new one replaces it. Empty boxes are left alone.</p>
                    </div>
                @endif
            </form>
            {{ $lines->links() }}
        @endif
    </x-panel>
</x-shop-layout>

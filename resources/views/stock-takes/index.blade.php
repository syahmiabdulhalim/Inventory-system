@php($canStart = auth()->user()->hasAnyRole(['admin', 'manager']))
<x-shop-layout title="Stock take">
    @if ($canStart)
        <x-panel aria-labelledby="start-heading">
            <h2 id="start-heading" class="font-semibold">Count {{ $branch->name }}</h2>
            <p class="mt-1 text-sm text-steel">Every product gets a line. People count what is on the shelf without seeing the system's number; you check the differences before anything changes.</p>
            <form action="{{ route('stock-takes.store') }}" method="POST" class="mt-3 flex flex-wrap items-end gap-3">
                @csrf
                <div class="min-w-[14rem] flex-1">
                    <x-product-field name="note" label="Note (optional)" maxlength="255" hint="Like &quot;End of month&quot; or &quot;Front shelves&quot;." />
                </div>
                <x-shop-button>Start counting</x-shop-button>
            </form>
        </x-panel>
    @endif

    <x-panel aria-labelledby="takes-heading">
        <h2 id="takes-heading" class="font-semibold">{{ number_format($takes->total()) }} {{ Str::plural('count', $takes->total()) }}</h2>
        @if ($takes->isEmpty())
            <p class="mt-3 text-steel">No counts yet.{{ $canStart ? '' : ' A manager starts one; then you can count here.' }}</p>
        @else
            <x-table class="mt-3" caption="Stock takes" :columns="['Count', 'Status', 'Counted' => 'right', 'Differences' => 'right wide', 'Branch' => 'left wide', 'Started' => 'left wide']">
                @foreach ($takes as $take)
                    <tr class="relative border-t border-rule align-middle hover:bg-mist focus-within:bg-mist">
                        <td class="py-3 pr-4">
                            <a href="{{ route('stock-takes.show', $take) }}" class="font-medium outline-none after:absolute after:inset-0 focus-visible:underline">{{ $take->number() }}</a>
                            @if ($take->note)<span class="block text-sm text-steel">{{ $take->note }}</span>@endif
                        </td>
                        <td class="py-3 pr-4">
                            <span class="inline-block whitespace-nowrap rounded-full px-2 py-0.5 text-xs font-medium {{ ['counting' => 'bg-warn/10 text-warn', 'applied' => 'bg-board/10 text-board', 'cancelled' => 'bg-mist text-steel'][$take->status] }}">{{ App\Models\Stock\StockTake::STATUSES[$take->status] }}</span>
                        </td>
                        <td class="whitespace-nowrap py-3 pl-4 text-right">{{ number_format($take->counted_count) }} <span class="text-steel">of {{ number_format($take->lines_count) }}</span></td>
                        <td class="py-3 pl-4 text-right max-sm:hidden">{{ $canStart ? number_format($take->differences_count) : '—' }}</td>
                        <td class="py-3 pl-6 pr-4 max-sm:hidden">{{ $take->branch->name }}</td>
                        <td class="whitespace-nowrap py-3 pl-6 text-steel max-sm:hidden">{{ $take->created_at->tz(config('app.shop_timezone'))->format('j M Y') }}<span class="block">{{ $take->user->name ?? '' }}</span></td>
                    </tr>
                @endforeach
            </x-table>
            <div class="mt-3">{{ $takes->links() }}</div>
        @endif
    </x-panel>
</x-shop-layout>

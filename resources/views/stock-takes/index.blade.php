@php($canStart = auth()->user()->can('stock_takes.manage'))
<x-shop-layout title="Stock take">
    @if ($canStart)
        <x-slot:actions>
            @if ($due)
                {{-- Only the products due today; see Settings, Stock. --}}
                <form action="{{ route('stock-takes.cycle') }}" method="POST">
                    @csrf
                    <button type="submit" class="rounded-lg border border-steel bg-white px-4 py-2.5 text-sm font-semibold hover:bg-mist focus-visible:outline focus-visible:outline-2 focus-visible:outline-board">Count {{ $due }} due today</button>
                </form>
            @endif
            <x-shop-button type="button" data-dialog="start-count"><x-icon name="plus" class="!h-4 !w-4" />Count everything</x-shop-button>
        </x-slot:actions>
        <x-popout id="start-count" title="Count {{ $branch->name }}" :open="$errors->has('note')">
            <p class="text-sm text-steel">Every product gets a line. People count what is on the shelf without seeing the system's number; you check the differences before anything changes.</p>
            <form action="{{ route('stock-takes.store') }}" method="POST" class="mt-4 space-y-4">
                @csrf
                <x-product-field name="note" label="Note (optional)" maxlength="255" hint="Like &quot;End of month&quot; or &quot;Front shelves&quot;." autocomplete="off" autofocus />
                <div class="flex items-center gap-3">
                    <x-shop-button>Start counting</x-shop-button>
                    <button type="button" data-dialog-close class="rounded-lg px-2 py-1.5 text-sm font-medium underline-offset-4 hover:underline focus-visible:outline focus-visible:outline-2 focus-visible:outline-board">Cancel</button>
                </div>
            </form>
        </x-popout>
    @endif

    @error('cycle')
        <p role="alert" class="rounded-2xl border border-reorder bg-white px-5 py-3 text-sm font-medium text-reorder shadow-card">{{ $message }}</p>
    @enderror

    <x-panel aria-labelledby="takes-heading">
        <x-list-header id="takes-heading" :title="number_format($takes->total()).' '.Str::plural('count', $takes->total())" />
        @if ($takes->isEmpty())
            <p class="mt-6">No counts yet.{{ $canStart ? '' : ' A manager starts one; then you can count here.' }}</p>
        @else
            <x-table class="mt-3" caption="Stock takes" :columns="['Count', 'Status', 'Counted' => 'right', 'Differences' => 'right wide', 'Branch' => 'left wide', 'Started' => 'left wide', 'Actions' => 'right wide']">
                @foreach ($takes as $take)
                    <tr class="relative border-t border-rule align-middle hover:bg-mist focus-within:bg-mist">
                        <td class="py-3 pr-4">
                            <a href="{{ route('stock-takes.show', $take) }}" class="font-medium outline-none after:absolute after:inset-0 focus-visible:underline">{{ $take->number() }}</a>
                            @if ($take->cycle)<span class="ml-1 rounded-full bg-mist px-2 py-0.5 text-xs font-medium text-steel">Daily</span>@endif
                            @if ($take->note)<span class="block text-sm text-steel">{{ $take->note }}</span>@endif
                        </td>
                        <td class="py-3 pr-4">
                            <span class="inline-block whitespace-nowrap rounded-full px-2 py-0.5 text-xs font-medium {{ ['counting' => 'bg-warn/10 text-warn', 'applied' => 'bg-board/10 text-board', 'cancelled' => 'bg-mist text-steel'][$take->status] }}">{{ App\Models\Stock\StockTake::STATUSES[$take->status] }}</span>
                        </td>
                        <td class="whitespace-nowrap py-3 pl-4 text-right">{{ number_format($take->counted_count) }} <span class="text-steel">of {{ number_format($take->lines_count) }}</span></td>
                        <td class="py-3 pl-4 text-right max-sm:hidden">{{ $canStart ? number_format($take->differences_count) : '—' }}</td>
                        <td class="py-3 pl-6 pr-4 max-sm:hidden">{{ $take->branch->name }}</td>
                        <td class="whitespace-nowrap py-3 pl-6 text-steel max-sm:hidden">{{ $take->created_at->tz(config('app.shop_timezone'))->format('j M Y') }}<span class="block">{{ $take->user->name ?? '' }}</span></td>
                        <td class="relative z-10 whitespace-nowrap py-3 pl-4 text-right max-sm:hidden"><div class="flex justify-end gap-0.5">
                            <x-row-action icon="eye" :label="'Open '.$take->number()" :href="route('stock-takes.show', $take)" />
                            @if ($canStart && $take->status === 'counting')
                                <x-row-action icon="close" :label="'Cancel '.$take->number()" danger :action="route('stock-takes.cancel', $take)" :confirm="'Cancel '.$take->number().'?'" confirm-detail="The counts are kept for the record; no stock changes." confirm-button="Cancel count" />
                            @endif
                        </div></td>
                    </tr>
                @endforeach
            </x-table>
            {{ $takes->links() }}
        @endif
    </x-panel>
</x-shop-layout>

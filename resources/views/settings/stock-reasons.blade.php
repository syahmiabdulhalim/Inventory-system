@php
    $reasons = App\Models\Stock\StockReason::orderByDesc('active')->orderBy('name')->get();
    $select = 'rounded-lg border-steel py-1.5 text-sm focus:border-board focus:ring-board';
@endphp
<x-panel aria-labelledby="reasons-heading">
    <h2 id="reasons-heading" class="font-semibold">Your own stock reasons</h2>
    <p class="mt-1 text-sm text-steel">They show next to Received, Sold, Damaged or lost and Stock count on every product page. Switch one off to hide it; past changes keep its name.</p>

    @if ($reasons->isNotEmpty())
        <x-table :columns="['Name', 'Direction', 'Note', 'On', '']" caption="Your own stock reasons" class="mt-3">
            @foreach ($reasons as $reason)
                @php($bag = $errors->getBag('reason'.$reason->id))
                @php($form = 'reason-'.$reason->id)
                <tr class="border-t border-rule align-top {{ $reason->active ? '' : 'text-steel' }}">
                    <td class="py-2 pr-4">
                        <label for="{{ $form }}-name" class="sr-only">Name</label>
                        <input id="{{ $form }}-name" name="reason_name" form="{{ $form }}" value="{{ $bag->any() ? old('reason_name') : $reason->name }}" required maxlength="50"
                            class="{{ $select }} w-full min-w-[10rem] {{ $bag->any() ? 'border-reorder' : '' }}" @if ($bag->any()) aria-invalid="true" aria-describedby="{{ $form }}-error" @endif>
                        @if ($bag->any())<p id="{{ $form }}-error" class="mt-1 font-medium text-reorder">{{ $bag->first() }}</p>@endif
                    </td>
                    <td class="whitespace-nowrap py-2 pr-4 pt-3.5">{{ App\Models\Stock\StockReason::DIRECTIONS[$reason->direction] }}</td>
                    <td class="py-2 pr-4 pt-3">
                        <input type="hidden" name="note_required" value="0" form="{{ $form }}">
                        <label class="flex items-center gap-2"><input type="checkbox" name="note_required" value="1" form="{{ $form }}" @checked($reason->note_required) class="rounded border-steel text-board focus:ring-board">Required<span class="sr-only"> for {{ $reason->name }}</span></label>
                    </td>
                    <td class="py-2 pr-4 pt-3">
                        <input type="hidden" name="active" value="0" form="{{ $form }}">
                        <label class="flex items-center gap-2"><input type="checkbox" name="active" value="1" form="{{ $form }}" @checked($reason->active) class="rounded border-steel text-board focus:ring-board"><span class="sr-only">Show {{ $reason->name }} on product pages</span></label>
                    </td>
                    <td class="py-2 text-right">
                        <form id="{{ $form }}" action="{{ route('stock-reasons.update', $reason) }}" method="POST">
                            @csrf
                            @method('PUT')
                            <button type="submit" class="rounded-lg px-2 py-1.5 font-medium text-board underline-offset-4 hover:underline focus-visible:outline focus-visible:outline-2 focus-visible:outline-board">Save<span class="sr-only"> {{ $reason->name }}</span></button>
                        </form>
                    </td>
                </tr>
            @endforeach
        </x-table>
    @endif

    <x-shop-button type="button" data-dialog="add-reason" class="mt-4"><x-icon name="plus" class="!h-4 !w-4" />Add reason</x-shop-button>
</x-panel>

<x-popout id="add-reason" title="Add a stock reason" :open="$errors->getBag('newReason')->any()">
        <form action="{{ route('stock-reasons.store') }}" method="POST" class="space-y-4">
            @csrf
            <x-product-field name="reason_name" id="new_reason_name" label="Name" bag="newReason" hint='Like "Sample given" or "Returned by customer".' required maxlength="50" autocomplete="off" autofocus />
            @php($error = $errors->getBag('newReason')->first('direction'))
            <fieldset @if ($error) aria-describedby="direction-error" @endif>
                <legend class="text-sm font-medium">What it does to stock</legend>
                <div class="mt-2 flex flex-wrap gap-2">
                    @foreach (App\Models\Stock\StockReason::DIRECTIONS as $value => $label)
                        <label class="flex items-center gap-2 rounded-lg border border-rule px-3 py-2 text-sm has-[:checked]:border-board has-[:checked]:bg-mist">
                            <input type="radio" name="direction" value="{{ $value }}" required @checked(old('direction') === $value) class="border-steel text-board focus:ring-board">{{ $label }}
                        </label>
                    @endforeach
                </div>
                <p class="mt-1 text-sm text-steel">This can't be changed later, because past changes were counted this way.</p>
                @if ($error)<p id="direction-error" class="mt-1 text-sm font-medium text-reorder">{{ $error }}</p>@endif
            </fieldset>
            <label class="flex items-center gap-2 text-sm"><input type="hidden" name="note_required" value="0"><input type="checkbox" name="note_required" value="1" @checked(old('note_required')) class="rounded border-steel text-board focus:ring-board">Require a note</label>
            <div class="flex items-center gap-3">
                <x-shop-button><x-icon name="plus" class="!h-4 !w-4" />Add reason</x-shop-button>
                <button type="button" data-dialog-close class="rounded-lg px-2 py-1.5 text-sm font-medium underline-offset-4 hover:underline focus-visible:outline focus-visible:outline-2 focus-visible:outline-board">Cancel</button>
            </div>
        </form>
</x-popout>

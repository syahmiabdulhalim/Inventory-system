@php
    $user = auth()->user();
    $reasons = Illuminate\Support\Arr::only(App\Models\Stock\StockMovement::REASONS, App\Http\Controllers\Stock\OfflineStockController::REASONS);
    $field = 'mt-1 block w-full rounded-lg border-steel bg-white text-sm focus:border-board focus:ring-board';
    $link = 'rounded-lg px-2 py-1.5 text-sm font-medium text-board underline-offset-4 hover:underline focus-visible:outline focus-visible:outline-2 focus-visible:outline-board';
@endphp
<x-shop-layout title="Offline changes">
    {{-- Kept on the phone by public/sw.js, so it opens with no internet; everything here runs from the phone's own storage. --}}
    <div class="space-y-4" x-data="offlineStock(@js([
        'catalogKey' => 'sbx-catalog-'.$user->id,
        'queueKey' => 'sbx-queue-'.$user->id,
        'catalogUrl' => route('stock.offline.catalog'),
        'syncUrl' => route('stock.offline.sync'),
        'token' => csrf_token(),
        'reasons' => $reasons,
    ]))">
        <p role="status" class="rounded-2xl px-5 py-3 text-sm font-medium shadow-card" :class="online ? 'bg-white' : 'bg-ink text-white'">
            <span x-show="online">Online. Changes saved here are sent straight away.</span>
            <span x-show="! online" x-cloak>No internet. Changes are saved on this phone and sent when the internet is back. Keep this page; don't clear the browser's data.</span>
        </p>

        <x-panel aria-labelledby="offline-heading">
            <h2 id="offline-heading" class="font-semibold">Record a stock change</h2>
            <p class="mt-1 text-sm text-steel" x-show="catalog" x-cloak>
                At <strong class="text-ink" x-text="catalog?.branch.name"></strong>. Product list from <span x-text="catalog && when(catalog.at)"></span>.
            </p>
            <p class="mt-1 text-sm font-medium text-reorder" x-show="! catalog" x-cloak>Open this page once with internet, so the product list is kept on the phone.</p>

            <form class="mt-3 flex items-end gap-2" role="search" @submit.prevent="pickFirst($el)" x-show="catalog" x-cloak>
                <div class="min-w-0 flex-1">
                    <label for="offline-search" class="text-sm font-medium">Product</label>
                    <input id="offline-search" name="search" x-model="search" type="search" autocomplete="off" placeholder="Name, SKU or scan a barcode" class="{{ $field }}">
                </div>
                <button type="button" data-scan-camera hidden class="rounded-lg border border-steel bg-white p-2 hover:bg-mist focus-visible:outline focus-visible:outline-2 focus-visible:outline-board">
                    <x-icon name="camera" /><span class="sr-only">Scan with camera</span>
                </button>
            </form>
            <ul class="mt-2 divide-y divide-rule rounded-lg border border-rule" x-show="matches.length" x-cloak>
                <template x-for="match in matches" :key="match.id">
                    <li><button type="button" class="flex w-full justify-between gap-3 px-3 py-2 text-left text-sm hover:bg-mist focus-visible:outline focus-visible:outline-2 focus-visible:outline-board" @click="pick(match)">
                        <span class="min-w-0 break-words"><span class="font-medium" x-text="match.name"></span> <span class="text-steel" x-text="match.sku"></span></span>
                        <span class="shrink-0 text-steel" x-text="onHand(match) + ' in stock'"></span>
                    </button></li>
                </template>
            </ul>
            <p class="mt-2 text-sm text-steel" x-show="search.trim() && ! matches.length" x-cloak>No product matches. Products added since the list was kept show up once you are online.</p>

            <form class="mt-4 space-y-4" x-show="product" x-cloak @submit.prevent="save()" novalidate>
                <p class="rounded-lg bg-mist px-3 py-2 text-sm"><strong x-text="product?.name"></strong> · <span x-text="product && onHand(product)"></span> in stock
                    <button type="button" class="{{ $link }}" @click="product = null; $nextTick(() => document.getElementById('offline-search')?.focus())">Change</button></p>
                <fieldset>
                    <legend class="text-sm font-medium">What happened</legend>
                    <div class="mt-1 grid grid-cols-2 gap-2 sm:grid-cols-4">
                        @foreach ($reasons as $value => $label)
                            <label class="flex cursor-pointer items-center gap-2 rounded-lg border border-rule px-3 py-2 text-sm has-[:checked]:border-board has-[:checked]:bg-board/5">
                                <input type="radio" name="reason" value="{{ $value }}" x-model="reason" class="text-board focus:ring-board"> {{ $label }}
                            </label>
                        @endforeach
                    </div>
                </fieldset>
                <div class="grid gap-4 sm:grid-cols-2">
                    <div>
                        <label for="offline-amount" class="text-sm font-medium" x-text="reason === 'count' ? 'How many you counted' : 'How many'"></label>
                        <input id="offline-amount" x-model="amount" type="number" inputmode="numeric" min="0" max="1000000" step="1" required class="{{ $field }}"
                            :aria-invalid="error ? 'true' : null" aria-describedby="offline-error">
                    </div>
                    <div>
                        <label for="offline-note" class="text-sm font-medium">Note <span class="font-normal text-steel">(optional unless asked)</span></label>
                        <input id="offline-note" x-model="note" type="text" maxlength="200" class="{{ $field }}">
                    </div>
                </div>
                <p id="offline-error" class="text-sm font-medium text-reorder" x-show="error" x-text="error" role="alert"></p>
                <x-shop-button><x-icon name="check" class="!h-4 !w-4" />Save</x-shop-button>
            </form>
            <p class="mt-3 text-sm font-medium text-board" x-show="saved" x-text="saved" role="status" x-cloak></p>
        </x-panel>

        <x-panel aria-labelledby="queue-heading">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <h2 id="queue-heading" class="font-semibold" x-text="queue.length ? queue.length + ' not sent yet' : 'Everything is sent'"></h2>
                <button type="button" class="{{ $link }}" x-show="queue.length && online" x-cloak @click="send()" :disabled="sending" x-text="sending ? 'Sending…' : 'Send now'"></button>
            </div>
            <p class="mt-2 text-sm font-medium text-reorder" x-show="signIn" x-cloak role="alert">
                You need to sign in again to send these. They stay on this phone. <a href="{{ route('login') }}" class="underline underline-offset-4">Sign in</a>, then open this page.
            </p>
            <ul class="mt-2 divide-y divide-rule text-sm" x-show="queue.length" x-cloak>
                <template x-for="item in queue" :key="item.id">
                    <li class="py-2">
                        <div class="flex flex-wrap items-baseline justify-between gap-x-3">
                            <p class="min-w-0 break-words"><span class="font-medium" x-text="label(item)"></span> <span x-text="item.name"></span></p>
                            <p class="text-xs text-steel" x-text="when(item.at)"></p>
                        </div>
                        <p class="text-steel" x-show="item.note" x-text="item.note"></p>
                        <template x-if="item.error">
                            <div class="mt-1 space-y-2">
                                <p class="font-medium text-reorder" x-text="item.error"></p>
                                <div class="flex flex-wrap items-end gap-2">
                                    <div class="min-w-0 flex-1">
                                        <label :for="'note-' + item.id" class="text-xs font-medium">Note</label>
                                        <input :id="'note-' + item.id" x-model="item.note" @change="persist()" type="text" maxlength="200" class="{{ $field }} py-1.5">
                                    </div>
                                    <button type="button" class="{{ $link }}" @click="retry(item)">Send again</button>
                                    <button type="button" class="{{ $link }} !text-reorder" @click="remove(item)">Delete</button>
                                </div>
                            </div>
                        </template>
                    </li>
                </template>
            </ul>
            <p class="mt-2 text-xs text-steel">Signing out keeps these on the phone; they are sent the next time you open this page signed in.</p>
        </x-panel>
    </div>
</x-shop-layout>

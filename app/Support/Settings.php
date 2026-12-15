<?php

namespace App\Support;

use App\Models\AuditLog;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;

/**
 * Every setting admins can change, grouped by module. Keys starting with "services." are marketplace
 * keys: a saved value overrides the one in .env, so .env keeps working until someone saves one here.
 */
class Settings
{
    public const MODULES = ['general' => 'General', 'stock' => 'Stock', 'products' => 'Products', 'reorder' => 'Reordering', 'alerts' => 'Alerts', 'roles' => 'User types', 'marketplaces' => 'Marketplaces', 'security' => 'Security', 'backup' => 'Backup', 'activity' => 'Activity log'];

    /** Code => [symbol, decimals]. Prices are stored as typed; nothing is converted. */
    public const CURRENCIES = [
        'MYR' => ['RM', 2], 'SGD' => ['S$', 2], 'IDR' => ['Rp', 0], 'THB' => ['฿', 2], 'PHP' => ['₱', 2], 'VND' => ['₫', 0],
        'BND' => ['B$', 2], 'USD' => ['$', 2], 'EUR' => ['€', 2], 'GBP' => ['£', 2], 'AUD' => ['A$', 2], 'CNY' => ['CN¥', 2], 'JPY' => ['¥', 0],
    ];

    public static function definitions(): array
    {
        $bool = ['type' => 'bool', 'rules' => 'boolean'];
        $key = fn (string $label, string $hint = '') => ['module' => 'marketplaces', 'type' => 'text', 'label' => $label, 'default' => null, 'rules' => 'nullable|string|max:255', 'hint' => $hint];
        $secret = fn (string $label) => ['type' => 'secret', 'hint' => 'Saved encrypted. Leave empty to keep the saved one.'] + $key($label);

        return [
            'general.currency' => ['module' => 'general', 'type' => 'choice', 'label' => 'Currency', 'default' => 'MYR',
                'choices' => collect(self::CURRENCIES)->map(fn ($c, $code) => "{$code} ({$c[0]})")->all(),
                'rules' => 'required|in:'.implode(',', array_keys(self::CURRENCIES)),
                'hint' => 'Shown on prices, reports and labels. Changing it does not convert prices already typed in.'],

            'stock.repeat_seconds' => ['module' => 'stock', 'type' => 'int', 'label' => 'Double-click guard (seconds)', 'default' => 10,
                'rules' => 'required|integer|min:0|max:60', 'hint' => 'The same change to the same product within this time counts as a double click. 0 turns it off.'],
            'stock.note_for_damaged' => $bool + ['module' => 'stock', 'label' => 'Require a note for damaged or lost', 'default' => true, 'hint' => 'So someone can check later what happened.'],
            'stock.note_for_count' => $bool + ['module' => 'stock', 'label' => 'Require a note when a count changes the number', 'default' => true, 'hint' => 'A count that matches the record never needs one.'],
            'stock.photo_for_damaged' => $bool + ['module' => 'stock', 'label' => 'Require a photo for damaged or lost', 'default' => false,
                'hint' => 'Taken with the phone camera when recording it, so someone can check later.'],
            'stock.dead_after_days' => ['module' => 'stock', 'type' => 'int', 'label' => 'Not selling after (days)', 'default' => 90, 'rules' => 'required|integer|in:30,60,90,180,365',
                'hint' => 'Stock with no sale for this long is listed in Reports, Not selling, and counted in Monday\'s morning summary. 30, 60, 90, 180 or 365.'],
            'stock.cycle_daily' => $bool + ['module' => 'stock', 'label' => 'Start a small count every morning', 'default' => false,
                'hint' => 'At 6:30 each branch gets a stock take of only the products due, so nobody has to count the whole shop at once.'],
            'stock.cycle_per_day' => ['module' => 'stock', 'type' => 'int', 'label' => 'Products to count each day', 'default' => 15,
                'rules' => 'required|integer|min:1|max:200', 'hint' => '15 takes one person about ten minutes.'],
            'stock.cycle_every_days' => ['module' => 'stock', 'type' => 'int', 'label' => 'Count every product at least every (days)', 'default' => 90,
                'rules' => 'required|integer|min:7|max:365', 'hint' => 'Best sellers come up three times as often, and a product whose count was off comes up twice as soon.'],

            'products.default_reorder_point' => ['module' => 'products', 'type' => 'int', 'label' => 'Default reorder point', 'default' => null,
                'rules' => 'nullable|integer|min:0|max:1000000', 'hint' => 'Filled in on new products. Leave empty to type it each time.'],
            'products.label_size' => ['module' => 'products', 'type' => 'choice', 'label' => 'Default label size', 'default' => 'sheet',
                'choices' => ['sheet' => 'A4 sheet, 24 labels', 'roll' => 'Label printer roll, 50 × 30 mm'], 'rules' => 'required|in:sheet,roll', 'hint' => ''],

            'reorder.auto_points' => $bool + ['module' => 'reorder', 'label' => 'Work out reorder points from sales', 'default' => false,
                'hint' => 'Every morning: sold per day × (days the supplier takes + safety days). Products under the history length, with no sales, or set to manual keep their number.'],
            'reorder.draft_orders' => $bool + ['module' => 'reorder', 'label' => 'Make draft purchase orders every morning', 'default' => false,
                'hint' => 'One per supplier for what needs reordering and is not on order yet. Nothing is sent: you check and mark them as ordered.'],
            'reorder.history_days' => ['module' => 'reorder', 'type' => 'int', 'label' => 'Sales history to use (days)', 'default' => 28,
                'rules' => 'required|integer|min:7|max:365', 'hint' => 'Longer is steadier; shorter follows changes faster.'],
            'reorder.lead_days' => ['module' => 'reorder', 'type' => 'int', 'label' => 'Days a supplier takes, until known (days)', 'default' => 7,
                'rules' => 'required|integer|min:1|max:180', 'hint' => 'Once a supplier has delivered orders here, their real average is used.'],
            'reorder.safety_days' => ['module' => 'reorder', 'type' => 'int', 'label' => 'Safety stock (days of sales)', 'default' => 3,
                'rules' => 'required|integer|min:0|max:90', 'hint' => 'Extra for busy days and late deliveries.'],
            'reorder.cover_days' => ['module' => 'reorder', 'type' => 'int', 'label' => 'Each order should last (days)', 'default' => 14,
                'rules' => 'required|integer|min:1|max:180', 'hint' => 'Bigger means fewer, larger orders.'],

            'alerts.email_low_stock' => $bool + ['module' => 'alerts', 'label' => 'Email low-stock and out-of-stock alerts', 'default' => true, 'hint' => 'The bell always shows them.'],
            'alerts.morning_summary' => $bool + ['module' => 'alerts', 'label' => 'Email a morning summary', 'default' => true,
                'hint' => 'At 7 am to admins and managers: yesterday\'s sales, what needs reordering, draft orders and late deliveries.'],
            'alerts.chase_late' => $bool + ['module' => 'alerts', 'label' => 'Email the supplier when an order is late', 'default' => false,
                'hint' => 'The morning after the expected day, the supplier is asked when it comes. Replies go to whoever made the order.'],
            'security.require_two_factor' => $bool + ['module' => 'security', 'label' => 'Require two-step sign-in for people who can change settings', 'default' => false,
                'hint' => 'They must add an authenticator app (like Google Authenticator) on their Profile before they can carry on. Turn yours on first.'],
            'alerts.min_margin' => ['module' => 'alerts', 'type' => 'int', 'label' => 'Lowest profit before an alert (%)', 'default' => 20, 'rules' => 'required|integer|min:0|max:90',
                'hint' => 'When a product\'s cost goes up and leaves less profit than this, people who see costs are told the price that fixes it. 0 turns it off.'],
            'alerts.unusual_loss' => $bool + ['module' => 'alerts', 'label' => 'Alert unusual losses every Monday', 'default' => true,
                'hint' => 'Products, and people, with far more damaged, lost or counted short last week than usual. Sent to people who see every branch.'],
            'alerts.notify_branch_staff' => $bool + ['module' => 'alerts', 'label' => 'Alert staff at the branch too', 'default' => true, 'hint' => 'Admins and managers always get them.'],

            'marketplaces.buffer' => ['module' => 'marketplaces', 'type' => 'int', 'label' => 'Keep back from marketplaces (units)', 'default' => 0,
                'rules' => 'required|integer|min:0|max:1000',
                'hint' => 'Shopee, Lazada, TikTok Shop and Walmart are told this many fewer than you have, so two orders at once can\'t sell the last one twice. At or below it they show 0. Shopify is left out: it sends its number back here.'],

            'services.shopee.partner_id' => $key('Shopee partner ID', 'From the Shopee Open Platform app.'),
            'services.shopee.partner_key' => $secret('Shopee partner key'),
            'services.lazada.app_key' => $key('Lazada app key', 'From the Lazada Open Platform app.'),
            'services.lazada.app_secret' => $secret('Lazada app secret'),
            'services.tiktok_shop.app_key' => $key('TikTok Shop app key', 'From TikTok Shop Partner Center.'),
            'services.tiktok_shop.app_secret' => $secret('TikTok Shop app secret'),
            'services.tiktok_shop.service_id' => $key('TikTok Shop service ID'),
            'services.walmart.client_id' => $key('Walmart client ID', 'Seller Center, Settings, API Key Management.'),
            'services.walmart.client_secret' => $secret('Walmart client secret'),

            'backup.keep_days' => ['module' => 'backup', 'type' => 'int', 'label' => 'Keep backups for (days)', 'default' => 30,
                'rules' => 'required|integer|min:1|max:365', 'hint' => 'One backup is made every night at 3 am.'],
        ];
    }

    public static function get(string $key): mixed
    {
        $definition = self::definitions()[$key];
        $stored = self::stored();
        if (! array_key_exists($key, $stored)) {
            return str_starts_with($key, 'services.') ? config($key) : $definition['default'];
        }

        return match ($definition['type']) {
            'bool' => (bool) $stored[$key],
            'int' => $stored[$key] === null ? null : (int) $stored[$key],
            default => $stored[$key],
        };
    }

    /** 0 for currencies without cents, like rupiah. */
    public static function decimals(): int
    {
        return self::CURRENCIES[self::get('general.currency')][1] ?? 2;
    }

    /** The highest price people can type: high enough for rupiah, low enough to catch an extra digit in ringgit. */
    public static function maxPrice(): float
    {
        return self::decimals() === 0 ? 999999999 : 999999.99;
    }

    public static function currencySymbol(): string
    {
        return self::CURRENCIES[self::get('general.currency')][0] ?? 'RM';
    }

    /** An amount with the shop's currency, like "RM12.50" or "Rp15,000". */
    public static function money(float|string|null $amount): string
    {
        return ((float) $amount < 0 ? '-' : '').self::currencySymbol().number_format(abs((float) $amount), self::decimals());
    }

    /** Whether a value was saved on the Settings page (for secrets, which are never shown back). */
    public static function isSaved(string $key): bool
    {
        return filled(self::stored()[$key] ?? null);
    }

    public static function set(array $values): void
    {
        // What changed, for the activity log; secrets show only that they changed.
        $changes = collect($values)->filter(fn ($value, $key) => (string) self::get($key) !== (string) (is_bool($value) ? (int) $value : $value))
            ->mapWithKeys(fn ($value, $key) => [$key => self::definitions()[$key]['type'] === 'secret' ? ['(hidden)', filled($value) ? '(changed)' : '(removed)'] : [self::get($key), $value]])
            ->all();
        foreach ($values as $key => $value) {
            $value = self::definitions()[$key]['type'] === 'secret' && filled($value) ? Crypt::encryptString($value) : $value;
            DB::table('settings')->updateOrInsert(['key' => $key], ['value' => is_bool($value) ? (int) $value : $value, 'updated_at' => now(), 'created_at' => now()]);
        }
        Cache::forget('settings');
        self::applyToConfig();
        if ($changes) {
            AuditLog::record('settings.updated', collect($changes)->keys()->map(fn ($key) => self::MODULES[self::definitions()[$key]['module']])->unique()->implode(', '), $changes);
        }
    }

    /** Puts saved marketplace keys over the .env ones. */
    public static function applyToConfig(): void
    {
        foreach (self::stored() as $key => $value) {
            if (str_starts_with($key, 'services.') && filled($value)) {
                config([$key => $value]);
            }
        }
    }

    private static function stored(): array
    {
        try {
            $rows = Cache::rememberForever('settings', fn () => DB::table('settings')->pluck('value', 'key')->all());
        } catch (\Throwable) {
            return []; // no settings table yet, e.g. before the first migrate
        }

        // Secrets are decrypted here, never written to the cache in plain text.
        foreach ($rows as $key => $value) {
            if ((self::definitions()[$key]['type'] ?? null) === 'secret' && filled($value)) {
                $rows[$key] = rescue(fn () => Crypt::decryptString($value), null, false);
            }
        }

        return $rows;
    }
}

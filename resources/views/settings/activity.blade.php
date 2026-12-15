@php
    use App\Support\Settings;

    $what = [
        'product.created' => 'Added product', 'product.import' => 'Imported products', 'product.updated' => 'Changed product', 'product.deleted' => 'Deleted product',
        'supplier.created' => 'Added supplier', 'supplier.updated' => 'Changed supplier', 'supplier.deleted' => 'Removed supplier',
        'branch.created' => 'Added branch', 'branch.updated' => 'Changed branch', 'branch.deleted' => 'Removed branch',
        'user.created' => 'Added person', 'user.updated' => 'Changed person', 'user.deleted' => 'Removed person', 'user.role' => 'Gave a user type',
        'user.temp_password' => 'Sent a new temporary password', 'user.deactivated' => 'Turned off a person', 'user.reactivated' => 'Turned a person on again', 'login.refused' => 'Sign-in refused',
        'role.created' => 'Added user type', 'role.updated' => 'Changed user type', 'role.deleted' => 'Removed user type',
        'settings.updated' => 'Changed settings',
        'login' => 'Signed in', 'login.failed' => 'Wrong password', 'login.locked' => 'Sign-in locked for a minute', 'login.code_failed' => 'Wrong sign-in code',
        'password.changed' => 'Changed password', 'password.reset' => 'Reset password',
        'two_factor.on' => 'Turned on two-step sign-in', 'two_factor.off' => 'Turned off two-step sign-in', 'two_factor.codes' => 'Made new recovery codes',
    ];
    $definitions = Settings::definitions();
    $label = fn (string $field) => $definitions[$field]['label'] ?? ucfirst(str_replace('_', ' ', preg_replace('/_id$/', '', $field)));
    // Ids are shown as the name they point to.
    $names = [
        'supplier_id' => App\Models\Purchasing\Supplier::withTrashed()->pluck('name', 'id'),
        'branch_id' => App\Models\Branches\Branch::pluck('name', 'id'),
    ];
    $show = function (string $field, $value) use ($names) {
        if ($value === null || $value === '') {
            return 'none';
        }
        if (in_array($field, ['price', 'cost_price'], true)) {
            return Settings::money($value);
        }
        if (isset($names[$field])) {
            return $names[$field][$value] ?? '#'.$value;
        }
        if (is_bool($value) || in_array($field, ['walmart_linked'], true)) {
            return $value ? 'yes' : 'no';
        }

        return is_array($value) ? implode(', ', $value) : (string) $value;
    };
    $tone = fn (string $action) => in_array($action, ['login.failed', 'login.locked', 'login.code_failed', 'login.refused', 'user.deactivated', 'two_factor.off', 'role.deleted', 'user.deleted', 'product.deleted'], true) ? 'text-reorder' : '';
@endphp

<x-panel aria-labelledby="activity-heading">
    <x-list-header id="activity-heading" :title="'Activity log'">
        <x-list-search :action="route('settings.show', 'activity')" :value="$search" placeholder="Person, product or change" />
    </x-list-header>
    <p class="mt-1 text-sm text-steel">Who changed prices, costs, settings, user types and sign-in, and when. Kept for {{ App\Models\AuditLog::KEEP_DAYS / 365 }} years and can't be edited. Stock changes are in each product's history.</p>

    @if ($logs->isEmpty())
        <p class="mt-6 rounded-lg bg-mist px-4 py-6 text-center text-sm">{{ $search !== '' ? 'Nothing matches "'.$search.'".' : 'Nothing logged yet.' }}</p>
    @else
        <x-table class="mt-4" caption="Activity, newest first" :columns="['When', 'Who', 'What', 'Changes' => 'wide']">
            @foreach ($logs as $log)
                <tr class="border-t border-rule align-top">
                    <td class="py-2 pr-4 sm:whitespace-nowrap">
                        <time datetime="{{ $log->created_at->toIso8601String() }}">{{ $log->created_at->tz(config('app.shop_timezone'))->format('j M Y, g:i a') }}</time>
                        @if ($log->ip)<span class="block text-xs text-steel">{{ $log->ip }}</span>@endif
                    </td>
                    <td class="py-2 pl-4">{{ $log->user?->name ?? ($log->user_id ? 'A deleted user' : 'System') }}</td>
                    <td class="py-2 pl-4">
                        <span class="font-medium {{ $tone($log->action) }}">{{ $what[$log->action] ?? $log->action }}</span>
                        @if ($log->subject)<span class="block text-steel [overflow-wrap:anywhere]">{{ $log->subject }}</span>@endif
                    </td>
                    <td class="py-2 pl-4 max-sm:hidden">
                        @foreach ($log->changes ?? [] as $field => [$before, $after])
                            <span class="block break-words"><span class="text-steel">{{ $label($field) }}:</span>
                                @if ($before !== null && $before !== '') {{ $show($field, $before) }} → @endif{{ $show($field, $after) }}</span>
                        @endforeach
                    </td>
                </tr>
            @endforeach
        </x-table>
        <div class="mt-4">{{ $logs->links() }}</div>
    @endif
</x-panel>

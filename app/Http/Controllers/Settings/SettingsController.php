<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Jobs\PushStockToChannel;
use App\Jobs\PushStockToWalmart;
use App\Models\Channels\ChannelListing;
use App\Models\Stock\Stock;
use App\Support\Settings;
use Illuminate\Http\Request;
use Spatie\Permission\Models\Role;

/** One tab per module; admins only. */
class SettingsController extends Controller
{
    public function show(string $module = 'general')
    {
        return view('settings.show', [
            'module' => $module,
            'fields' => collect(Settings::definitions())->where('module', $module),
            'roles' => $module === 'roles' ? Role::with('permissions')->withCount('users')->orderBy('id')->get() : null,
        ]);
    }

    public function update(Request $request, string $module)
    {
        $fields = collect(Settings::definitions())->where('module', $module);
        // Field names use _ for dots, so "stock.repeat_seconds" is posted as "stock_repeat_seconds".
        $name = fn (string $key) => str_replace('.', '_', $key);
        $validated = $request->validate(
            $fields->mapWithKeys(fn ($field, $key) => [$name($key) => $field['rules']])->all(),
            [],
            $fields->mapWithKeys(fn ($field, $key) => [$name($key) => strtolower($field['label'])])->all(),
        );

        $values = [];
        foreach ($fields as $key => $field) {
            $value = $validated[$name($key)] ?? null;
            if ($field['type'] === 'secret') {
                // Empty keeps what is saved; the remove box clears it.
                if ($request->boolean('clear_'.$name($key))) {
                    $values[$key] = null;
                } elseif (filled($value)) {
                    $values[$key] = trim($value);
                }

                continue;
            }
            $values[$key] = match ($field['type']) {
                'bool' => $request->boolean($name($key)),
                'text' => filled($value) ? trim($value) : null,
                default => $value,
            };
        }
        $buffer = Settings::get('marketplaces.buffer');
        Settings::set($values);
        if ($module === 'marketplaces' && (int) $values['marketplaces.buffer'] !== (int) $buffer) {
            ChannelListing::pluck('id')->each(fn ($id) => PushStockToChannel::dispatch($id));
            Stock::whereHas('branch', fn ($branch) => $branch->where('walmart_linked', true))->pluck('id')->each(fn ($id) => PushStockToWalmart::dispatch($id));
        }

        return redirect()->route('settings.show', $module)->with('status', Settings::MODULES[$module].' settings saved.');
    }
}

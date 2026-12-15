<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Models\Stock\StockMovement;
use App\Models\Stock\StockReason;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** The shop's own kinds of stock change, managed on Settings, Stock. Admins only. */
class StockReasonController extends Controller
{
    private const MAX_ACTIVE = 30;

    public function store(Request $request)
    {
        $validated = $request->validateWithBag('newReason', [
            'reason_name' => $this->nameRules(),
            'direction' => ['required', Rule::in(array_keys(StockReason::DIRECTIONS))],
            'note_required' => 'boolean',
        ], [], ['reason_name' => 'name']);
        if (StockReason::where('active', true)->count() >= self::MAX_ACTIVE) {
            return back()->withErrors(['reason_name' => 'You already have '.self::MAX_ACTIVE.' reasons switched on. Switch one off first.'], 'newReason');
        }

        $reason = StockReason::create([
            'name' => trim($validated['reason_name']),
            'direction' => $validated['direction'],
            'note_required' => $request->boolean('note_required'),
        ]);

        return redirect()->route('settings.show', 'stock')->with('status', "{$reason->name} added. It now shows on every product page.");
    }

    /** The direction can't change: past changes were counted that way. */
    public function update(Request $request, StockReason $stockReason)
    {
        $validated = $request->validateWithBag('reason'.$stockReason->id, [
            'reason_name' => $this->nameRules($stockReason),
            'note_required' => 'boolean',
            'active' => 'boolean',
        ], [], ['reason_name' => 'name']);
        if ($request->boolean('active') && ! $stockReason->active && StockReason::where('active', true)->count() >= self::MAX_ACTIVE) {
            return back()->withErrors(['reason_name' => 'You already have '.self::MAX_ACTIVE.' reasons switched on. Switch one off first.'], 'reason'.$stockReason->id);
        }

        $stockReason->update([
            'name' => trim($validated['reason_name']),
            'note_required' => $request->boolean('note_required'),
            'active' => $request->boolean('active'),
        ]);

        return redirect()->route('settings.show', 'stock')->with('status', "{$stockReason->name} saved.");
    }

    private function nameRules(?StockReason $ignore = null): array
    {
        return ['required', 'string', 'max:50', function ($attribute, $value, $fail) use ($ignore) {
            $name = mb_strtolower(trim($value));
            // Two reasons that read the same would make the history ambiguous.
            $builtIn = collect(StockMovement::REASONS)->push('Opening stock', 'Changed in Shopify')->map(fn ($label) => mb_strtolower($label));
            $taken = StockReason::whereRaw('lower(name) = ?', [$name])->when($ignore, fn ($query) => $query->whereKeyNot($ignore->id))->exists();
            if ($builtIn->contains($name) || $taken) {
                $fail('There is already a reason with this name.');
            }
        }];
    }
}

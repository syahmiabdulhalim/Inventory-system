<?php

namespace App\Http\Controllers\Stock;

use App\Http\Controllers\Controller;
use App\Models\Branches\Branch;
use App\Models\Products\Product;
use App\Models\Stock\StockMovement;
use App\Models\Stock\StockReason;
use App\Support\Settings;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class StockMovementController extends Controller
{
    public function store(Request $request, Product $product)
    {
        $branch = Branch::currentOrFail();
        $stock = $product->stockAt($branch);
        // The shop's own reasons are posted as "custom:ID"; only switched-on ones count.
        $custom = preg_match('/^custom:(\d+)$/', (string) $request->input('reason'), $match)
            ? StockReason::where('active', true)->find($match[1]) : null;
        $reason = $custom ? 'custom' : $request->input('reason');
        $validated = $request->validate([
            'reason' => ['required', $custom ? 'string' : Rule::in(array_keys(StockMovement::REASONS))],
            'amount' => ['required', 'integer', 'max:1000000', $reason === 'count' ? 'min:0' : 'min:1'],
            // Losses and count corrections need a reason someone can check later.
            'note' => ['nullable', 'string', 'max:255', Rule::requiredIf(($reason === 'damaged' && Settings::get('stock.note_for_damaged'))
                || ($reason === 'count' && Settings::get('stock.note_for_count') && (int) $request->input('amount') !== $stock->quantity)
                || ($custom?->note_required))],
        ], [
            'reason.in' => 'Choose one of the reasons shown.',
            'note.required' => match ($reason) {
                'damaged' => 'Say what happened, like "dropped" or "expired".',
                'custom' => "Add a note for {$custom?->name}.",
                default => 'The count is different from the '.$stock->quantity.' on record. Say why, like "found behind the shelf".',
            },
        ]);
        $this->refuseRepeat($request, $product, $branch, $custom ? 'custom_'.$custom->direction : $validated['reason'], 'amount', $custom);

        $movement = $stock->record($validated['reason'], (int) $validated['amount'], $request->user(), $validated['note'] ?? null, custom: $custom);

        return redirect()->route('products.show', $product)
            ->with('status', 'Stock change recorded. '.number_format($movement->quantity_after).' in stock.');
    }

    /** Sends stock from the current branch to another one. */
    public function transfer(Request $request, Product $product)
    {
        $from = Branch::currentOrFail();
        $validated = $request->validate([
            'to_branch_id' => ['required', 'integer', Rule::exists('branches', 'id'), Rule::notIn([$from->id])],
            'transfer_amount' => 'required|integer|min:1|max:1000000',
            'transfer_note' => 'nullable|string|max:255',
        ], [], ['to_branch_id' => 'branch', 'transfer_amount' => 'amount', 'transfer_note' => 'note']);
        $to = Branch::findOrFail($validated['to_branch_id']);
        $this->refuseRepeat($request, $product, $from, 'transfer_out', 'transfer_amount');
        [$amount, $note] = [(int) $validated['transfer_amount'], $validated['transfer_note'] ?? null];

        try {
            $movement = DB::transaction(function () use ($product, $from, $to, $amount, $note, $request) {
                $sent = $product->stockAt($from)->record('transfer_out', $amount, $request->user(), $note, $to);
                $product->stockAt($to)->record('transfer_in', $amount, $request->user(), $note, $from);

                return $sent;
            });
        } catch (ValidationException $e) {
            // Show "only N in stock" under the transfer form, not the stock change form.
            throw ValidationException::withMessages(['transfer_amount' => $e->errors()['amount']]);
        }

        return redirect()->route('products.show', $product)
            ->with('status', "Sent {$amount} to {$to->name}. ".number_format($movement->quantity_after).' left here.');
    }

    /** A double click sends the same change twice; anything this soon after is treated as one (Settings, Stock). */
    private function refuseRepeat(Request $request, Product $product, Branch $branch, string $reason, string $field, ?StockReason $custom = null): void
    {
        $seconds = (int) Settings::get('stock.repeat_seconds');
        if ($seconds === 0) {
            return;
        }
        $repeat = StockMovement::where(['product_id' => $product->id, 'branch_id' => $branch->id, 'user_id' => $request->user()->id, 'reason' => $reason])
            ->when($custom, fn ($query) => $query->where('stock_reason_id', $custom->id))
            ->where('created_at', '>=', now()->subSeconds($seconds))->exists();

        if ($repeat) {
            throw ValidationException::withMessages([
                $field => 'You saved this same kind of change a few seconds ago, so this looks like a double click. If it really is a second one, wait '.$seconds.' seconds and save again.',
            ]);
        }
    }
}

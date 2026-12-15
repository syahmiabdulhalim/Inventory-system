<?php

namespace App\Http\Controllers\Stock;

use App\Http\Controllers\Controller;
use App\Models\Branches\Branch;
use App\Models\Products\Product;
use App\Models\Stock\StockMovement;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class StockMovementController extends Controller
{
    public function store(Request $request, Product $product)
    {
        $validated = $request->validate([
            'reason' => ['required', Rule::in(array_keys(StockMovement::REASONS))],
            'amount' => ['required', 'integer', 'max:1000000', $request->input('reason') === 'count' ? 'min:0' : 'min:1'],
            'note' => 'nullable|string|max:255',
        ]);

        $movement = $product->stockAt(Branch::currentOrFail())
            ->record($validated['reason'], (int) $validated['amount'], $request->user(), $validated['note'] ?? null);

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
}

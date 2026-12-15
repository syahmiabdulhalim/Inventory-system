<?php

namespace App\Http\Controllers\Stock;

use App\Http\Controllers\Controller;
use App\Models\Products\Product;
use App\Models\Stock\StockMovement;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class StockMovementController extends Controller
{
    public function store(Request $request, Product $product)
    {
        $validated = $request->validate([
            'reason' => ['required', Rule::in(array_keys(StockMovement::REASONS))],
            'amount' => ['required', 'integer', 'max:1000000', $request->input('reason') === 'count' ? 'min:0' : 'min:1'],
            'note' => 'nullable|string|max:255',
        ]);

        $movement = $product->recordMovement($validated['reason'], (int) $validated['amount'], $request->user(), $validated['note'] ?? null);

        return redirect()->route('products.show', $product)
            ->with('status', 'Stock change recorded. '.number_format($movement->quantity_after).' in stock.');
    }
}

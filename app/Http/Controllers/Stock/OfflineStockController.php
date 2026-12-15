<?php

namespace App\Http\Controllers\Stock;

use App\Http\Controllers\Controller;
use App\Models\Branches\Branch;
use App\Models\Products\Product;
use App\Models\Stock\StockMovement;
use App\Support\Settings;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Stock changes saved on the phone without internet, sent when it is back.
 * The page and product list are kept on the phone; each change carries its own id, so sending twice records once.
 */
class OfflineStockController extends Controller
{
    public const REASONS = ['received', 'sold', 'damaged', 'count'];

    public function show()
    {
        return view('stock.offline', ['branch' => Branch::currentOrFail()]);
    }

    /** What the phone keeps for offline use: no costs or suppliers. */
    public function catalog()
    {
        $branch = Branch::currentOrFail();

        return response()->json([
            'branch' => ['id' => $branch->id, 'name' => $branch->name],
            'at' => now()->toIso8601String(),
            'photo_for_damaged' => (bool) Settings::get('stock.photo_for_damaged'),
            'note_for_damaged' => (bool) Settings::get('stock.note_for_damaged'),
            'products' => Product::query()->orderBy('name')
                ->join('stocks', fn ($join) => $join->on('stocks.product_id', '=', 'products.id')->where('stocks.branch_id', $branch->id))
                ->get(['products.id', 'products.name', 'products.sku', 'products.barcode', 'stocks.quantity'])
                ->map(fn ($product) => ['id' => $product->id, 'name' => $product->name, 'sku' => $product->sku, 'barcode' => $product->barcode, 'quantity' => (int) $product->quantity]),
        ])->header('Cache-Control', 'no-store');
    }

    /** One change at a time from the phone's list; the answer says done or what to fix. */
    public function sync(Request $request)
    {
        $user = $request->user();
        $data = $request->validate([
            'id' => 'required|uuid',
            'product_id' => ['required', 'integer', Rule::exists('products', 'id')->whereNull('deleted_at')],
            'branch_id' => ['required', 'integer', Rule::exists('branches', 'id')],
            'reason' => ['required', Rule::in(self::REASONS)],
            'amount' => ['required', 'integer', 'max:1000000', $request->input('reason') === 'count' ? 'min:0' : 'min:1'],
            'note' => 'nullable|string|max:200',
            'at' => 'required|date',
        ]);

        // Already sent, and the answer got lost on the way back.
        if ($done = StockMovement::firstWhere('client_id', $data['id'])) {
            return response()->json(['status' => 'done', 'quantity' => $done->quantity_after]);
        }
        $branch = Branch::findOrFail($data['branch_id']);
        abort_unless($user->seesAllBranches() || $user->branch_id === $branch->id, 403, 'You can only change stock at your own branch.');
        $stock = Product::findOrFail($data['product_id'])->stockAt($branch);

        $problem = match (true) {
            $data['reason'] === 'damaged' && Settings::get('stock.photo_for_damaged') => 'Damage needs a photo, so record it on the product page when you are online.',
            $data['reason'] === 'damaged' && Settings::get('stock.note_for_damaged') && blank($data['note'] ?? null) => 'Say what happened, like "dropped" or "expired".',
            $data['reason'] === 'count' && Settings::get('stock.note_for_count') && (int) $data['amount'] !== $stock->quantity && blank($data['note'] ?? null) => "The count is different from the {$stock->quantity} on record. Say why, like \"found behind the shelf\".",
            default => null,
        };
        if ($problem) {
            throw ValidationException::withMessages(['note' => $problem]);
        }

        // When it was saved on the phone, in the shop's time; a phone clock far off is not trusted.
        $at = Carbon::parse($data['at']);
        $at = $at->between(now()->subDays(30), now()->addMinutes(5)) ? $at : now();
        $note = trim(($data['note'] ?? '').' (saved offline '.$at->tz(config('app.shop_timezone'))->format('j M g:i a').')');

        $movement = $stock->record($data['reason'], (int) $data['amount'], $user, $note);
        $movement->forceFill(['client_id' => $data['id']])->save();

        return response()->json(['status' => 'done', 'quantity' => $movement->quantity_after]);
    }
}

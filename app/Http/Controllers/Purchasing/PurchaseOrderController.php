<?php

namespace App\Http\Controllers\Purchasing;

use App\Http\Controllers\Controller;
use App\Models\Branches\Branch;
use App\Models\Products\Product;
use App\Models\Purchasing\PurchaseOrder;
use App\Models\Purchasing\Supplier;
use App\Services\Purchasing\Reorder;
use App\Support\Settings;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Draft, then ordered, then received (maybe in parts). Admins and managers make and change orders;
 * staff see and receive their own branch's orders.
 */
class PurchaseOrderController extends Controller
{
    private const TABS = ['open' => 'Open', 'received' => 'Finished', 'cancelled' => 'Cancelled', 'all' => 'All'];

    public function index(Request $request)
    {
        $filters = $request->validate(['tab' => ['nullable', Rule::in(array_keys(self::TABS))], 'search' => 'nullable|string|max:100']);
        $tab = $filters['tab'] ?? 'open';
        $search = trim($filters['search'] ?? '');

        $orders = PurchaseOrder::visibleTo($request->user())->with('supplier', 'branch', 'lines')
            ->when($tab !== 'all', fn ($query) => $query->whereIn('status', match ($tab) {
                'open' => ['draft', 'ordered', 'partial'],
                'received' => ['received', 'closed'],
                'cancelled' => ['cancelled'],
            }))
            ->when($search !== '', function ($query) use ($search) {
                // "PO-000042", "42" or a supplier's name.
                $id = (int) preg_replace('/\D/', '', $search);
                $query->where(fn ($query) => $query->when($id, fn ($query) => $query->orWhere('id', $id))
                    ->orWhereHas('supplier', fn ($supplier) => $supplier->withTrashed()->where('name', 'like', "%{$search}%")));
            })
            ->latest('id')->paginate(20)->withQueryString();

        return view('purchase-orders.index', ['orders' => $orders, 'tab' => $tab, 'tabs' => self::TABS, 'search' => $search]);
    }

    /** ?supplier=ID starts with that supplier; ?reorder=1 fills in what is at or below its reorder point. */
    public function create(Request $request, Reorder $reorder)
    {
        $request->validate(['supplier' => 'nullable|integer', 'reorder' => 'nullable|boolean']);
        $branch = Branch::currentOrFail();
        $supplier = Supplier::find($request->integer('supplier'));
        $lines = collect();

        if ($request->boolean('reorder')) {
            $onOrder = $reorder->onOrder($branch);
            $due = Product::atBranch($branch)->whereColumn('stocks.quantity', '<=', 'stocks.low_stock_threshold')
                ->when($supplier, fn ($query) => $query->where('supplier_id', $supplier->id))
                ->orderBy('name')->limit(200)->get()
                // Already coming in enough? Then it is not due.
                ->filter(fn ($product) => $product->quantity + ($onOrder[$product->id] ?? 0) <= $product->low_stock_threshold);
            $daily = $reorder->dailySales($branch, $due->pluck('id')->all());
            $lead = $reorder->leadDays($supplier?->id ?? $due->first()?->supplier_id);
            $lines = $due->values()->map(fn ($product) => [
                'product_id' => $product->id,
                'quantity' => $reorder->quantity($product->quantity, $product->low_stock_threshold, $onOrder[$product->id] ?? 0, $daily[$product->id] ?? 0, $lead),
                'unit_cost' => $product->cost_price ?? '',
            ]);
            $supplier ??= Supplier::find($lines->isNotEmpty() ? Product::find($lines->first()['product_id'])->supplier_id : null);
        }

        return view('purchase-orders.form', $this->formData(new PurchaseOrder([
            'supplier_id' => $supplier?->id, 'branch_id' => $branch->id,
        ]), $lines));
    }

    public function store(Request $request)
    {
        $validated = $this->validated($request, isNew: true);

        // A double click would send the same order twice.
        $seconds = (int) Settings::get('stock.repeat_seconds');
        if ($seconds && PurchaseOrder::where(['user_id' => $request->user()->id, 'supplier_id' => $validated['supplier_id']])
            ->where('created_at', '>=', now()->subSeconds($seconds))->exists()) {
            throw ValidationException::withMessages(['supplier_id' => 'You saved an order to this supplier a few seconds ago, so this looks like a double click. Check the open orders first.']);
        }

        $order = DB::transaction(function () use ($validated, $request) {
            $order = PurchaseOrder::create([
                'user_id' => $request->user()->id,
                'status' => $request->input('action') === 'order' ? 'ordered' : 'draft',
                'ordered_at' => $request->input('action') === 'order' ? now() : null,
            ] + collect($validated)->except('lines')->all());
            $order->lines()->createMany($validated['lines']);

            return $order;
        });

        return redirect()->route('purchase-orders.show', $order)
            ->with('status', $order->number().($order->status === 'ordered' ? ' saved as ordered.' : ' saved as a draft. Mark it as ordered when you send it.'));
    }

    public function show(Request $request, PurchaseOrder $purchaseOrder)
    {
        $this->authorizeView($request, $purchaseOrder);
        $purchaseOrder->load('supplier', 'branch', 'user', 'lines.product');

        return view('purchase-orders.show', ['order' => $purchaseOrder]);
    }

    public function edit(Request $request, PurchaseOrder $purchaseOrder)
    {
        $this->authorizeView($request, $purchaseOrder);
        $this->refuseUnlessEditable($purchaseOrder);

        return view('purchase-orders.form', $this->formData($purchaseOrder->load('lines'), $purchaseOrder->lines->map->only('product_id', 'quantity', 'unit_cost')));
    }

    public function update(Request $request, PurchaseOrder $purchaseOrder)
    {
        $this->authorizeView($request, $purchaseOrder);
        $this->refuseUnlessEditable($purchaseOrder);
        $validated = $this->validated($request, isNew: false);

        DB::transaction(function () use ($purchaseOrder, $validated) {
            $purchaseOrder->update(collect($validated)->except('lines')->all());
            $purchaseOrder->lines()->delete();
            $purchaseOrder->lines()->createMany($validated['lines']);
        });

        return redirect()->route('purchase-orders.show', $purchaseOrder)->with('status', $purchaseOrder->number().' saved.');
    }

    /** draft -> ordered, ordered/partial -> closed, draft/ordered -> cancelled. */
    public function status(Request $request, PurchaseOrder $purchaseOrder)
    {
        $this->authorizeView($request, $purchaseOrder);
        $to = $request->validate(['to' => 'required|in:ordered,closed,cancelled'])['to'];
        $allowed = [
            'ordered' => $purchaseOrder->status === 'draft',
            'closed' => $purchaseOrder->status === 'partial',
            // Once anything arrived, the stock is real: close it short instead.
            'cancelled' => in_array($purchaseOrder->status, ['draft', 'ordered']) && ! $purchaseOrder->lines()->where('received', '>', 0)->exists(),
        ][$to];
        abort_unless($allowed, 409, 'This order can no longer be changed that way. Reload the page.');

        $purchaseOrder->update(['status' => $to] + ($to === 'ordered' ? ['ordered_at' => now()] : []));

        return redirect()->route('purchase-orders.show', $purchaseOrder)->with('status', $purchaseOrder->number().' '.[
            'ordered' => 'marked as ordered.', 'closed' => 'closed. The missing items are no longer expected.', 'cancelled' => 'cancelled.',
        ][$to]);
    }

    /**
     * Goods arrived: adds them to the order's branch, at the order's cost.
     * Locked, so two people receiving the same delivery can't count it twice.
     */
    public function receive(Request $request, PurchaseOrder $purchaseOrder)
    {
        $this->authorizeView($request, $purchaseOrder);
        $validated = $request->validate([
            'receive' => 'required|array',
            'receive.*' => 'nullable|integer|min:0|max:1000000',
            'note' => 'nullable|string|max:255',
        ], [], ['receive.*' => 'amount']);

        $arrived = DB::transaction(function () use ($purchaseOrder, $validated, $request) {
            $order = PurchaseOrder::lockForUpdate()->findOrFail($purchaseOrder->id);
            abort_unless($order->isOpen(), 409, 'This order is not waiting for goods. Reload the page.');
            $lines = $order->lines()->with('product')->get()->keyBy('id');

            $errors = [];
            foreach ($validated['receive'] as $lineId => $amount) {
                $line = $lines->get($lineId);
                if (! $line || (int) $amount === 0) {
                    continue;
                }
                if ($amount > $line->remaining()) {
                    $errors["receive.{$lineId}"] = "Only {$line->remaining()} still to come. Record any extra on the product page as Received.";
                }
            }
            if ($errors) {
                throw ValidationException::withMessages($errors);
            }

            $arrived = 0;
            foreach ($validated['receive'] as $lineId => $amount) {
                $line = $lines->get($lineId);
                if (! $line || ! $amount) {
                    continue;
                }
                $note = trim($order->number().' '.($validated['note'] ?? ''));
                $line->product->stockAt($order->branch)->record('received', (int) $amount, $request->user(), $note);
                $line->increment('received', (int) $amount);
                // The latest price paid becomes the product's cost, so profit stays right.
                if ((float) $line->unit_cost > 0) {
                    $line->product->update(['cost_price' => $line->unit_cost]);
                }
                $arrived += (int) $amount;
            }
            if ($arrived === 0) {
                throw ValidationException::withMessages(['receive' => 'Enter how many arrived for at least one item.']);
            }

            $complete = ! $order->lines()->whereColumn('received', '<', 'quantity')->exists();
            $order->update(['status' => $complete ? 'received' : 'partial', 'received_at' => $complete ? now() : null]);

            return $arrived;
        });

        return redirect()->route('purchase-orders.show', $purchaseOrder)
            ->with('status', number_format($arrived).' '.str('item')->plural($arrived).' added to '.$purchaseOrder->branch->name.'.');
    }

    /** The morning job, now: drafts for what needs reordering. */
    public function drafts(Request $request, Reorder $reorder)
    {
        // People kept to their own branch draft for it only.
        [$drafts, $noSupplier] = $reorder->draftOrders($request->user()->seesAllBranches() ? null : Branch::currentOrFail());

        return redirect()->route('purchase-orders.index')->with('status', match (true) {
            $drafts->isNotEmpty() => $drafts->count().' draft '.str('order')->plural($drafts->count()).' made. Check the amounts, then mark each as ordered.',
            $noSupplier > 0 => 'Nothing to draft: '.$noSupplier.' '.str('product')->plural($noSupplier).' to reorder '.($noSupplier === 1 ? 'has' : 'have').' no supplier. Set one when editing the product.',
            default => 'Nothing to draft: everything is above its reorder point or already on order.',
        }.($drafts->isNotEmpty() && $noSupplier ? " {$noSupplier} more ".($noSupplier === 1 ? 'has' : 'have').' no supplier.' : ''));
    }

    /** A copy to send the supplier. */
    public function pdf(Request $request, PurchaseOrder $purchaseOrder)
    {
        $this->authorizeView($request, $purchaseOrder);
        $purchaseOrder->load('supplier', 'branch', 'user', 'lines.product');

        return Pdf::loadView('purchase-orders.pdf', ['order' => $purchaseOrder])->setPaper('a4')
            ->setOption('isFontSubsettingEnabled', true)->download($purchaseOrder->number().'.pdf');
    }

    private function validated(Request $request, bool $isNew): array
    {
        $decimals = Settings::decimals();
        $validated = $request->validate([
            'supplier_id' => ['required', 'integer', Rule::exists('suppliers', 'id')->whereNull('deleted_at')],
            'branch_id' => ['required', 'integer', Rule::exists('branches', 'id'),
                ...($request->user()->seesAllBranches() ? [] : [Rule::in([Branch::currentOrFail()->id])])],
            'expected_on' => ['nullable', 'date', ...($isNew ? ['after_or_equal:today'] : [])],
            'note' => 'nullable|string|max:1000',
            'lines' => 'required|array|min:1|max:200',
            'lines.*.product_id' => ['required', 'integer', 'distinct', Rule::exists('products', 'id')->whereNull('deleted_at')],
            'lines.*.quantity' => 'required|integer|min:1|max:1000000',
            'lines.*.unit_cost' => 'required|numeric|min:0|max:'.Settings::maxPrice().'|decimal:0,'.$decimals,
        ], [
            'lines.required' => 'Add at least one item.',
            'lines.*.product_id.distinct' => 'This product is already on the order. Change the amount on its line instead.',
            'expected_on.after_or_equal' => 'The expected date can\'t be in the past.',
        ], [
            'supplier_id' => 'supplier', 'branch_id' => 'branch', 'expected_on' => 'expected date',
            'lines.*.product_id' => 'product', 'lines.*.quantity' => 'amount', 'lines.*.unit_cost' => 'cost',
        ]);
        $validated['lines'] = array_values($validated['lines']);

        return $validated;
    }

    private function formData(PurchaseOrder $order, $lines): array
    {
        return [
            'order' => $order,
            'lines' => collect(old('lines', $lines->all()))->values(),
            'suppliers' => Supplier::orderBy('name')->get(['id', 'name']),
            'branches' => auth()->user()->seesAllBranches() ? Branch::orderBy('name')->get(['id', 'name']) : collect([Branch::currentOrFail()]),
            'products' => Product::orderBy('name')->get(['id', 'name', 'sku', 'cost_price', 'supplier_id']),
        ];
    }

    private function authorizeView(Request $request, PurchaseOrder $order): void
    {
        abort_unless(PurchaseOrder::visibleTo($request->user())->whereKey($order->id)->exists(), 404);
    }

    /** Changing lines after goods arrived would make the order disagree with the stock. */
    private function refuseUnlessEditable(PurchaseOrder $order): void
    {
        abort_unless(in_array($order->status, ['draft', 'ordered']) && ! $order->lines()->where('received', '>', 0)->exists(), 409,
            'Goods have arrived on this order, so it can\'t be changed. Close it and make a new one.');
    }
}

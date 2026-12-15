<?php

namespace App\Http\Controllers\Purchasing;

use App\Http\Controllers\Controller;
use App\Models\Branches\Branch;
use App\Models\Products\Product;
use App\Models\Purchasing\PurchaseOrder;
use App\Models\Purchasing\PurchaseOrderFile;
use App\Models\Purchasing\Supplier;
use App\Services\Purchasing\Reorder;
use App\Services\Stock\Rebalance;
use App\Support\Settings;
use App\Support\Upload;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Draft, then ordered, then received (maybe in parts). Admins and managers make and change orders;
 * staff see and receive their own branch's orders.
 */
class PurchaseOrderController extends Controller
{
    private const TABS = ['open' => 'Open', 'late' => 'Late', 'received' => 'Finished', 'cancelled' => 'Cancelled', 'all' => 'All'];

    public function index(Request $request, Rebalance $rebalance)
    {
        $filters = $request->validate(['tab' => ['nullable', Rule::in(array_keys(self::TABS))], 'search' => 'nullable|string|max:100']);
        $tab = $filters['tab'] ?? 'open';
        $search = trim($filters['search'] ?? '');

        $orders = PurchaseOrder::visibleTo($request->user())->with('supplier', 'branch', 'lines')
            ->when($tab === 'late', fn ($query) => $query->late())
            ->when($tab !== 'all', fn ($query) => $query->whereIn('status', match ($tab) {
                'open' => ['draft', 'ordered', 'partial'],
                'late' => ['ordered', 'partial'],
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

        $user = $request->user();
        // Only moves this person can make: someone kept to one branch gives from theirs.
        $moves = $user->can('stock.manage') ? $rebalance->suggestions($user->seesAllBranches() ? null : Branch::current()) : collect();

        return view('purchase-orders.index', ['orders' => $orders, 'tab' => $tab, 'tabs' => self::TABS, 'search' => $search, 'moves' => $moves]);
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

        return $this->sent($request, $order, $order->number().($order->status === 'ordered' ? ' saved as ordered.' : ' saved as a draft. Mark it as ordered when you send it.'));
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

        return $this->sent($request, $purchaseOrder, $purchaseOrder->number().' '.[
            'ordered' => 'marked as ordered.', 'closed' => 'closed. The missing items are no longer expected.', 'cancelled' => 'cancelled.',
        ][$to]);
    }

    /** Asks the supplier when a late order will come. */
    public function chase(Request $request, PurchaseOrder $purchaseOrder)
    {
        $this->authorizeView($request, $purchaseOrder);
        abort_unless($purchaseOrder->isLate(), 409);
        $error = $purchaseOrder->load('supplier', 'branch', 'lines.product')->emailToSupplier($request->user(), late: true);
        $back = redirect()->route('purchase-orders.show', $purchaseOrder);

        return $error ? $back->withErrors(['email' => $error]) : $back->with('status', 'Asked '.$purchaseOrder->supplier->name.' when '.$purchaseOrder->number().' will arrive.');
    }

    /** Adds the supplier's invoice or delivery order: buyers, and the people who receive the goods. */
    public function attach(Request $request, PurchaseOrder $purchaseOrder)
    {
        $this->authorizeView($request, $purchaseOrder);
        abort_unless($request->user()->can('purchase_orders.manage') || $request->user()->can('stock.manage'), 403);
        $request->validate($this->fileRules($purchaseOrder, true), $this->fileMessages());
        $added = $this->storeFiles($request, $purchaseOrder);

        return redirect()->route('purchase-orders.show', $purchaseOrder)->with('status', $added.' '.str('file')->plural($added).' added.');
    }

    public function file(Request $request, PurchaseOrder $purchaseOrder, PurchaseOrderFile $file)
    {
        $this->authorizeView($request, $purchaseOrder);

        // Photos open in the browser; PDFs download, as a PDF can carry scripts.
        return Upload::show($file->path, $file->name, $file->isImage());
    }

    public function detach(Request $request, PurchaseOrder $purchaseOrder, PurchaseOrderFile $file)
    {
        $this->authorizeView($request, $purchaseOrder);
        $file->delete();
        Storage::disk('local')->delete($file->path);

        return redirect()->route('purchase-orders.show', $purchaseOrder)->with('status', "{$file->name} removed.");
    }

    private function fileRules(PurchaseOrder $order, bool $required): array
    {
        return [
            'files' => [$required ? 'required' : 'nullable', 'array', 'max:10', function ($attribute, $value, $fail) use ($order) {
                if ($order->files()->count() + count($value) > PurchaseOrderFile::MAX) {
                    $fail('An order can keep '.PurchaseOrderFile::MAX.' files. Remove some first.');
                }
            }],
            'files.*' => 'file|mimes:jpg,jpeg,png,webp,pdf|max:5120',
        ];
    }

    private function fileMessages(): array
    {
        return [
            'files.required' => 'Choose a photo or PDF first.',
            'files.max' => 'Add at most 10 files at a time.',
            'files.*.mimes' => 'Only photos (JPG, PNG, WebP) and PDFs can go here.',
            'files.*.max' => 'Each file can be up to 5 MB.',
        ];
    }

    /** Stores the uploads under random names; the name people gave the file is only shown. @return int how many */
    private function storeFiles(Request $request, PurchaseOrder $order): int
    {
        foreach ($request->file('files', []) as $upload) {
            $order->files()->create([
                'user_id' => $request->user()->id,
                'path' => $upload->store('purchase-orders', 'local'),
                'name' => str($upload->getClientOriginalName())->replaceMatches('/[^\pL\pN ._()-]+/u', '_')->limit(150, '')->toString() ?: 'file',
                'mime' => $upload->getMimeType(),
                'size' => $upload->getSize(),
            ]);
        }

        return count($request->file('files', []));
    }

    /** Send again, or for the first time on an order marked as ordered without it. */
    public function email(Request $request, PurchaseOrder $purchaseOrder)
    {
        $this->authorizeView($request, $purchaseOrder);
        abort_unless($purchaseOrder->isOpen(), 409, 'Only orders still waiting for goods are emailed. Reload the page.');
        $error = $purchaseOrder->emailToSupplier($request->user());

        $back = redirect()->route('purchase-orders.show', $purchaseOrder);

        return $error ? $back->withErrors(['email' => $error]) : $back->with('status', $purchaseOrder->number().' emailed to '.$purchaseOrder->emailed_to.'.');
    }

    /** After saving: emails the order when it was just ordered and "email it" was ticked. */
    private function sent(Request $request, PurchaseOrder $order, string $status)
    {
        $error = null;
        if ($order->status === 'ordered' && $request->boolean('email')) {
            $error = $order->emailToSupplier($request->user());
            $status .= $error ? '' : ' Emailed to '.$order->emailed_to.'.';
        }

        $back = redirect()->route('purchase-orders.show', $order)->with('status', $status);

        return $error ? $back->withErrors(['email' => $error]) : $back;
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
            // The delivery order can come in with the goods.
            ...$this->fileRules($purchaseOrder, false),
        ], $this->fileMessages(), ['receive.*' => 'amount']);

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

        $this->storeFiles($request, $purchaseOrder);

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

        return $purchaseOrder->pdf()->download($purchaseOrder->number().'.pdf');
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

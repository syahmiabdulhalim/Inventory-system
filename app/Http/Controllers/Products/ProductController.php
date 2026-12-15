<?php

namespace App\Http\Controllers\Products;

use App\Http\Controllers\Controller;
use App\Models\Branches\Branch;
use App\Models\Products\Product;
use App\Models\Products\ProductPhoto;
use App\Models\Purchasing\PurchaseOrderLine;
use App\Services\Purchasing\Reorder;
use App\Support\Settings;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

class ProductController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index(Request $request)
    {
        $request->validate(['search' => 'nullable|string|max:255']);
        $search = trim($request->input('search') ?? '');
        $reorderOnly = $request->boolean('reorder');

        // A scanner types the whole code and presses Enter: an exact match opens the product.
        if ($search !== '') {
            $code = strtolower($search);
            $match = Product::whereRaw('lower(barcode) = ?', [$code])->first() ?? Product::whereRaw('lower(sku) = ?', [$code])->first();
            if ($match) {
                return redirect()->route('products.show', $match)->with('scanned', true);
            }
        }

        $branch = Branch::currentOrFail();
        $products = Product::atBranch($branch)->with('latestMovement.user', 'latestMovement.transferBranch')
            ->when($search !== '', fn ($query) => $query->whereAny(['name', 'sku', 'barcode'], 'like', "%{$search}%"))
            ->when($reorderOnly, fn ($query) => $query->whereColumn('stocks.quantity', '<=', 'stocks.low_stock_threshold'))
            ->orderByRaw('stocks.quantity <= stocks.low_stock_threshold desc')->orderBy('name')->paginate(20)->withQueryString();

        return view('products.index', compact('products', 'search', 'reorderOnly', 'branch'));
    }

    /**
     * Show the form for creating a new resource.
     */
    public function create()
    {
        return view('products.create', ['branch' => Branch::currentOrFail()]);
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request)
    {
        $validated = $request->validate(
            $this->rules() + ['quantity' => 'required|integer|min:0|max:1000000'],
            $this->messages(),
            ['low_stock_threshold' => 'reorder point', 'quantity' => 'opening stock'],
        );

        $branch = Branch::currentOrFail();
        $validated = $this->storePhoto($request, $validated);

        $product = DB::transaction(function () use ($validated, $branch, $request) {
            $product = Product::create($validated);
            // The first reorder point applies to every branch; each branch can change its own later.
            $product->stocks()->update(['low_stock_threshold' => $validated['low_stock_threshold']]);
            $product->stockAt($branch)->record('opening', (int) $validated['quantity'], $request->user());

            return $product;
        });
        $this->addPhotos($request, $product);

        return redirect()->route('products.index');
    }

    /**
     * Display the product, its stock and its history at the current branch.
     */
    public function show(Product $product)
    {
        $branch = Branch::currentOrFail();
        $product = Product::atBranch($branch)->findOrFail($product->id);
        $movements = $product->movements()->where('branch_id', $branch->id)
            ->with('user', 'transferBranch')->latest('id')->paginate(20);
        $otherBranches = Branch::whereKeyNot($branch->id)->orderBy('name')->get();
        // Still to arrive at this branch on open purchase orders.
        $onOrder = (int) PurchaseOrderLine::where('product_id', $product->id)
            ->whereHas('purchaseOrder', fn ($order) => $order->where('branch_id', $branch->id)->whereIn('status', ['ordered', 'partial']))
            ->sum(DB::raw('quantity - received'));

        // Why the reorder point is what it is, when the morning job sets it.
        $basis = null;
        if (Settings::get('reorder.auto_points') && $product->reorder_auto) {
            $reorder = app(Reorder::class);
            $basis = ['daily' => $reorder->dailySales($branch, [$product->id])[$product->id] ?? 0, 'lead' => $reorder->leadDays($product->supplier_id)];
        }

        return view('products.show', compact('product', 'movements', 'branch', 'otherBranches', 'onOrder', 'basis'));
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(string $id)
    {
        $branch = Branch::currentOrFail();
        $product = Product::atBranch($branch)->findOrFail($id);

        return view('products.edit', compact('product', 'branch'));
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, Product $product)
    {
        $validated = $request->validate($this->rules($product), $this->messages(), ['low_stock_threshold' => 'reorder point']);

        $product->stockAt(Branch::currentOrFail())->update(['low_stock_threshold' => $validated['low_stock_threshold']]
            + (Settings::get('reorder.auto_points') ? ['reorder_auto' => $request->boolean('reorder_auto')] : []));
        unset($validated['low_stock_threshold']);

        $oldPhoto = $product->photo;
        $product->update($this->storePhoto($request, $validated));
        if ($oldPhoto && $oldPhoto !== $product->photo) {
            Storage::disk('public')->delete($oldPhoto);
        }
        $this->addPhotos($request, $product);

        return redirect()->route('products.index');
    }

    /** One of the more photos becomes the main one; the main one, if any, takes its place. */
    public function mainPhoto(Product $product, ProductPhoto $photo)
    {
        DB::transaction(function () use ($product, $photo) {
            $main = $product->photo;
            $product->update(['photo' => $photo->path]);
            $main ? $photo->update(['path' => $main]) : $photo->delete();
        });

        return redirect()->route('products.edit', $product)->with('status', 'Main photo changed.');
    }

    public function destroyPhoto(Product $product, ProductPhoto $photo)
    {
        $photo->delete();
        Storage::disk('public')->delete($photo->path);

        return redirect()->route('products.edit', $product)->with('status', 'Photo removed.');
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(string $id)
    {
        $product = Product::findOrFail($id);
        $product->delete();

        return redirect()->route('products.index')->with('status', "{$product->name} deleted.");
    }

    /** A printable page of barcode labels; the browser does the printing. */
    public function labels(Request $request, Product $product)
    {
        $validated = $request->validate([
            'copies' => 'required|integer|min:1|max:500',
            'size' => ['required', Rule::in(['sheet', 'roll'])],
        ], ['copies.max' => 'Print at most 500 labels at a time.']);

        // Products without their own barcode get their SKU printed as one, which the scanner search also finds.
        return view('products.labels', [
            'product' => $product,
            'code' => $product->barcode ?? $product->sku,
            'copies' => (int) $validated['copies'],
            'size' => $validated['size'],
        ]);
    }

    private const MESSAGES = [
        'sku.regex' => 'Use letters, numbers, dots, dashes or underscores only, with no spaces.',
        'barcode.regex' => 'Use letters, numbers or dashes only, with no spaces.',
    ];

    /** Limits that depend on the shop's currency (Settings, General). */
    private function messages(): array
    {
        $max = Settings::money(Settings::maxPrice());
        $decimals = Settings::decimals();
        $places = fn (string $example) => $decimals === 0 ? 'Use whole numbers only, with no decimal places.' : "Use at most 2 decimal places, like {$example}.";

        return self::MESSAGES + [
            'price.decimal' => $places('12.50'),
            'cost_price.decimal' => $places('8.40'),
            'price.max' => "The price can be at most {$max}. Check for an extra digit.",
            'cost_price.max' => "The cost can be at most {$max}. Check for an extra digit.",
            'photos.*.image' => 'Only photos can go here: JPG, PNG or WebP.',
            'photos.*.mimes' => 'Only photos can go here: JPG, PNG or WebP.',
            'photos.*.max' => 'Each photo can be up to 2 MB.',
        ];
    }

    /** EAN-8, UPC-A, EAN-13 and GTIN-14 end in a check digit; a wrong one means a typo. */
    public static function validCheckDigit(string $code): bool
    {
        if (! preg_match('/^(\d{8}|\d{12,14})$/', $code)) {
            return true; // not a retail barcode, so nothing to check
        }
        $digits = array_reverse(str_split(substr($code, 0, -1)));
        $sum = 0;
        foreach ($digits as $i => $digit) {
            $sum += (int) $digit * ($i % 2 === 0 ? 3 : 1);
        }

        return (10 - $sum % 10) % 10 === (int) substr($code, -1);
    }

    /** Limits match the database columns, so a typo is refused instead of saved wrong. */
    private function rules(?Product $product = null): array
    {
        $decimals = Settings::decimals();

        return [
            'name' => 'required|string|max:255',
            'description' => 'nullable|string|max:2000',
            'sku' => ['required', 'string', 'max:64', 'regex:/^[A-Za-z0-9][A-Za-z0-9._-]*$/', function ($attribute, $value, $fail) use ($product) {
                // "pen-1" and "PEN-1" are the same code to people (and to a barcode scanner set to caps).
                $taken = Product::withTrashed()->whereRaw('lower(sku) = ?', [strtolower($value)])
                    ->when($product, fn ($query) => $query->whereKeyNot($product->id))->first();
                if ($taken) {
                    $fail("This SKU is already used by {$taken->name}".($taken->trashed() ? ' (deleted)' : '').'.');
                }
            }],
            'low_stock_threshold' => 'required|integer|min:0|max:1000000',
            'price' => 'required|numeric|decimal:0,'.$decimals.'|min:0|max:'.Settings::maxPrice(),
            'cost_price' => 'nullable|numeric|decimal:0,'.$decimals.'|min:0|max:'.Settings::maxPrice(),
            'supplier_id' => ['nullable', 'integer', Rule::exists('suppliers', 'id')->whereNull('deleted_at')],
            'barcode' => ['nullable', 'string', 'max:64', 'regex:/^[A-Za-z0-9-]+$/', function ($attribute, $value, $fail) use ($product) {
                if (! self::validCheckDigit($value)) {
                    return $fail('This barcode\'s last digit does not match the others. Check for a typo, or scan it instead.');
                }
                $taken = Product::withTrashed()->whereRaw('lower(barcode) = ?', [strtolower($value)])
                    ->when($product, fn ($query) => $query->whereKeyNot($product->id))->first();
                if ($taken) {
                    $fail("This barcode is already used by {$taken->name}".($taken->trashed() ? ' (deleted)' : '').'.');
                }
            }],
            'photo' => 'nullable|image|mimes:jpg,jpeg,png,webp|max:2048',
            'photos' => ['nullable', 'array', function ($attribute, $value, $fail) use ($product) {
                $have = $product ? $product->photos()->count() : 0;
                if ($have + count($value) > ProductPhoto::MAX) {
                    $fail('A product can have '.ProductPhoto::MAX.' more photos'.($have ? ", and this one has {$have}. Remove some first, or choose fewer." : '. Choose fewer.'));
                }
            }],
            'photos.*' => 'image|mimes:jpg,jpeg,png,webp|max:2048',
        ];
    }

    /** Saves "more photos" after the ones already there. */
    private function addPhotos(Request $request, Product $product): void
    {
        $next = (int) $product->photos()->max('position');
        foreach ($request->file('photos', []) as $file) {
            $product->photos()->create(['path' => $file->store('products', 'public'), 'position' => ++$next]);
        }
    }

    /** Swaps the uploaded file for its saved path. Without an upload, the current photo stays. */
    private function storePhoto(Request $request, array $validated): array
    {
        unset($validated['photo'], $validated['photos']);

        return $request->hasFile('photo')
            ? ['photo' => $request->file('photo')->store('products', 'public')] + $validated
            : $validated;
    }
}

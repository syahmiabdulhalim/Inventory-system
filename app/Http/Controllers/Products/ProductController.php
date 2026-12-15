<?php

namespace App\Http\Controllers\Products;

use App\Http\Controllers\Controller;
use App\Models\Branches\Branch;
use App\Models\Products\Product;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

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

        $products = Product::atBranch(Branch::currentOrFail())->with('latestMovement.user', 'latestMovement.transferBranch')
            ->when($search !== '', fn ($query) => $query->whereAny(['name', 'sku'], 'like', "%{$search}%"))
            ->when($reorderOnly, fn ($query) => $query->whereColumn('stocks.quantity', '<=', 'stocks.low_stock_threshold'))
            ->orderByRaw('stocks.quantity <= stocks.low_stock_threshold desc')->orderBy('name')->get();

        return view('products.index', compact('products', 'search', 'reorderOnly'));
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
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'description' => 'nullable|string',
            'sku' => 'required|string|max:255|unique:products',
            'quantity' => 'required|integer|min:0',
            'low_stock_threshold' => 'required|integer|min:0',
            'price' => 'required|numeric|min:0',
            'photo' => 'nullable|image|mimes:jpg,jpeg,png,webp|max:2048',
        ], [], ['low_stock_threshold' => 'reorder point', 'quantity' => 'opening stock']);

        $branch = Branch::currentOrFail();
        $validated = $this->storePhoto($request, $validated);

        DB::transaction(function () use ($validated, $branch, $request) {
            $product = Product::create($validated);
            // The first reorder point applies to every branch; each branch can change its own later.
            $product->stocks()->update(['low_stock_threshold' => $validated['low_stock_threshold']]);
            $product->stockAt($branch)->record('opening', (int) $validated['quantity'], $request->user());
        });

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
            ->with('user', 'transferBranch')->latest('id')->simplePaginate(20);
        $otherBranches = Branch::whereKeyNot($branch->id)->orderBy('name')->get();

        return view('products.show', compact('product', 'movements', 'branch', 'otherBranches'));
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
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'description' => 'nullable|string',
            'sku' => 'required|string|max:255|unique:products,sku,' . $product->id,
            'low_stock_threshold' => 'required|integer|min:0',
            'price' => 'required|numeric|min:0',
            'photo' => 'nullable|image|mimes:jpg,jpeg,png,webp|max:2048',
        ], [], ['low_stock_threshold' => 'reorder point']);

        $product->stockAt(Branch::currentOrFail())->update(['low_stock_threshold' => $validated['low_stock_threshold']]);
        unset($validated['low_stock_threshold']);

        $oldPhoto = $product->photo;
        $product->update($this->storePhoto($request, $validated));
        if ($oldPhoto && $oldPhoto !== $product->photo) {
            Storage::disk('public')->delete($oldPhoto);
        }

        return redirect()->route('products.index');
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(string $id)
    {
        $product = Product::findOrFail($id);
        $product->delete();
        return redirect()->route('products.index');
    }

    /** Swaps the uploaded file for its saved path. Without an upload, the current photo stays. */
    private function storePhoto(Request $request, array $validated): array
    {
        unset($validated['photo']);

        return $request->hasFile('photo')
            ? ['photo' => $request->file('photo')->store('products', 'public')] + $validated
            : $validated;
    }
}

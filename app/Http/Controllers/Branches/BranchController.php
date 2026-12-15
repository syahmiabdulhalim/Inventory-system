<?php

namespace App\Http\Controllers\Branches;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Users\UserController;
use App\Jobs\PushStockToShopify;
use App\Models\Branches\Branch;
use App\Models\Channels\ChannelConnection;
use App\Models\Stock\Stock;
use App\Models\User;
use App\Services\Shopify\ShopifyClient;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;

class BranchController extends Controller
{
    /** Branches, and who works where. */
    public function index(Request $request, ShopifyClient $shopify)
    {
        // People can be narrowed by name or email, branch ("none" = no branch yet) and role.
        $filters = $request->validate([
            'search' => 'nullable|string|max:255',
            'branch' => ['nullable', Rule::in(['none', ...Branch::pluck('id')->map(fn ($id) => (string) $id)])],
            'role' => ['nullable', Rule::in(array_keys(UserController::roles()))],
            'branch_search' => 'nullable|string|max:100',
            'tab' => 'nullable|in:branches,people,shopify',
        ]);
        // A people filter without a tab (like the People count link from older pages) means the People tab.
        $tab = $filters['tab'] ?? (filled($filters['search'] ?? null) || filled($filters['branch'] ?? null) || filled($filters['role'] ?? null) ? 'people' : 'branches');
        $search = trim($filters['search'] ?? '');
        $branchSearch = trim($filters['branch_search'] ?? '');
        // Stock numbers per branch, leaving out deleted products.
        $live = fn ($query) => $query->whereHas('product', fn ($product) => $product->withoutTrashed());

        // null: Shopify is not set up. false: it is, but could not be reached.
        // Only asked of Shopify when its tab is open, so the other tabs stay fast.
        $locations = null;
        if ($tab === 'shopify' && ShopifyClient::enabled()) {
            try {
                $locations = $shopify->locations();
            } catch (\Throwable $e) {
                Log::warning('Could not load Shopify locations: '.$e->getMessage());
                $locations = false;
            }
        }

        // Two lists on one page, so each pages on its own query key.
        return view('branches.index', [
            'branches' => Branch::with(['users' => fn ($query) => $query->with('roles')->orderBy('name')])->withCount(['users', 'stocks as reorder_count' => fn ($query) => $live($query)->whereColumn('quantity', '<=', 'low_stock_threshold')])
                ->withSum(['stocks as units' => $live], 'quantity')
                ->addSelect(['stock_value' => Stock::query()->join('products', 'products.id', '=', 'stocks.product_id')
                    ->whereColumn('stocks.branch_id', 'branches.id')->whereNull('products.deleted_at')
                    ->selectRaw('coalesce(sum(stocks.quantity * products.cost_price), 0)')])
                ->when($branchSearch !== '', fn ($query) => $query->where('name', 'like', "%{$branchSearch}%"))
                ->orderBy('name')->paginate(10, pageName: 'branches_page')->withQueryString(),
            'branchSearch' => $branchSearch,
            // Where each branch's stock is also sold.
            // Each branch's children: its marketplace connections (people come with the branch).
            'connections' => ChannelConnection::get(['id', 'branch_id', 'channel', 'shop_name', 'last_error'])->groupBy('branch_id'),
            'unassigned' => User::whereNull('branch_id')->count(),
            'allBranches' => Branch::orderBy('name')->get(),
            'people' => User::with('roles', 'branch')
                ->when($search !== '', fn ($query) => $query->whereAny(['name', 'email'], 'like', "%{$search}%"))
                ->when(($filters['branch'] ?? null) === 'none', fn ($query) => $query->whereNull('branch_id'))
                ->when(is_numeric($filters['branch'] ?? null), fn ($query) => $query->where('branch_id', $filters['branch']))
                ->when($filters['role'] ?? null, fn ($query, $role) => $query->role($role))
                ->orderByRaw('deactivated_at is not null')->orderBy('name')->paginate(15, pageName: 'people_page')->withQueryString(),
            'filters' => ['search' => $search] + $filters,
            'tab' => $tab,
            'peopleCount' => User::count(),
            'locations' => $locations,
        ]);
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'branch_name' => ['required', 'string', 'max:100', function ($attribute, $value, $fail) {
                // "North" and "north " would look like two branches to the system but one to people.
                if (Branch::whereRaw('lower(name) = ?', [mb_strtolower(trim($value))])->exists()) {
                    $fail('There is already a branch with this name.');
                }
            }],
        ], [], ['branch_name' => 'branch name']);
        $branch = Branch::create(['name' => $validated['branch_name']]);

        return redirect()->route('branches.index')->with('status', "{$branch->name} added. Every product starts at 0 there.");
    }

    /**
     * Links a branch to a Shopify location, or unlinks it.
     * On linking, this branch's numbers are sent to Shopify and replace what the location had.
     */
    public function linkShopify(Request $request, Branch $branch)
    {
        $validated = $request->validate([
            'shopify_location_id' => ['nullable', 'string', 'starts_with:gid://shopify/Location/', Rule::unique('branches')->ignore($branch)],
        ], ['shopify_location_id.unique' => 'Another branch is already linked to that Shopify location.']);
        $branch->update(['shopify_location_id' => $validated['shopify_location_id'] ?? null]);

        if (! $branch->shopify_location_id) {
            return redirect()->route('branches.index', ['tab' => 'shopify'])->with('status', "{$branch->name} is no longer linked to Shopify.");
        }

        $branch->stocks()->pluck('id')->each(fn ($id) => PushStockToShopify::dispatch($id));

        return redirect()->route('branches.index', ['tab' => 'shopify'])->with('status', "{$branch->name} is linked. Its stock is being sent to Shopify.");
    }

    /** Admins and managers choose which branch they are looking at. */
    public function switch(Request $request)
    {
        abort_unless($request->user()->seesAllBranches(), 403);
        $validated = $request->validate(['branch_id' => ['required', 'integer', Rule::exists('branches', 'id')]]);
        $request->session()->put('branch_id', (int) $validated['branch_id']);

        return back();
    }
}

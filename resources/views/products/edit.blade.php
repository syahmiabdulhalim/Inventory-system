<x-shop-layout title="Edit product">
    <x-panel class="max-w-2xl">
        <form action="{{ route('products.update', $product) }}" method="POST" enctype="multipart/form-data" class="grid gap-5">
            @csrf
            @method('PUT')
            @include('products.fields')
            <div class="flex items-center gap-5 pt-1">
                <x-shop-button>Save changes</x-shop-button>
                <a href="{{ route('products.show', $product) }}" data-popout-page="view" class="text-sm font-medium underline-offset-4 hover:underline">Cancel</a>
            </div>
        </form>
    </x-panel>

    @can('products.manage')
        <x-panel class="max-w-2xl border-reorder/40" aria-labelledby="delete-heading">
            <h2 id="delete-heading" class="font-semibold text-reorder">Delete this product</h2>
            <p class="mt-1 text-sm text-steel">It disappears from every branch and marketplace sync. Its history stays in reports, and its SKU can't be used again.</p>
            <form action="{{ route('products.destroy', $product) }}" method="POST" class="mt-3" onsubmit="return confirm(@js('Delete '.$product->name.' from every branch?'))">
                @csrf
                @method('DELETE')
                <button type="submit" class="rounded-lg border border-reorder px-4 py-2 text-sm font-semibold text-reorder hover:bg-reorder hover:text-white focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-reorder">Delete {{ $product->name }}</button>
            </form>
        </x-panel>
    @endcan
</x-shop-layout>

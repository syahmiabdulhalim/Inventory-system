<x-shop-layout title="Edit product" :crumbs="[route('products.show', $product) => $product->name]">
    <x-panel class="max-w-2xl">
        <form action="{{ route('products.update', $product) }}" method="POST" enctype="multipart/form-data" class="grid gap-5">
            @csrf
            @method('PUT')
            @include('products.fields')
            <div class="flex flex-wrap items-center gap-5 pt-1">
                <x-shop-button>Save changes</x-shop-button>
                <a href="{{ route('products.show', $product) }}" data-popout-page="view" class="text-sm font-medium underline-offset-4 hover:underline">Cancel</a>
                {{-- Joins the delete form below through form=; forms can't sit inside each other. --}}
                <button type="submit" form="delete-product" class="ml-auto rounded-lg px-2 py-1.5 text-sm font-medium text-reorder underline-offset-4 hover:underline focus-visible:outline focus-visible:outline-2 focus-visible:outline-reorder">Delete product</button>
            </div>
        </form>
        @foreach ($product->photos as $photo)
            <form id="photo-main-{{ $photo->id }}" action="{{ route('products.photos.main', [$product, $photo]) }}" method="POST" hidden>@csrf</form>
            <form id="photo-remove-{{ $photo->id }}" action="{{ route('products.photos.destroy', [$product, $photo]) }}" method="POST" hidden
                data-confirm="Remove this photo?" data-confirm-detail="It is deleted from the product." data-confirm-button="Remove photo">@csrf @method('DELETE')</form>
        @endforeach
        <form id="delete-product" action="{{ route('products.destroy', $product) }}" method="POST" hidden
            data-confirm="Delete {{ $product->name }}?" data-confirm-detail="It disappears from every branch and marketplace sync. Its history stays in reports, and its SKU can't be used again." data-confirm-button="Delete product">
            @csrf
            @method('DELETE')
        </form>
    </x-panel>
</x-shop-layout>

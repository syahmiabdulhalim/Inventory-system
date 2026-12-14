<x-shop-layout title="Edit product">
    <x-panel class="max-w-2xl">
        <form action="{{ route('products.update', $product) }}" method="POST" enctype="multipart/form-data" class="space-y-5">
            @csrf
            @method('PUT')
            @include('products.fields')
            <div class="flex items-center gap-5 pt-1">
                <x-shop-button>Save changes</x-shop-button>
                <a href="{{ route('products.show', $product) }}" class="text-sm font-medium underline-offset-4 hover:underline">Cancel</a>
            </div>
        </form>
    </x-panel>
</x-shop-layout>

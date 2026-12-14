<x-shop-layout title="Edit product">
    <div class="max-w-xl">
        <h1 class="text-3xl font-bold">Edit product</h1>
        <form action="{{ route('products.update', $product) }}" method="POST" class="mt-8 space-y-6">
            @csrf
            @method('PUT')
            @include('products.fields')
            <div class="flex items-center gap-6 pt-2">
                <button type="submit" class="rounded-sm bg-board px-5 py-2.5 font-semibold text-white hover:bg-ink focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-board">Save changes</button>
                <a href="{{ route('products.index') }}" class="font-medium underline-offset-4 hover:underline">Cancel</a>
            </div>
        </form>
    </div>
</x-shop-layout>

<x-shop-layout title="Add product">
    <x-panel class="max-w-2xl">
        <form action="{{ route('products.store') }}" method="POST" enctype="multipart/form-data" class="grid gap-5">
            @csrf
            @include('products.fields')
            <div class="flex items-center gap-5 pt-1">
                <x-shop-button>Add product</x-shop-button>
                <a href="{{ route('products.index') }}" class="text-sm font-medium underline-offset-4 hover:underline">Cancel</a>
            </div>
        </form>
    </x-panel>
</x-shop-layout>

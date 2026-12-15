<?php

namespace Tests;

use App\Models\Branches\Branch;
use App\Models\Products\Product;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    /** A product whose quantity and reorder point are set at the main branch, without history. */
    protected function makeProduct(array $attributes): Product
    {
        $product = Product::create($attributes);
        $product->stockAt(Branch::orderBy('id')->first())
            ->update(array_intersect_key($attributes, array_flip(['quantity', 'low_stock_threshold'])));

        return $product;
    }

    /** How many of a product a branch has (the main branch by default). */
    protected function quantity(Product $product, ?Branch $branch = null): int
    {
        return $product->stockAt($branch ?? Branch::orderBy('id')->first())->quantity;
    }
}

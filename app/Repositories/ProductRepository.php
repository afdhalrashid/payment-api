<?php

namespace App\Repositories;

use App\Models\Product;
use Illuminate\Database\Eloquent\Collection;

class ProductRepository
{
    public function findById(int $id): ?Product
    {
        return Product::find($id);
    }

    public function findByIds(array $ids): Collection
    {
        return Product::whereIn('id', $ids)
            ->where('is_active', true)
            ->get();
    }

    public function findActive(): Collection
    {
        return Product::where('is_active', true)
            ->orderBy('name')
            ->get();
    }
}

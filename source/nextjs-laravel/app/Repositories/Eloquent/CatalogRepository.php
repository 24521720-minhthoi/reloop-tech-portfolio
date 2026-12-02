<?php

namespace App\Repositories\Eloquent;

use App\Models\Brand;
use App\Models\Category;
use App\Models\Listing;
use App\Models\ProductModel;
use App\Repositories\Contracts\CatalogRepositoryInterface;
use Illuminate\Database\Eloquent\Collection;

class CatalogRepository implements CatalogRepositoryInterface
{
    public function getCategories(): Collection
    {
        return Category::with('children')->whereNull('parent_category_id')->get();
    }

    public function getBrands(): Collection
    {
        return Brand::all();
    }

    public function getProductModels(): Collection
    {
        return ProductModel::with(['category', 'brand', 'specifications'])->get();
    }

    public function getActiveListings(): Collection
    {
        return Listing::with([
            'deviceUnit.productModel.brand',
            'deviceUnit.productModel.category',
            'passportVersion',
        ])->where('status', 'ACTIVE')->latest()->get();
    }

    public function findListingById(string $listingId): ?Listing
    {
        return Listing::with([
            'deviceUnit.productModel.brand',
            'deviceUnit.productModel.category',
            'passportVersion',
        ])->find($listingId);
    }
}

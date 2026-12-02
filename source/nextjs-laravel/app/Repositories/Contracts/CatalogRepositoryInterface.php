<?php

namespace App\Repositories\Contracts;

use App\Models\Brand;
use App\Models\Category;
use App\Models\Listing;
use App\Models\ProductModel;
use Illuminate\Database\Eloquent\Collection;

interface CatalogRepositoryInterface
{
    public function getCategories(): Collection;

    public function getBrands(): Collection;

    public function getProductModels(): Collection;

    public function getActiveListings(): Collection;

    public function findListingById(string $listingId): ?Listing;
}

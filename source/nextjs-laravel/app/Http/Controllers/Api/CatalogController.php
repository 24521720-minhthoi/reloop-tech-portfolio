<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Listing;
use App\Models\ProductModel;
use App\Services\BuyerService;
use Illuminate\Http\JsonResponse;

class CatalogController extends Controller
{
    public function grading(): JsonResponse
    {
        return $this->successResponse(collect(\App\Models\GradingPolicy::definitions())->map(fn ($definition,$code) => ['code'=>$code,'label'=>$definition['grade_label_vn'],'description'=>$definition['appearance_criteria']])->values());
    }

    public function index(BuyerService $buyerService): JsonResponse
    {
        $listings = $buyerService->getMarketplaceListings();

        return $this->successResponse($listings->map(fn (Listing $listing) => $this->present($listing)));
    }

    public function show(string $listingId): JsonResponse
    {
        $listing = Listing::with(['deviceUnit.productModel.brand', 'deviceUnit.productModel.category', 'passportVersion'])
            ->whereIn('status', ['ACTIVE', 'RESERVED'])->findOrFail($listingId);

        return $this->successResponse($this->present($listing));
    }

    public function models(): JsonResponse
    {
        return $this->successResponse(ProductModel::orderBy('model_name')->get(['model_id', 'model_name']));
    }

    public function present(Listing $listing): array
    {
        $model = $listing->deviceUnit?->productModel;
        $snapshot = $listing->passportVersion?->snapshot_data ?? [];
        $primary = $listing->image_url ?? $snapshot['image_url'] ?? null;
        $gallery = collect([$primary, ...(is_array($snapshot['gallery_urls'] ?? null) ? $snapshot['gallery_urls'] : [])])
            ->filter(fn ($url) => is_string($url) && preg_match('~^(https?://|/(?:images|storage/product-photos)/)~i', $url))
            ->unique()->values()->all();

        return [
            'listing_id' => $listing->listing_id,
            'title' => $listing->title,
            'price' => $listing->price,
            'status' => $listing->status,
            'grade_code' => $listing->grade_code,
            'grade_label_vn' => $listing->grade_label_vn,
            'image_url' => $listing->image_url ?? $listing->passportVersion?->snapshot_data['image_url'] ?? null,
            'gallery_urls' => $gallery,
            'description' => $listing->description,
            'is_demo' => (bool) ($listing->passportVersion?->snapshot_data['is_demo'] ?? false),
            'source_condition' => $listing->passportVersion?->snapshot_data['condition_label_source'] ?? null,
            'source_specs' => $listing->passportVersion?->snapshot_data['source_specs'] ?? [],
            'model_id' => $model?->model_id,
            'specs' => collect($listing->passportVersion?->snapshot_data['specs'] ?? [])->only(['ram_gb','storage_gb','color'])->all(),
            'accessories' => is_string($listing->passportVersion?->snapshot_data['accessories'] ?? null) ? $listing->passportVersion->snapshot_data['accessories'] : null,
            'device_passport_tab' => $listing->device_passport_tab,
            'device_unit' => ['product_model' => $model ? [
                'model_name' => $model->model_name,
                'brand' => ['name' => $model->brand?->name],
                'category' => ['name' => $model->category?->name],
            ] : null],
        ];
    }
}

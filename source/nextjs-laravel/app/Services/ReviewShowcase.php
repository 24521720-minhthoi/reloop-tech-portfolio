<?php

namespace App\Services;

class ReviewShowcase
{
    public function present(): array
    {
        if (!app()->environment('local') || !config('review_showcase.enabled')) return ['enabled'=>false,'reviews'=>[],'summary'=>null];
        $entries = collect(config('review_showcase.entries', []));
        $reviews = $entries->map(fn ($item) => [
            'review_id'=>'showcase-'.$item['id'],'rating'=>$item['rating'],'title'=>$item['title'],'body'=>$item['body'],
            'customer_name'=>$item['name'],'product_name'=>$item['product'],'created_at'=>$item['date'],
            'product_url'=>$item['search'] ? '/shop?q='.rawurlencode($item['search']) : '/trade-in',
            'verified_purchase'=>false,'origin'=>'PROJECT_FIXTURE',
        ])->values()->all();
        return ['enabled'=>true,'origin'=>'PROJECT_FIXTURE','reviews'=>$reviews,'summary'=>['total'=>count($reviews),'average'=>round((float)$entries->avg('rating'),2)]];
    }
}

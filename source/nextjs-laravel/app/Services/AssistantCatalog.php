<?php

namespace App\Services;

use App\Models\{Brand,Category,Listing};
use Illuminate\Support\Str;

class AssistantCatalog
{
    private const ALIASES = [
        'Apple'=>['apple','iphone','ipad','macbook','ios'],
        'Samsung'=>['samsung','sam sung','samsumg','galaxy'],
        'Xiaomi'=>['xiaomi','redmi','poco'], 'Oppo'=>['oppo'], 'Vivo'=>['vivo'],
        'Realme'=>['realme'], 'Huawei'=>['huawei'], 'Honor'=>['honor'],
        'Google'=>['google pixel','pixel'], 'OnePlus'=>['oneplus','one plus'],
        'Sony'=>['sony'], 'Canon'=>['canon'], 'Nikon'=>['nikon'],
        'Fujifilm'=>['fujifilm','fuji'], 'Lenovo'=>['lenovo','thinkpad'],
        'Dell'=>['dell'], 'HP'=>['hp'], 'Asus'=>['asus'], 'Acer'=>['acer'], 'MSI'=>['msi'],
    ];

    private function fold(string $text): string { return Str::lower(Str::ascii($text)); }
    private function compact(string $text): string { return preg_replace('/[^a-z0-9]/','',$this->fold($text)); }
    private function mentions(string $q,string $term): bool { return (bool)preg_match('/\b'.preg_quote($term,'/').'\b/',$q); }

    public function category(string $text): ?string
    {
        $q=$this->fold($text);
        return match(true) {
            (bool)preg_match('/\b(laptop|macbook|thinkpad|notebook|may tinh xach tay)\b/',$q)=>'laptop',
            (bool)preg_match('/\b(ipad|tablet|may tinh bang|galaxy tab)\b/',$q)=>'tablet',
            (bool)preg_match('/\b(watch|dong ho)\b/',$q)=>'watch',
            (bool)preg_match('/\b(camera|canon|nikon|may anh|fujifilm)\b/',$q)=>'camera',
            (bool)preg_match('/\b(dien thoai|iphone|smartphone|android|ios)\b|\b(?:galaxy\s*)?[samz]\s*\d{2,3}\b/',$q)=>'phone',
            default=>null,
        };
    }

    public function plan(string $question,array $previous=[]): array
    {
        $q=$this->fold($question);
        $aliases=self::ALIASES;
        foreach(Brand::pluck('name') as $name)$aliases[$name]=array_unique(array_merge($aliases[$name]??[],[$this->fold($name)]));
        $brands=[];$excluded=[];
        foreach($aliases as $brand=>$words)foreach($words as $word)if($this->mentions($q,$word)) {
            if(preg_match('/(?:khong (?:lay|chon|mua|thich|dung)|ngoai tru|tru|bo|khong phai)\s+(?:hang\s+)?'.preg_quote($word,'/').'\b/',$q))$excluded[]=$brand;
            else $brands[]=$brand;
        }
        $brands=array_values(array_diff(array_unique($brands),$excluded));$excluded=array_values(array_unique($excluded));
        if($this->mentions($q,'android'))$excluded[]='Apple';
        $category=$this->category($question);
        $models=[];
        foreach(['/\biphone\s*\d{1,2}(?:\s*(?:pro\s*max|pro|plus|mini))?\b/',
            '/\b(?:galaxy\s*)?(?:tab\s*[sa]\s*\d+(?:\s*(?:ultra|plus|fe))?|z\s*(?:fold|flip)\s*\d+|[sam]\s*\d{2,3}(?:\s*(?:ultra|plus|fe))?)\b/',
            '/\bipad(?:\s+(?:air|pro|mini))?(?:\s+\d+)?\b/',
            '/\bmacbook\s+(?:air|pro)(?:\s+m\d+)?\b/',
            '/\b(?:eos\s*[a-z]?\s*\d+[a-z]*|pixel\s*\d+(?:\s*pro)?|redmi\s*(?:note\s*)?\d+(?:\s*pro)?)\b/'] as $pattern) {
            preg_match_all($pattern,$q,$matches);
            foreach($matches[0] as $name)$models[]=$this->compact($name);
        }
        preg_match_all('/\b(\d+)\s*(gb|tb)\b/',$q,$storageMatches,PREG_SET_ORDER);
        $storage=[];foreach($storageMatches as $m)if((int)$m[1]>=32||$m[2]==='tb')$storage[]=(int)$m[1]*($m[2]==='tb'?1024:1);
        $price=[];
        if(preg_match('/(?:tu\s*)?(\d+(?:[.,]\d+)?)\s*(?:trieu|tr\b|cu\b)?\s*(?:den|toi|[-–])\s*(\d+(?:[.,]\d+)?)\s*(?:trieu|tr\b|cu\b)/u',$q,$m)) {
            $price=['min'=>(int)((float)str_replace(',','.',$m[1])*1000000),'max'=>(int)((float)str_replace(',','.',$m[2])*1000000)];
        }elseif(preg_match('/(\d+(?:[.,]\d+)?)\s*(?:trieu|tr\b|cu\b)/',$q,$m)||preg_match('/(\d{1,3}(?:[.,]\d{3}){2}|\d{7,9})\s*(?:vnd|dong|d\b)?/',$q,$m)) {
            $amount=strlen(preg_replace('/\D/','',$m[1]))>=7?(int)preg_replace('/\D/','',$m[1]):(int)((float)str_replace(',','.',$m[1])*1000000);
            $above=(bool)preg_match('/tren|tu\s+\d|it nhat|toi thieu/',$q);
            $price=[$above?'min':'max'=>$amount,'strict_min'=>$above&&str_contains($q,'tren'),'strict_max'=>!$above&&str_contains($q,'duoi')];
        }
        $follow=(bool)$previous&&(bool)preg_match('/^(con\b|vay\b|the\b|duoi\b|tren\b|tam\b|khoang\b|tu\s+\d|ban\s+\d+\s*gb|\d+\s*gb)|re hon|dat hon|may nay|chiec nay/',$q);
        $filters=$follow?$previous:[];
        // A new brand replaces the old model; a new department starts a fresh selection.
        if($category&&$category!==($filters['category']??null))$filters=[];
        if($brands){$filters['brands']=$brands;$filters['excluded_brands']=array_values(array_diff($filters['excluded_brands']??[],$brands));unset($filters['models']);}
        if($excluded){$filters['excluded_brands']=array_unique($excluded);$filters['brands']=array_values(array_diff($filters['brands']??[],$excluded));}
        if($category)$filters['category']=$category;
        if($models)$filters['models']=array_values(array_unique($models));
        if($storage)$filters['storage_gb']=max($storage);
        if($price){unset($filters['min'],$filters['max'],$filters['strict_min'],$filters['strict_max']);$filters=array_merge($filters,$price);}
        if(preg_match('/re nhat|gia re|re hon|thap nhat|tiet kiem/',$q))$filters['sort']='price_asc';
        elseif(preg_match('/dat nhat|cao nhat|dat hon/',$q))$filters['sort']='price_desc';
        $knowledge=(bool)preg_match('/cach |la gi|nhu the nao|kiem tra|chai pin|bao hanh|tra hang|hoan tien|khieu nai|thu mua|ban may cu|gia so bo|dang ky|dang nhap|samsung members/',$q);
        $shopping=(bool)preg_match('/goi y|tu van|chon may|chon dien thoai|ngan sach|so sanh|dang ban|gia ban|tim may|co ban|con hang|het hang|mua (?:may|dien thoai)|ban.*khong/',$q);
        $shop=$shopping||(!$knowledge&&($brands||$models||$category||($follow&&$filters)));
        return ['filters'=>$filters,'shop'=>$shop,'follow'=>$follow,'has_selection'=>(bool)($brands||$models||$category||$excluded||$price||$storage),
            'availability'=>(bool)preg_match('/co ban|con hang|het hang|dang ban|ban.*khong/',$q)];
    }

    public function search(array $filters,?string $contextId=null): array
    {
        $query=Listing::with(['deviceUnit.productModel.brand','deviceUnit.productModel.category','passportVersion'])->where('status','ACTIVE');
        if($contextId)$query=Listing::with(['deviceUnit.productModel.brand','deviceUnit.productModel.category','passportVersion'])->whereIn('status',['ACTIVE','RESERVED'])->whereKey($contextId);
        foreach(['brands','excluded_brands'] as $field)if(!empty($filters[$field])) {
            $ids=Brand::all()->filter(fn($b)=>in_array($this->fold($b->name),array_map(fn($v)=>$this->fold($v),$filters[$field]),true))->pluck('brand_id');
            $query->whereHas('deviceUnit.productModel',fn($q)=>$field==='brands'?$q->whereIn('brand_id',$ids):$q->whereNotIn('brand_id',$ids));
        }
        if(!empty($filters['category'])) {
            $ids=Category::all()->filter(fn($c)=>$this->category($c->name)===$filters['category'])->pluck('category_id');
            $query->whereHas('deviceUnit.productModel',fn($q)=>$q->whereIn('category_id',$ids));
        }
        if(isset($filters['min']))$query->where('price',empty($filters['strict_min'])?'>=':'>',$filters['min']);
        if(isset($filters['max']))$query->where('price',empty($filters['strict_max'])?'<=':'<',$filters['max']);
        if(!empty($filters['models']))$query->whereHas('deviceUnit.productModel',function($q)use($filters){$q->where(function($q)use($filters){foreach($filters['models'] as $name)$q->orWhereRaw("LOWER(REPLACE(REPLACE(model_name, ' ', ''), '-', '')) LIKE ?",['%'.$name.'%']);});});
        match($filters['sort']??'newest'){'price_asc'=>$query->orderBy('price'),'price_desc'=>$query->orderByDesc('price'),default=>$query->latest()};
        $count=0;$selected=[];$min=null;$max=null;
        foreach($query->orderBy('listing_id')->lazy(100) as $listing) {
            if(!empty($filters['storage_gb'])) {
                $spec=$listing->passportVersion?->snapshot_data['specs']??[];
                $actual=$spec['storage_gb']??null;
                if(!$actual&&preg_match_all('/\b(\d+)\s*(GB|TB)\b/i',$listing->title,$values,PREG_SET_ORDER))$actual=max(array_map(fn($v)=>(int)$v[1]*(strtolower($v[2])==='tb'?1024:1),$values));
                if((int)$actual!==$filters['storage_gb'])continue;
            }
            $count++;$min=$min===null?(int)$listing->price:min($min,(int)$listing->price);$max=$max===null?(int)$listing->price:max($max,(int)$listing->price);
            if(count($selected)<3)$selected[]=$listing;
        }
        $products=[];$sources=[];
        foreach($selected as $listing) {
            $model=$listing->deviceUnit?->productModel;
            $products[]=['id'=>$listing->listing_id,'title'=>$listing->title,'price'=>(int)$listing->price,'grade'=>$listing->grade_label_vn,'image_url'=>$listing->image_url,'url'=>'/products/'.$listing->listing_id,'status'=>$listing->status];
            $snapshot=$listing->passportVersion?->snapshot_data??[];
            $sources[]=['id'=>'listing-'.$listing->listing_id,'title'=>$listing->title,'text'=>json_encode(['title'=>$listing->title,'brand'=>$model?->brand?->name,'model'=>$model?->model_name,'category'=>$model?->category?->name,'price_vnd'=>(int)$listing->price,'grade'=>$listing->grade_label_vn,'status'=>$listing->status,'specs'=>$snapshot['specs']??[],'accessories'=>$snapshot['accessories']??'Chưa công bố','description'=>mb_substr($listing->description??'',0,800),'checklist'=>$listing->device_passport_tab['checklist']],JSON_UNESCAPED_UNICODE),'url'=>'/products/'.$listing->listing_id,'kind'=>'listing','version'=>$listing->passport_version_id];
        }
        return ['products'=>$products,'sources'=>$sources,'count'=>$count,'min_price'=>$min,'max_price'=>$max];
    }

    public function describe(array $filters): string
    {
        $category=['phone'=>'điện thoại','tablet'=>'máy tính bảng','laptop'=>'laptop','camera'=>'máy ảnh','watch'=>'đồng hồ'][$filters['category']??'']??'thiết bị';
        $label=$category.(!empty($filters['brands'])?' '.implode(' / ',$filters['brands']):'');
        if(!empty($filters['models']))$label.=' ('.implode(', ',$filters['models']).')';
        if(!empty($filters['storage_gb']))$label.=' '.$filters['storage_gb'].'GB';
        if(isset($filters['min']))$label.=' '.(!empty($filters['strict_min'])?'trên':'từ').' '.number_format($filters['min'],0,',','.').'đ';
        if(isset($filters['max']))$label.=' '.(!empty($filters['strict_max'])?'dưới':'tối đa').' '.number_format($filters['max'],0,',','.').'đ';
        if(!empty($filters['excluded_brands']))$label.=', loại trừ '.implode(', ',$filters['excluded_brands']);
        return $label;
    }
}

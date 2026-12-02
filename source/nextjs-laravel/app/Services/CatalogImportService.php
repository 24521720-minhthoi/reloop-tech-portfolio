<?php

namespace App\Services;

use App\Models\{Brand, Category, CatalogImport, CatalogImportRow, CatalogSourceOffer, CustodyRecord, DevicePassport, DeviceUnit, LifecycleCycle, Listing, PassportVersion, ProductModel};
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

class CatalogImportService
{
    public function __construct(private CatalogCsvNormalizer $normalizer) {}

    public function preview(string $bytes, string $name, string $actor): CatalogImport
    {
        $sha = hash('sha256',$bytes);
        if ($existing = CatalogImport::where('sha256',$sha)->first()) return $existing;
        $rows = $this->normalizer->read($bytes);
        if (!Storage::disk('local')->put('catalog-imports/'.$sha.'.csv',$bytes)) throw new \RuntimeException('Không lưu được bản CSV nguồn.');
        return DB::transaction(function () use ($sha,$name,$actor,$rows) {
            $batch = CatalogImport::firstOrCreate(['sha256'=>$sha], ['file_name'=>mb_substr(basename($name),0,240),'created_by'=>$actor,'status'=>'PREVIEW','summary'=>[]]);
            if ($batch->rows()->exists()) return $batch;
            $counts = array_fill_keys(['READY','REVIEW','INVALID'],0); $warnings = 0;
            foreach ($rows as $row) {
                $batch->rows()->create($row); $counts[$row['status']]++; $warnings += count($row['issues']);
            }
            $batch->update(['summary'=>['total'=>count($rows),'ready'=>$counts['READY'],'review'=>$counts['REVIEW'],'invalid'=>$counts['INVALID'],'warnings'=>$warnings]]);
            return $batch;
        },3);
    }

    public function commit(string $id, string $sha): CatalogImport
    {
        return DB::transaction(function () use ($id,$sha) {
            $batch = CatalogImport::lockForUpdate()->findOrFail($id);
            if (!hash_equals($batch->sha256,$sha)) throw ValidationException::withMessages(['sha256'=>'File xem trước không còn khớp. Hãy tải lại trang.']);
            if ($batch->status==='COMMITTED') return $batch;
            if (!$batch->rows()->whereIn('status',['READY','REVIEW'])->exists()) throw ValidationException::withMessages(['file'=>'Không có dòng đủ điều kiện tiếp nhận.']);
            $created = 0; $updated = 0; $older = 0;
            foreach ($batch->rows()->whereIn('status',['READY','REVIEW'])->orderBy('source_key')->get() as $row) {
                $data = $row->normalized_data;
                $offer = CatalogSourceOffer::where('source_key',$row->source_key)->lockForUpdate()->first();
                if ($offer && strtotime($offer->payload['crawled_at'])>strtotime($data['crawled_at'])) {
                    $row->update(['offer_id'=>$offer->id]); $older++; continue;
                }
                $modelId = null;
                if ($row->status==='READY') {
                    $category = Category::firstOrCreate(['name'=>$data['category']],['parent_category_id'=>null]);
                    $brand = Brand::firstOrCreate(['name'=>$data['brand']]);
                    $modelId = ProductModel::firstOrCreate(['model_name'=>$data['model_name'],'category_id'=>$category->category_id,'brand_id'=>$brand->brand_id])->model_id;
                }
                $values = ['title'=>$data['title'],'brand'=>$data['brand'],'category'=>$data['category'],'availability'=>$data['availability_source'],
                    'needs_review'=>$row->status==='REVIEW','model_id'=>$modelId,'ram_gb'=>$data['ram_gb'],'storage_gb'=>$data['storage_gb'],'payload'=>$data,'issues'=>$row->issues];
                if ($offer) { $offer->update($values); $updated++; }
                else { $offer = CatalogSourceOffer::create(['source_key'=>$row->source_key]+$values); $created++; }
                $row->update(['offer_id'=>$offer->id]);
                // Existing listings/passport snapshots are intentionally never rewritten on reimport.
            }
            $batch->update(['status'=>'COMMITTED','committed_at'=>now(),'summary'=>array_merge($batch->summary,['created'=>$created,'updated'=>$updated,'older_skipped'=>$older])]);
            return $batch;
        },3);
    }

    public function demos(string $id, ?array $offerIds, string $actor): array
    {
        if (!app()->environment(['local','testing'])) throw ValidationException::withMessages(['demo'=>'Chỉ tạo sản phẩm demo ở môi trường local/testing.']);
        return DB::transaction(function () use ($id,$offerIds,$actor) {
            $batch = CatalogImport::lockForUpdate()->findOrFail($id);
            if ($batch->status!=='COMMITTED') throw ValidationException::withMessages(['demo'=>'Cần nhập catalog trước khi tạo mẫu demo.']);
            $ids = $batch->rows()->where('status','READY')->whereNotNull('offer_id')->pluck('offer_id')->all();
            if ($offerIds!==null) $ids = array_values(array_intersect($ids,$offerIds));
            $created = []; $skipped = 0;
            foreach (CatalogSourceOffer::whereIn('id',$ids)->orderBy('id')->lockForUpdate()->get() as $offer) {
                if ($offer->needs_review || !$offer->model_id || $offer->availability!=='IN_STOCK' || $offer->demo_listing_id) { $skipped++; continue; }
                $data = $offer->payload;
                $device = DeviceUnit::create(['model_id'=>$offer->model_id,'ownership_status'=>'COMPANY','physical_status'=>'IN_STOCK']);
                $cycle = LifecycleCycle::create(['device_unit_id'=>$device->device_unit_id,'cycle_number'=>1,'current_stage'=>'IN_STOCK']);
                CustodyRecord::create(['device_unit_id'=>$device->device_unit_id,'holder_type'=>'WAREHOUSE','holder_id'=>$actor,'status'=>'IN_CUSTODY']);
                $passport = DevicePassport::create(['device_unit_id'=>$device->device_unit_id,'current_version'=>1,'status'=>'DRAFT']);
                $version = PassportVersion::create(['passport_id'=>$passport->passport_id,'lifecycle_cycle_id'=>$cycle->cycle_id,'version_number'=>1,'status'=>'ACTIVE','snapshot_data'=>[
                    'origin'=>'CRAWL_DEMO','is_demo'=>true,'source_offer_id'=>$offer->id,
                    'source_site'=>$data['source_site'],'source_url'=>$data['source_url'],'crawled_at'=>$data['crawled_at'],
                    'condition_label_source'=>$data['condition_label_source'],'image_url'=>$data['image_url'],'gallery_urls'=>$data['gallery_urls_json'],
                    'source_specs'=>$data['specs_json'],'grade_code'=>\App\Models\GradingPolicy::fromSourceCondition($data['condition_label_source']) ?? 'UNKNOWN','grading_basis'=>'SOURCE_APPEARANCE','verified_at'=>null,
                    'specs'=>['ram_gb'=>$data['ram_gb']===null?null:(float)$data['ram_gb'],'storage_gb'=>$data['storage_gb']===null?null:(float)$data['storage_gb'],'color'=>$data['color']?:null],
                    'checklist'=>[['component_name'=>'Chức năng & linh kiện','status'=>'UNKNOWN','pass_status'=>null,'is_original'=>null,'note'=>'Chưa công bố kết quả kiểm tra chi tiết của chiếc máy.']],
                ]]);
                $listing = Listing::create(['device_unit_id'=>$device->device_unit_id,'passport_version_id'=>$version->version_id,
                    'title'=>$data['title'],'price'=>$data['price_vnd'],'status'=>'ACTIVE','image_url'=>$data['image_url'],
                    'description'=>$data['description_text']?:'Xem thông số kỹ thuật và tình trạng sản phẩm bên dưới. Liên hệ ReLoop để được tư vấn thêm.']);
                $offer->update(['demo_listing_id'=>$listing->listing_id]); $created[] = $listing->listing_id;
            }
            return ['created'=>count($created),'skipped'=>$skipped,'listing_ids'=>$created];
        },3);
    }
}

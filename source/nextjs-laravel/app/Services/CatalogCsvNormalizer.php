<?php

namespace App\Services;

use Illuminate\Validation\ValidationException;

class CatalogCsvNormalizer
{
    public const HEADERS = ['source_site','source_product_id','source_variant_id','source_url','crawled_at','title','category','brand','model_name','ram_gb','storage_gb','color','condition_label_source','price_vnd','original_price_vnd','availability_source','image_url','gallery_urls_json','description_text','specs_json','warranty_text_source','accessories_text_source','defects_text_source','battery_health_percent_source','product_weight_g','product_dimensions_mm_json','data_origin','import_status'];

    public function read(string $bytes): array
    {
        if (strlen($bytes) > 8 * 1024 * 1024 || !mb_check_encoding($bytes, 'UTF-8')) {
            throw ValidationException::withMessages(['file' => 'CSV phải là UTF-8 và không quá 8 MB.']);
        }
        $handle = fopen('php://temp', 'r+');
        fwrite($handle, preg_replace('/^\xEF\xBB\xBF/', '', $bytes)); rewind($handle);
        try {
            if (fgetcsv($handle, 0, ',', '"', '') !== self::HEADERS) {
                throw ValidationException::withMessages(['file' => 'Header phải đúng 28 cột và thứ tự template ReLoop.']);
            }
            $result = []; $seen = []; $number = 1;
            while (($cells = fgetcsv($handle, 0, ',', '"', '')) !== false) {
                if ($cells === [null]) continue;
                if (++$number > 2001) throw ValidationException::withMessages(['file' => 'Mỗi lô tối đa 2.000 bản ghi.']);
                $raw = count($cells) === count(self::HEADERS) ? array_combine(self::HEADERS, $cells) : ['cells' => $cells];
                if (isset($raw['cells'])) {
                    $result[] = ['row_number' => $number, 'raw_data' => $raw, 'normalized_data' => [], 'source_key' => null, 'status' => 'INVALID', 'issues' => [['code'=>'COLUMN_COUNT','message'=>'Dòng không đủ hoặc thừa 28 cột.']]];
                    continue;
                }
                $normalized = $this->normalize($raw);
                if (isset($seen[$normalized['source_key']])) {
                    $normalized['status'] = 'INVALID';
                    $normalized['issues'][] = ['code'=>'DUPLICATE_KEY','message'=>'Trùng khóa nguồn trong cùng file.'];
                }
                $seen[$normalized['source_key']] = true;
                $result[] = ['row_number'=>$number,'raw_data'=>$raw] + $normalized;
            }
            if (!$result) throw ValidationException::withMessages(['file'=>'CSV chưa có bản ghi sản phẩm.']);
            return $result;
        } finally { fclose($handle); }
    }

    public function normalize(array $raw): array
    {
        $data = array_map(fn ($v) => trim((string)$v), $raw); $issues = []; $invalid = false; $review = false;
        $warn = function (string $code, string $message, string $kind = 'warning') use (&$issues, &$invalid, &$review) {
            $issues[] = compact('code','message','kind');
            if ($kind === 'error') $invalid = true;
            if ($kind === 'review') $review = true;
        };
        foreach (['source_site','source_product_id','source_url','crawled_at','title','category','brand','model_name','price_vnd','image_url','data_origin','import_status'] as $field) {
            if ($data[$field] === '') $warn('REQUIRED', "Thiếu {$field}.", 'error');
        }
        foreach (['title'=>240,'brand'=>100,'model_name'=>200,'source_site'=>100,'source_product_id'=>500,'source_variant_id'=>500,'color'=>100] as $field=>$limit) {
            if (mb_strlen($data[$field])>$limit) $warn('TEXT_LENGTH', "{$field} quá dài.", 'error');
        }
        foreach (['source_url','image_url'] as $field) {
            if (!$this->safeUrl($data[$field])) $warn('URL', "{$field} phải là URL HTTPS công khai.", 'error');
        }
        if (!in_array($data['category'], ['Điện thoại','Laptop','Máy tính bảng','Máy ảnh'], true)) $warn('CATEGORY','Danh mục không được hỗ trợ.','error');
        if (!in_array($data['availability_source'], ['IN_STOCK','OUT_OF_STOCK','PREORDER','UNKNOWN'], true)) $warn('AVAILABILITY','Trạng thái nguồn không hợp lệ.','error');
        if ($data['data_origin']!=='CRAWLED' || $data['import_status']!=='STAGED') $warn('ORIGIN','CSV phải có metadata CRAWLED/STAGED.','error');
        if (!preg_match('/^\d{4}-\d{2}-\d{2}T.+(?:Z|[+-]\d{2}:\d{2})$/', $data['crawled_at']) || strtotime($data['crawled_at']) === false) $warn('TIMESTAMP','Thời gian phải là ISO 8601 có múi giờ.','error');
        foreach (['price_vnd','original_price_vnd'] as $field) {
            if ($data[$field]!=='' && (!preg_match('/^[1-9]\d{0,11}$/D',$data[$field]))) $warn('PRICE', "{$field} phải là số nguyên VND dương, tối đa 12 chữ số.", 'error');
        }
        if ($data['original_price_vnd']!=='' && (float)$data['price_vnd']>(float)$data['original_price_vnd']) $warn('PRICE_ORDER','Giá bán lớn hơn giá gốc.','error');
        foreach (['ram_gb','storage_gb','product_weight_g','battery_health_percent_source'] as $field) {
            if ($data[$field]!=='' && (!preg_match('/^\d{1,8}(?:\.\d{1,4})?$/D',$data[$field]) || (float)$data[$field]<=0 || ($field==='battery_health_percent_source' && (float)$data[$field]>100))) $warn('NUMBER', "{$field} không hợp lệ.", 'error');
            $data[$field] = $data[$field] === '' ? null : $data[$field];
        }
        foreach (['gallery_urls_json'=>'array','specs_json'=>'object','product_dimensions_mm_json'=>'object'] as $field=>$kind) {
            $decoded = json_decode($data[$field] ?: ($kind==='array'?'[]':'{}'));
            if (json_last_error()!==JSON_ERROR_NONE || ($kind==='array' ? !is_array($decoded) : !is_object($decoded))) {
                $warn('JSON', "{$field} sai kiểu JSON.", 'error'); $data[$field] = [];
            } else { $data[$field] = json_decode(json_encode($decoded), true); }
        }
        foreach ($data['gallery_urls_json'] as $url) if (!is_string($url) || !$this->safeUrl($url)) $warn('GALLERY_URL','Ảnh gallery phải là URL HTTPS công khai.','error');
        if (count($data['gallery_urls_json'])>30) $warn('GALLERY_LIMIT','Tối đa 30 ảnh một sản phẩm.','error');
        if (!in_array($data['image_url'],$data['gallery_urls_json'],true)) $warn('PRIMARY_IMAGE','Gallery phải chứa ảnh chính.','error');
        foreach (['title','description_text'] as $field) if (preg_match('/<\s*(?:script|iframe|object)\b/i',$data[$field])) $warn('UNSAFE_HTML','Nội dung chứa thẻ không an toàn.','error');
        $data['description_text'] = trim(strip_tags($data['description_text']));
        $clean = [];
        foreach (preg_split('/\R+/u', $data['description_text']) as $paragraph) {
            if (preg_match('/tham khảo thêm|khám phá thêm|hãy cân nhắc|cân nhắc phiên bản|dưới đây.{0,15}giá|hàng đầu thế giới|vẫn đảm bảo hiệu suất|bảo hành|đổi mới|đổi trả|cellphones|mua ngay|trả góp/iu', $paragraph)
                || (preg_match('/trầy|xước|cấn/iu',$data['condition_label_source']) && preg_match('/cũ đẹp/iu',$paragraph))) {
                $warn('DESCRIPTION_FILTERED','Đã loại đoạn quảng cáo, gợi ý biến thể khác hoặc tình trạng không khớp.');
            } elseif ($paragraph!=='') $clean[] = $paragraph;
        }
        $data['description_text'] = implode("\n",$clean);
        if (!$clean) $warn('DESCRIPTION_EMPTY','Chưa có mô tả phù hợp; dùng bảng cấu hình, không suy đoán.');
        if (preg_match('/Zenbook.*ROG|ROG.*Zenbook/iu',$data['title'])) $warn('MODEL_CONFLICT','Tên nguồn ghép Zenbook/ROG; cần kiểm tra model trước khi xuất bản.','review');
        $screen = $data['specs_json']['Kích thước màn hình'] ?? '';
        if (preg_match('/Matepad.*11[.,]5/iu',$data['title']) && preg_match('/^11\s+inch/i', (string)$screen)) $warn('SCREEN_CONFLICT','Màn hình tên 11.5 inch khác bảng thông số 11 inch.','review');
        if ($data['category']==='Laptop' && $data['storage_gb']===null) $warn('STORAGE_UNRESOLVED','Laptop chưa xác định dung lượng SSD.','review');
        if ($data['storage_gb']!==null && fmod((float)$data['storage_gb'],1)!==0.0) $warn('FRACTIONAL_CAPACITY','Giữ dung lượng thập phân chính xác trong catalog nguồn.');
        $variant = $data['source_variant_id'] ?: json_encode([$data['ram_gb'],$data['storage_gb'],mb_strtolower($data['color']),mb_strtolower($data['condition_label_source'])], JSON_UNESCAPED_UNICODE);
        $key = hash('sha256', json_encode([mb_strtolower($data['source_site']),$data['source_product_id'],$variant], JSON_UNESCAPED_UNICODE));
        return ['source_key'=>$key,'normalized_data'=>$data,'status'=>$invalid?'INVALID':($review?'REVIEW':'READY'),'issues'=>$issues];
    }

    private function safeUrl(string $url): bool
    {
        if (!filter_var($url,FILTER_VALIDATE_URL) || parse_url($url,PHP_URL_SCHEME)!=='https' || parse_url($url,PHP_URL_USER)!==null || parse_url($url,PHP_URL_PASS)!==null) return false;
        $host = strtolower(parse_url($url,PHP_URL_HOST) ?? '');
        return str_contains($host,'.') && $host!=='localhost' && !str_ends_with($host,'.local') && (!filter_var($host,FILTER_VALIDATE_IP) || filter_var($host,FILTER_VALIDATE_IP,FILTER_FLAG_NO_PRIV_RANGE|FILTER_FLAG_NO_RES_RANGE));
    }
}

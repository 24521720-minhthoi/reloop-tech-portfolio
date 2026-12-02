<?php

namespace App\Services;

use Illuminate\Support\Facades\{Cache, Http, Log};
use Illuminate\Validation\ValidationException;

/** Only GHN staging is reachable, including label printing. No host comes from .env or a request. */
class GhnStagingGateway
{
    public const HOST = 'https://dev-online-gateway.ghn.vn';
    public const BASE = self::HOST.'/shiip/public-api';
    private const OPERATIONS = [
        'GET /v2/shop/all', 'GET /v3/master-data/province/all', 'GET /v3/master-data/ward/all-by-province-id',
        'POST /v2/shipping-order/preview', 'POST /v2/shipping-order/create',
        'GET /v2/shipping-order/detail', 'GET /v2/shipping-order/detail-by-client-code',
        'POST /v2/switch-status/cancel', 'POST /v2/switch-status/return', 'POST /v2/a5/gen-token',
    ];

    public function ready(): bool
    {
        return app()->environment(['local', 'testing']) && filled(config('shipping.ghn_token'))
            && preg_match('/^[1-9][0-9]{0,11}$/', (string)config('shipping.ghn_shop_id')) === 1;
    }

    public function context(): string
    {
        return hash('sha256', (string)config('shipping.ghn_shop_id').'|'.(string)config('shipping.ghn_token').'|'.json_encode(config('shipping.origin')));
    }

    public function request(string $method, string $path, array $data = []): array
    {
        abort_unless($this->ready(), 422, 'Chưa cấu hình GHN staging. Điền GHN_STAGING_TOKEN và GHN_STAGING_SHOP_ID trong .env.');
        abort_unless(in_array($method.' '.$path, self::OPERATIONS, true), 422, 'Thao tác GHN staging không được hỗ trợ.');
        try {
            $response = Http::acceptJson()->withoutRedirecting()->connectTimeout(4)->timeout(15)
                ->withHeaders(['Token' => config('shipping.ghn_token'), 'ShopId' => (string)config('shipping.ghn_shop_id')])
                ->send($method, self::BASE.$path, $method === 'GET' ? ['query' => $data] : ['json' => $data]);
            if (!$response->successful() || $response->json('code') !== 200 || !is_array($response->json('data'))) {
                Log::warning('GHN staging request rejected', ['operation' => $path, 'status' => $response->status()]);
                $message=match($response->json('code_message')){
                    'FROM_ADDRESS_CONVERT_FAIL'=>'GHN staging chưa nhận diện được địa chỉ kho gửi. Kiểm tra địa chỉ kho hoặc nhóm RELOOP_SHIPPING_ORIGIN_* trong .env.',
                    'TO_ADDRESS_CONVERT_FAIL'=>'GHN staging chưa nhận diện được địa chỉ người nhận. Chọn lại tỉnh/thành và phường/xã từ danh mục GHN.',
                    'CLIENT_NOT_OWNER_OF_SHOP'=>'Token GHN staging không có quyền với Shop ID này. Chọn đúng kho thuộc tài khoản thử nghiệm.',
                    'ROUTE_NOT_FOUND_SERVICE','SERVICE_NOT_FOUND_CONFIG_FEE'=>'GHN staging chưa có dịch vụ cho tuyến này. Kiểm tra kho gửi và địa chỉ nhận thử nghiệm.',
                    default=>$response->status()===401?'GHN staging không chấp nhận token. Kiểm tra token đúng môi trường thử nghiệm và giới hạn IP.':'GHN staging chưa chấp nhận yêu cầu. Kiểm tra token staging, Shop ID, địa chỉ và dịch vụ của kho. Không tự tạo lại nếu chưa xác định kết quả lần trước.',
                };
                throw ValidationException::withMessages(['shipping' => [$message]]);
            }
            return $response->json('data');
        } catch (ValidationException $exception) {
            throw $exception;
        } catch (\Throwable $exception) {
            // Never log response bodies, recipient data, request headers or the API token.
            Log::warning('GHN staging unavailable', ['operation' => $path, 'exception_class' => get_class($exception)]);
            throw ValidationException::withMessages(['shipping' => ['Chưa nhận được phản hồi chắc chắn từ GHN staging. Hãy thử đồng bộ trước khi thực hiện lại thao tác tạo hoặc hủy vận đơn.']]);
        }
    }

    public function shop(bool $refresh = false): array
    {
        $key = 'ghn-staging:shop:'.$this->context();
        if ($refresh) Cache::forget($key);
        return Cache::remember($key, 300, function () {
            // Paginate: a token may belong to more than one shop.
            $offset = 0;
            for ($page = 0; $page < 20; $page++) {
                $data = $this->request('GET', '/v2/shop/all', ['offset' => $offset, 'limit' => 100]);
                foreach ($data['shops'] ?? [] as $shop) {
                    if ((string)($shop['_id'] ?? '') === (string)config('shipping.ghn_shop_id') && (int)($shop['status'] ?? 0) === 1) {
                        return ['shop_id' => (int)$shop['_id'], 'name' => $shop['name'] ?? '', 'phone' => $shop['phone'] ?? '',
                            'address' => !empty($shop['is_new_address']) ? ($shop['address_v2'] ?? '') : ($shop['address'] ?? ''),
                            'is_new_address' => (bool)($shop['is_new_address'] ?? false), 'province_id' => (int)($shop['province_id_v2'] ?? 0), 'ward_id' => (int)($shop['ward_id_v2'] ?? 0)];
                    }
                }
                $next = (int)($data['last_offset'] ?? 0);
                if (empty($data['shops']) || $next <= $offset) break;
                $offset = $next;
            }
            throw ValidationException::withMessages(['shipping' => ['Không tìm thấy kho GHN staging đang hoạt động thuộc token này. Kiểm tra lại Shop ID và quyền của tài khoản.']]);
        });
    }

    public function origin(): array
    {
        $shop=$this->shop();$configured=config('shipping.origin');
        if(filled($configured['province']??null)&&filled($configured['ward']??null)&&filled($configured['address']??null)){
            $province=collect($this->addresses())->firstWhere('name',$configured['province']);
            $ward=$province?collect($this->addresses($province['id']))->firstWhere('name',$configured['ward']):null;
            if(!$province||!$ward)throw ValidationException::withMessages(['shipping'=>['Tỉnh/thành hoặc phường/xã kho thử nghiệm chưa đúng danh mục GHN mới. Kiểm tra RELOOP_SHIPPING_ORIGIN_PROVINCE và RELOOP_SHIPPING_ORIGIN_WARD.']]);
            return ['shop_id'=>$shop['shop_id'],'name'=>$configured['name']?:$shop['name'],'phone'=>$configured['phone']?:$shop['phone'],'address'=>$configured['address'],'province'=>$province['name'],'ward'=>$ward['name'],'is_new_address'=>true];
        }
        if(empty($shop['address']))throw ValidationException::withMessages(['shipping'=>['Kho GHN staging chưa có địa chỉ gửi hàng. Điền RELOOP_SHIPPING_ORIGIN_PROVINCE, RELOOP_SHIPPING_ORIGIN_WARD và RELOOP_SHIPPING_ORIGIN_ADDRESS trong .env.']]);
        if($shop['is_new_address']){
            $province=collect($this->addresses())->firstWhere('id',$shop['province_id']);$ward=$province?collect($this->addresses($province['id']))->firstWhere('id',$shop['ward_id']):null;
            if(!$province||!$ward)throw ValidationException::withMessages(['shipping'=>['Địa chỉ mới của kho GHN staging chưa đầy đủ. Cập nhật kho hoặc cấu hình nơi gửi trong .env.']]);
            return $shop+['province'=>$province['name'],'ward'=>$ward['name']];
        }
        return $shop;
    }

    public function addresses(?int $provinceId = null): array
    {
        abort_unless($this->ready(), 422, 'Chưa cấu hình tài khoản GHN staging.');
        return Cache::remember('ghn-staging:address:'.$this->context().':'.($provinceId ?? 'all'), 21600, function () use ($provinceId) {
            $path = $provinceId ? '/v3/master-data/ward/all-by-province-id' : '/v3/master-data/province/all';
            $data = $this->request('GET', $path, ['offset' => 0, 'limit' => 200] + ($provinceId ? ['province_id' => $provinceId] : []));
            return collect($data)->filter(fn ($row) => is_array($row) && isset($row['_id'], $row['name']) && (int)($row['status'] ?? 1) === 1)
                ->map(fn ($row) => ['id' => (int)$row['_id'], 'name' => $row['name']])->sortBy('name')->values()->all();
        });
    }

    public function validateAddress(array $address): void
    {
        $province = collect($this->addresses())->firstWhere('id', (int)($address['province_id'] ?? 0));
        $ward = $province ? collect($this->addresses($province['id']))->firstWhere('id', (int)($address['ward_id'] ?? 0)) : null;
        if (!$province || !$ward || $province['name'] !== ($address['province'] ?? '') || $ward['name'] !== ($address['ward'] ?? '')) {
            throw ValidationException::withMessages(['shipping_address' => ['Chọn đúng tỉnh/thành và phường/xã từ danh mục GHN để tính phí.']]);
        }
    }

    public function payload(array $address, array $parcel, array $items, int $value, int $cod = 0, ?string $reference = null, ?array $origin = null): array
    {
        abort_if($parcel['weight_g'] >= 20000, 422, 'GHN staging hiện hỗ trợ một kiện dưới 20 kg. Tách giỏ hàng để tiếp tục.');
        $origin??=$this->origin();$sender=[];
        if(!empty($origin['is_new_address'])){
            foreach(['from','return'] as $prefix)foreach(['name','phone','address','province','ward'] as $key)$sender[$prefix.'_'.$key.(in_array($key,['province','ward'])?'_name':'')]=$origin[$key];
            $sender['is_new_from_address']=true;$sender['is_new_return_address']=true;
        }
        return array_filter($sender+[
            'to_name' => $address['name'], 'to_phone' => $address['phone'],
            'to_address' => implode(', ', [$address['address'], $address['ward'], $address['province']]),
            'to_province_name' => $address['province'], 'to_ward_name' => $address['ward'], 'is_new_to_address' => true,
            // B2C uses the verified warehouse; the C2B service supplies its validated customer sender snapshot.
            'weight' => (int)$parcel['weight_g'], 'length' => (int)$parcel['length_cm'],
            'width' => (int)$parcel['width_cm'], 'height' => (int)$parcel['height_cm'],
            'service_type_id' => 2, 'payment_type_id' => 1, 'cod_amount' => $cod,
            'insurance_value' => min(5000000, $value), 'order_value' => $value,
            'required_note' => 'CHOXEMHANGKHONGTHU', 'client_order_code' => $reference,
            'note' => 'RELOOP DO AN - CHI GHN STAGING - KHONG GIAO HANG THAT', 'items' => $items,
        ], fn ($value) => $value !== null);
    }

    public function labelUrl(string $code): string
    {
        $data = $this->request('POST', '/v2/a5/gen-token', ['order_codes' => [$code]]);
        abort_unless(is_string($data['token'] ?? null) && preg_match('/^[a-zA-Z0-9-]{10,200}$/', $data['token']), 422, 'Chưa nhận được token in hợp lệ từ GHN staging.');
        return self::HOST.'/a5/public-api/printA5?token='.rawurlencode($data['token']);
    }
}

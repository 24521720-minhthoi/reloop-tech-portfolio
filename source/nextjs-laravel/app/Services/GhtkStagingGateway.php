<?php

namespace App\Services;

use Illuminate\Support\Facades\{Http,Log};
use Illuminate\Validation\ValidationException;

class GhtkStagingGateway
{
    public const BASE='https://services-staging.ghtklab.com';

    public function origin(string $mode):array
    {
        if($mode==='demo')return ['name'=>'Kho ReLoop mô phỏng','phone'=>'0900000000','province'=>'Hà Nội','ward'=>'Phường Ba Đình','address'=>'Địa chỉ mô phỏng — không lấy hàng thật'];
        return config('shipping.origin');
    }

    public function ready(string $mode):bool
    {
        if(!app()->environment(['local','testing']))return false;
        if($mode==='demo')return true;
        return $mode==='ghtk_staging'&&filled(config('shipping.ghtk_token'))&&filled(config('shipping.ghtk_partner'))&&collect(config('shipping.origin'))->every(fn($v)=>filled($v));
    }

    public function request(string $method,string $path,array $data=[]):array
    {
        abort_unless($this->ready('ghtk_staging'),422,'Chưa đủ cấu hình GHTK staging hoặc môi trường không cho phép thử nghiệm.');
        try {
            $r=Http::acceptJson()->withoutRedirecting()->connectTimeout(4)->timeout(15)->withHeaders(['Token'=>config('shipping.ghtk_token'),'X-Client-Source'=>config('shipping.ghtk_partner')])->send($method,self::BASE.$path,$method==='GET'?['query'=>$data]:['json'=>$data]);
            if(!$r->successful()||$r->json('success')!==true) {
                Log::warning('GHTK staging request failed',['status'=>$r->status(),'operation'=>explode('/',$path)[3]??'check']);
                throw ValidationException::withMessages(['shipping'=>['GHTK staging chưa chấp nhận yêu cầu. Kiểm tra token/quyền, địa chỉ và cấu hình tài khoản thử nghiệm. Không tự gửi lại khi chưa tra mã tham chiếu.']]);
            }
            return $r->json();
        }catch(ValidationException $e){throw $e;}catch(\Throwable $e){
            Log::warning('GHTK staging connection unavailable',['exception_class'=>get_class($e)]);
            throw ValidationException::withMessages(['shipping'=>['Không nhận được phản hồi chắc chắn từ GHTK staging. Với thao tác tạo vận đơn, cần đồng bộ theo mã tham chiếu trước khi thử lại.']]);
        }
    }

    public function quote(string $mode,array $address,array $parcel,int $value):array
    {
        abort_unless($this->ready($mode),422,'Chưa cấu hình kết nối vận chuyển thử nghiệm.');
        if($mode==='demo') {
            // Transparent local fixture, not a carrier's tariff or delivery promise.
            $base=25000;$weight=max(0,(int)ceil(($parcel['weight_g']-500)/500))*5000;
            return ['fee'=>$base+$weight,'base_fee'=>$base,'weight_fee'=>$weight,'insurance_fee'=>0,'extra_fee'=>0,'estimate'=>'Mô phỏng; không có thời gian giao thực tế'];
        }
        $o=$this->origin($mode);
        $r=$this->request('GET','/services/shipment/fee',['pick_province'=>$o['province'],'pick_ward'=>$o['ward'],'pick_address'=>$o['address'],'province'=>$address['province'],'ward'=>$address['ward'],'address'=>$address['address'],'weight'=>$parcel['weight_g'],'value'=>$value,'transport'=>'road']);
        abort_unless($r['fee']['delivery']??false,422,'GHTK staging chưa hỗ trợ địa chỉ này. Hãy kiểm tra lại tỉnh/thành và phường/xã.');
        $f=$r['fee'];$base=(int)($f['fee']??-1);$insurance=(int)($f['insurance_fee']??0);$extra=collect($f['extFees']??[])->sum('amount');
        abort_if($base<0||$insurance<0||$extra<0||$base+$insurance+$extra>10000000,422,'Báo phí thử nghiệm không hợp lệ.');
        // extFees is descriptive; do not add it again to the carrier's quoted fee.
        return ['fee'=>$base+$insurance,'base_fee'=>$base,'insurance_fee'=>$insurance,'extra_fee'=>0,'surcharges'=>$f['extFees']??[],'estimate'=>'Theo dịch vụ staging; không phải cam kết giao hàng thật'];
    }

    public function create(array $payload):array{return $this->request('POST','/services/shipment/order',$payload);}
    public function track(string $code):array{return $this->request('GET','/services/shipment/v2/'.rawurlencode($code))['order']??[];}
    public function cancel(string $code):void{$this->request('POST','/services/shipment/cancel/'.rawurlencode($code));}

    public function label(string $code):string
    {
        abort_unless($this->ready('ghtk_staging'),422);
        try {
            $r=Http::withoutRedirecting()->connectTimeout(4)->timeout(15)->withHeaders(['Token'=>config('shipping.ghtk_token'),'X-Client-Source'=>config('shipping.ghtk_partner')])->get(self::BASE.'/services/label/'.rawurlencode($code),['original'=>'portrait','page_size'=>'A6']);
            abort_unless($r->successful()&&str_starts_with($r->body(),'%PDF-')&&strlen($r->body())<5000000,422,'Chưa lấy được nhãn PDF từ GHTK staging.');
            return $r->body();
        }catch(\Illuminate\Http\Client\ConnectionException $e){abort(503,'Không tải được nhãn thử nghiệm.');}
    }
}

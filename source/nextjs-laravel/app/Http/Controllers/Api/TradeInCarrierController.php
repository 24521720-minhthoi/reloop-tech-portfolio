<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\TradeInRequest;
use App\Services\{CarrierShippingService,TradeInCarrierService};
use Illuminate\Http\Request;

class TradeInCarrierController extends Controller
{
    private function trade(Request $r,string $id):TradeInRequest
    {
        $trade=TradeInRequest::findOrFail($id);$user=$r->user();
        $inspector=$user->hasRole('INSPECTOR')&&(in_array($trade->logistics_status,['PICKUP_SCHEDULED','IN_TRANSIT','WAREHOUSE_ARRIVED','WAREHOUSE_RECEIVED'])||$trade->inspections()->where('inspector_id',$user->user_id)->exists());
        abort_unless($trade->user_id===$user->user_id||$user->hasRole('ADMIN')||$inspector,403);return $trade;
    }
    public function show(Request $r,string $id,TradeInCarrierService $service){return $this->successResponse($service->room($this->trade($r,$id)));}
    public function address(Request $r,string $id,TradeInCarrierService $service)
    {
        $data=$r->validate(['direction'=>'required|in:INBOUND,RETURN','expected_version'=>'required|integer|min:0','confirmed'=>'accepted',
            'address'=>'required|array:name,phone,province,ward,address,province_id,ward_id','address.name'=>'required|string|min:2|max:100',
            'address.phone'=>['required','regex:/^(0[35789][0-9]{8}|\+84[35789][0-9]{8})$/'],'address.province'=>'required|string|max:120','address.ward'=>'required|string|max:120',
            'address.address'=>'required|string|min:5|max:350','address.province_id'=>'required|integer|min:1','address.ward_id'=>'required|integer|min:1']);
        return $this->successResponse($service->room($service->saveAddress($r->user(),$this->trade($r,$id),$data)));
    }
    public function quote(Request $r,string $id,TradeInCarrierService $service,CarrierShippingService $carrier)
    {
        $data=$r->validate(['direction'=>'required|in:INBOUND,RETURN','weight_g'=>'required|integer|min:100|max:19999','length_cm'=>'required|integer|min:1|max:150','width_cm'=>'required|integer|min:1|max:150','height_cm'=>'required|integer|min:1|max:150']);
        $quote=$service->quote($this->trade($r,$id),$data);return $this->successResponse($carrier->quoteView($quote)+['direction'=>$data['direction']]);
    }
    public function create(Request $r,string $id,TradeInCarrierService $service,CarrierShippingService $carrier)
    {
        $data=$r->validate(['direction'=>'required|in:INBOUND,RETURN','shipping_quote_id'=>'required|uuid','expected_fee'=>'required|integer|min:0','confirmed'=>'accepted']);
        return $this->successResponse($carrier->present($service->create($r->user(),$this->trade($r,$id),$data)));
    }
}

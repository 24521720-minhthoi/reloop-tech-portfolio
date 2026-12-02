<?php
namespace App\Services;
use App\Models\{ExpertArticle,Order,TradeInRequest,User};
use Illuminate\Support\Str;

class AssistantKnowledge {
    private function fold(string $value):string{return Str::lower(Str::ascii($value));}
    public function retrieve(string $question,?string $listingId=null,array $previousFilters=[]):array {
        $q=$this->fold($question);
        $catalog=app(AssistantCatalog::class);$plan=$catalog->plan($question,$previousFilters);$shop=$plan['shop'];
        $policy=collect(config('assistant.knowledge'))->map(fn($row)=>['id'=>'policy-'.$row['id'],'title'=>$row['title'],'text'=>$row['text'],'url'=>$row['url'],'kind'=>'policy','version'=>'2026-10-28'])->all();
        $shipping=collect(config('checkout.shipping'))->map(fn($v)=>$v['name'].': '.number_format($v['fee'],0,',','.').' đồng, thời gian dự kiến '.$v['estimate'])->implode('; ');
        $policy[]=['id'=>'policy-shipping','title'=>'Phí và lựa chọn giao hàng','text'=>$shipping.'. Đây là dự kiến, trạng thái thực tế xem tại đơn hàng.','url'=>'/shop','kind'=>'policy','version'=>'live-config'];
        $policy[]=['id'=>'policy-payment-methods','title'=>'COD, QR và chuyển khoản hiện có','text'=>'COD là thanh toán khi nhận hàng. '.(filled(config('checkout.bank_bin'))&&filled(config('checkout.bank_account'))?'Cửa hàng đã cấu hình thông tin ngân hàng nhận chuyển khoản. Xem tài khoản và QR ngay tại đơn hàng, không lấy thông tin từ tin nhắn bên ngoài.':'Cửa hàng chưa cấu hình đầy đủ ngân hàng nhận chuyển khoản; không tự tạo số tài khoản.').(config('checkout.sandbox')&&!app()->isProduction()?' Môi trường hiện bật thanh toán thử nghiệm; QR thử nghiệm không phải yêu cầu chuyển tiền thật.':'').' Xác nhận thanh toán phải do hệ thống đối soát hoặc nhân viên kiểm chứng.','url'=>'/checkout','kind'=>'policy','version'=>'live-config'];
        $chunks=$policy;
        foreach(ExpertArticle::where('published',true)->get() as $article)foreach(preg_split('/\n\s*\n/',$article->body) as $index=>$paragraph)$chunks[]=['id'=>'article-'.$article->id.'-'.$index,'title'=>$article->title,'text'=>mb_substr($paragraph,0,1000),'url'=>'/advice/'.$article->slug,'kind'=>'article','version'=>$article->updated_at->toIso8601String()];
        $expanded=$q;
        foreach(['ship|van chuyen'=>' giao hang phi','battery|do chai'=>' pin','zin|linh kien'=>' kiem dinh phan hang','imei|serial'=>' ho so thiet bi','doi tra|refund'=>' tra hang hoan tien','newsletter|email bai viet'=>' dang ky ban tin','voucher|ma giam gia'=>' uu dai voucher','gaming|choi game'=>' nhu cau choi game','otp|password'=>' bao mat tai khoan'] as $pattern=>$words)if(preg_match('/'.$pattern.'/',$q))$expanded.=$words;
        $terms=collect(preg_split('/[^a-z0-9]+/',$expanded))->filter(fn($v)=>strlen($v)>1&&!in_array($v,['toi','minh','cua','cho','voi','cai','nay','nhu','nao','khong','nhung','mot','cac','duoc','ban','gi','la','co','muon','can','hay','thi','sao','xin','vui','long','day','ben','shop','reloop','bao','nhieu','giai','thich','giup','biet','hoi','ve','the']))->unique()->values();
        $scored=collect($chunks)->map(function($row)use($terms){$text=' '.$this->fold($row['text']).' ';$title=' '.$this->fold($row['title']).' ';$row['score']=$terms->sum(fn($term)=>(preg_match('/\b'.preg_quote($term,'/').'\b/',$title)?4:0)+(preg_match('/\b'.preg_quote($term,'/').'\b/',$text)?2:0));return $row;})->where('score','>',1)->sortByDesc('score');
        // Do not let repeated headings select every paragraph of the same article.
        $seen=[];$selected=[];
        foreach($scored as $row){$url=$row['url'];if(($seen[$url]??0)>=2)continue;$seen[$url]=($seen[$url]??0)+1;$selected[]=collect($row)->except('score')->all();if(count($selected)>=4)break;}
        $intent=match(true){
            (bool)preg_match('/(?:toi|minh) (?:muon|can|yeu cau).*(?:hoan tien|khieu nai|boi thuong|tra hang)|may (?:toi|minh).*(?:hong|loi|vo)|tranh chap/',$q)=>'SUPPORT',
            (bool)preg_match('/gia so bo|gia thu mua|bao gia/',$q)=>'VALUATION',
            (bool)preg_match('/(?:don|ho so|yeu cau)(?: hang| mua| thu mua)? (?:cua )?(?:toi|minh)|ma don|van don.*(?:dau|toi)|giao den dau|kiem tra (?:trang thai )?don/',$q)=>'ORDER',
            default=>$shop?'SHOP':'KNOWLEDGE'};
        $contextListing=$listingId&&(!$plan['has_selection']||preg_match('/(?:may|chiec|san pham) (?:nay|do)/',$q))?$listingId:null;
        if($contextListing){$shop=true;$plan['filters']=[];}
        $result=['products'=>[],'sources'=>[],'count'=>0];
        if(($shop||$contextListing)&&in_array($intent,['SHOP','KNOWLEDGE']))$result=$catalog->search($plan['filters'],$contextListing);
        $summary=$catalog->describe($plan['filters']);
        if($shop){$selected=array_merge($result['sources'],$selected);$selected[]=['id'=>'catalog-availability','title'=>'Tồn kho vừa tra cứu: '.$summary,'text'=>json_encode(['selection'=>$summary,'matching_units'=>$result['count'],'shown_units'=>count($result['products']),'filters'=>$plan['filters'],'min_price'=>$result['min_price']??null,'max_price'=>$result['max_price']??null],JSON_UNESCAPED_UNICODE),'url'=>'/shop','kind'=>'catalog','version'=>now()->toIso8601String()];}
        return ['intent'=>$intent,'sources'=>array_slice($selected,0,8),'products'=>$result['products'],'context_listing'=>$contextListing,'shop'=>$shop,'filters'=>$shop?$plan['filters']:null,'selection'=>$summary,'matching_count'=>$result['count'],'availability'=>$plan['availability']];
    }
    public function privateRecord(User $user,?string $orderId,?string $requestId):array {
        abort_unless($user->hasRole('BUYER'),403);
        if($orderId){$row=Order::with('fulfillment')->where('buyer_id',$user->user_id)->findOrFail($orderId);return ['answer'=>'Đơn '.$row->order_id.': trạng thái '.$row->status.'. Tổng tiền '.number_format((float)$row->total_amount,0,',','.').'₫.'.($row->fulfillment?' Giao nhận: '.$row->fulfillment->status.'.':'').($row->cancellation_mode?' Có thể mở chi tiết để kiểm tra phương án hủy.':''),'sources'=>[['id'=>'order-'.$row->order_id,'title'=>'Đơn hàng của bạn — trạng thái vừa tra cứu','text'=>'Trạng thái '.$row->status,'url'=>'/orders/'.$row->order_id,'kind'=>'private','version'=>$row->updated_at->toIso8601String()]],'products'=>[]];}
        $row=TradeInRequest::where('user_id',$user->user_id)->findOrFail($requestId);return ['answer'=>'Yêu cầu thu mua '.$row->tracking_code.': trạng thái '.$row->status.', giao nhận '.$row->logistics_status.'. Giá sơ bộ '.number_format((float)$row->preliminary_price,0,',','.').'₫; đây không phải báo giá chính thức. Mở hồ sơ để xem kết quả kiểm định và các thao tác hiện có.','sources'=>[['id'=>'trade-'.$row->request_id,'title'=>'Hồ sơ thu mua của bạn','text'=>'Trạng thái '.$row->status,'url'=>'/orders/tracking/'.$row->tracking_code,'kind'=>'private','version'=>$row->updated_at->toIso8601String()]],'products'=>[]];
    }
}

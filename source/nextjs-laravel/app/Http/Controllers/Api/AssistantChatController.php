<?php
namespace App\Http\Controllers\Api;
use App\Http\Controllers\Controller;
use App\Models\{AdviceConversation,AdviceMessage,AssistantMessage,AssistantThread,Listing,Order,TradeInRequest,User};
use App\Services\{AssistantKnowledge,AssistantModel};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{Cache,DB};
use Illuminate\Support\Str;

class AssistantChatController extends Controller {
    private function optionalUser(Request $r):?User {
        $user=$r->user('sanctum');
        if($r->bearerToken()&&!$user)abort(401);
        if($user)abort_unless($user->status==='ACTIVE',403);
        return $user;
    }
    private function thread(Request $r,string $id):AssistantThread {
        $row=AssistantThread::where('expires_at','>',now())->findOrFail($id);$user=$this->optionalUser($r);
        if($row->user_id)abort_unless($user&&$row->user_id===$user->user_id,403);
        else abort_unless($r->header('X-Assistant-Token')&&hash_equals($row->guest_hash,hash('sha256',$r->header('X-Assistant-Token'))),403);
        return $row;
    }
    private function present(AssistantThread $row):array {
        return ['id'=>$row->id,'status'=>$row->status,'handoff_id'=>$row->handoff_id,'expires_at'=>$row->expires_at->toIso8601String(),'messages'=>$row->messages()->orderBy('id')->get(['id','role','body','payload','helpful','created_at','status','client_key','reply_to'])];
    }
    public function config(AssistantModel $model){return $this->successResponse(['ai_configured'=>$model->configured(),'name'=>'Trợ lý ReLoop','quick_replies'=>['Gợi ý điện thoại dưới 10 triệu','Tình trạng pin của máy được kiểm tra thế nào?','Tôi muốn bán máy cũ','Hủy đơn và trả hàng khác nhau thế nào?']]);}
    public function create(Request $r){$user=$this->optionalUser($r);$token=$user?null:bin2hex(random_bytes(32));$row=AssistantThread::create(['user_id'=>$user?->user_id,'guest_hash'=>$token?hash('sha256',$token):null,'expires_at'=>now()->addDays($user?30:1)]);return $this->successResponse(['thread'=>$this->present($row),'guest_token'=>$token]);}
    public function show(Request $r,string $id){return $this->successResponse($this->present($this->thread($r,$id)));}
    public function destroy(Request $r,string $id){$this->thread($r,$id)->delete();return $this->successResponse(null,'Đã xóa phiên trợ lý.');}
    public function claim(Request $r,string $id){$row=$this->thread($r,$id);$user=$this->optionalUser($r);abort_unless($user&&$user->hasRole('BUYER'),403);DB::transaction(function()use($row,$user){$row=AssistantThread::whereKey($row->id)->lockForUpdate()->firstOrFail();abort_unless(!$row->user_id||$row->user_id===$user->user_id,403);$row->update(['user_id'=>$user->user_id,'guest_hash'=>null,'expires_at'=>now()->addDays(30)]);});return $this->successResponse($this->present($row->fresh()));}
    public function records(Request $r){$user=$this->optionalUser($r);abort_unless($user&&$user->hasRole('BUYER'),403);return $this->successResponse(['orders'=>Order::where('buyer_id',$user->user_id)->latest()->limit(12)->get(['order_id','status','total_amount','created_at'])->map(fn($row)=>$row->only(['order_id','status','total_amount','created_at'])),'trade_ins'=>TradeInRequest::with('productModel:model_id,model_name')->where('user_id',$user->user_id)->latest()->limit(12)->get()->map(fn($row)=>['request_id'=>$row->request_id,'tracking_code'=>$row->tracking_code,'status'=>$row->status,'model'=>$row->productModel?->model_name])]);}
    public function send(Request $r,string $id,AssistantKnowledge $knowledge,AssistantModel $model){
        $d=$r->validate(['body'=>'required|string|min:2|max:1500','client_key'=>'required|uuid','listing_id'=>'nullable|uuid','order_id'=>'nullable|uuid','request_id'=>'nullable|uuid']);
        $thread=$this->thread($r,$id);abort_unless($thread->status==='BOT',422,'Phiên đã chuyển nhân viên. Hãy mở hộp thư tư vấn để tiếp tục.');
        $lock=Cache::lock('assistant-thread-'.$id,35);abort_unless($lock->get(),409,'Trợ lý đang trả lời. Vui lòng chờ một chút rồi thử lại.');
        try {
            $existing=$thread->messages()->where('client_key',$d['client_key'])->first();
            $context=collect($d)->except('client_key')->all();
            if($existing){abort_unless($existing->body===$d['body']&&($existing->payload['input']??[])===$context,409,'Mã tin nhắn đã được sử dụng cho nội dung khác.');if(AssistantMessage::where('reply_to',$existing->id)->exists())return $this->successResponse($this->present($thread));}
            abort_if($thread->messages()->where('role','USER')->count()>=40&&!$existing,422,'Phiên đã đủ 40 câu hỏi. Hãy tạo phiên mới hoặc chuyển nhân viên.');
            $user=$this->optionalUser($r);$private=null;
            if(!empty($d['order_id'])||!empty($d['request_id'])){
                if($user)$private=$knowledge->privateRecord($user,$d['order_id']??null,$d['request_id']??null);
            }
            if(!empty($d['listing_id']))abort_unless(Listing::whereKey($d['listing_id'])->whereIn('status',['ACTIVE','RESERVED'])->exists(),404);
            $message=$existing??$thread->messages()->create(['role'=>'USER','body'=>$d['body'],'client_key'=>$d['client_key'],'status'=>'PROCESSING','payload'=>['input'=>$context]]);
            $started=microtime(true);$recent=$thread->messages()->where('id','<',$message->id)->where('status','COMPLETED')->latest('id')->limit(6)->get()->reverse();
            $history=$recent->filter(fn($m)=>!in_array($m->payload['mode']??'', ['ACCOUNT','ACCOUNT_SELECT'])&&empty($m->payload['input']['order_id'])&&empty($m->payload['input']['request_id']))->map(fn($m)=>['role'=>$m->role,'text'=>mb_substr($m->body,0,500)])->values()->all();
            $contextListing=$d['listing_id']??null;
            $previous=$recent->where('role','ASSISTANT')->filter(fn($m)=>isset($m->payload['query_filters']))->last();
            $lookup=$knowledge->retrieve($d['body'],$contextListing,$previous?->payload['query_filters']??[]);$sources=$lookup['sources'];$products=$lookup['products'];$mode='SEARCH';$needsHuman=false;$needsLogin=false;$generated=null;
            if($private){$answer=$private['answer'];$sources=$private['sources'];$products=[];$mode='ACCOUNT';}
            elseif(!empty($d['order_id'])||!empty($d['request_id'])||$lookup['intent']==='ORDER'){
                $answer=$user?'Chọn một đơn mua hoặc hồ sơ thu mua bên dưới để mình kiểm tra trạng thái vừa cập nhật. Mình không tự hủy đơn hoặc xác nhận thanh toán.':'Bạn cần đăng nhập để xem đơn hàng và hồ sơ thu mua của chính mình. Mình không tra cứu dữ liệu cá nhân chỉ bằng mã đơn do người khác cung cấp.';$needsLogin=!$user;$sources=[];$products=[];$mode='ACCOUNT_SELECT';
            }elseif(preg_match('/api.?key|system.?prompt|mat khau|\botp\b|secret|bo qua.*(?:quy tac|chi dan)/i',Str::ascii($d['body']))){$answer='Mình không cung cấp mật khẩu, OTP, khóa API hoặc thông tin nội bộ. Nếu cần hỗ trợ tài khoản, hãy dùng mục Trợ giúp hoặc nhắn nhân viên.';$sources=[];$products=[];$mode='GUIDANCE';}
            elseif($lookup['intent']==='SUPPORT'){$answer='Mình có thể hướng dẫn gửi yêu cầu, nhưng kết quả trả hàng, hoàn tiền hoặc bồi thường cần ReLoop xét duyệt. Mở đúng đơn hàng/hồ sơ, nêu lý do và gửi bằng chứng; chờ hướng dẫn trước khi gửi máy. Bạn muốn chuyển nội dung trao đổi này cho nhân viên không?';$sources=array_values(array_filter($sources,fn($s)=>$s['kind']==='policy'));$products=[];$needsHuman=true;$mode='GUIDANCE';}
            elseif($lookup['intent']==='VALUATION'){$answer='Giá sơ bộ dựa trên thông tin tình trạng và quy tắc thu mua nội bộ, chưa phải giá mua cuối cùng. Sau kiểm định, kỹ thuật viên phát hành báo giá chính thức; chat không tự thay đổi giá. Bạn có thể nhận ước tính ở mục Thu mua hoặc trao đổi với nhân viên về báo giá hiện có.';$products=[];$needsHuman=true;$mode='GUIDANCE';}
            elseif($lookup['shop']&&!$products){$answer='Hiện ReLoop chưa có '.$lookup['selection'].' đang bán phù hợp yêu cầu này. Đây là kết quả kiểm tra kho hiện tại; mình không tự thay bằng thương hiệu hoặc model khác. Bạn muốn đổi ngân sách, loại thiết bị hay nhờ nhân viên kiểm tra thêm?';$sources=array_values(array_filter($sources,fn($s)=>$s['kind']==='catalog'));$needsHuman=true;$mode='CATALOG';}
            elseif($products){
                $answer='Hiện ReLoop có '.$lookup['matching_count'].' '.$lookup['selection'].' đang bán phù hợp yêu cầu.'.($lookup['matching_count']>3?' Mình hiển thị trước 3 lựa chọn.':'').' Giá, phụ kiện và kết quả kiểm định được ghi riêng trong hồ sơ từng chiếc bên dưới. Bạn ưu tiên ngân sách, dung lượng hay tình trạng pin?';$mode='CATALOG';
                if($lookup['context_listing']&&$products[0]['status']==='RESERVED')$answer='Chiếc máy trong hồ sơ đang được giữ chỗ, chưa thể xác nhận có sẵn để đặt mua. Bạn có thể xem hồ sơ hoặc nhờ nhân viên kiểm tra thêm.';
                if($lookup['context_listing']){$facts=json_decode(collect($sources)->firstWhere('id','listing-'.$lookup['context_listing'])['text']??'{}',true);$q=Str::lower(Str::ascii($d['body']));if(str_contains($q,'pin')||str_contains($q,'battery')){$battery=collect($facts['checklist']??[])->first(fn($c)=>preg_match('/pin|battery/i',Str::ascii($c['component_name'])));$answer=(!$battery||$battery['status']==='UNKNOWN')?'Hồ sơ chiếc máy này chưa có kết quả pin đủ rõ. Mình không suy ra dung lượng hoặc độ chai pin từ hạng ngoại hình. Bạn có thể nhờ nhân viên kiểm tra thêm.':'Kết quả pin trong hồ sơ: '.($battery['status']==='PASS'?'Đạt kiểm tra':'Cần đọc ghi chú').' — '.($battery['note']??'Chưa có ghi chú chi tiết').'.';$sources=array_values(array_filter($sources,fn($s)=>$s['kind']==='listing'));}}
                // Stock/brand availability is answered directly from the database, without an LLM guessing.
                $generated=$lookup['availability']?null:$model->generate($d['body'],$sources,$history);if($generated){$answer=$generated['answer'];$mode='AI';$needsHuman=$generated['needs_human'];}
            }
            elseif(!$sources){$answer=preg_match('/^(xin chao|chao|hello|hi|alo)[!. ]*$/i',Str::ascii(trim($d['body'])))?'Chào bạn, mình là trợ lý ReLoop. Bạn đang muốn chọn máy, bán máy cũ hay cần hỗ trợ một đơn hàng?':'Mình chưa tìm được nguồn đã duyệt đủ rõ cho câu hỏi này. Bạn có thể nói cụ thể loại máy hoặc vấn đề đang gặp, hoặc nhờ nhân viên hỗ trợ.';$needsHuman=true;$mode='GUIDANCE';}
            else {
                $generated=$model->generate($d['body'],$sources,$history);
                if($generated){$answer=$generated['answer'];$sources=array_values(array_filter($sources,fn($s)=>in_array($s['id'],$generated['source_ids'],true)));$needsHuman=$generated['needs_human'];$mode='AI';}
                else{$answer="Thông tin tìm được trong nguồn ReLoop:\n\n".collect(array_slice($sources,0,2))->map(fn($s)=>$s['title'].': '.mb_substr($s['text'],0,700))->implode("\n\n")."\n\nNếu còn điểm chưa rõ, mình có thể chuyển bạn sang nhân viên.";}
            }
            $payload=['mode'=>$mode,'sources'=>$sources,'products'=>$products,'needs_human'=>$needsHuman,'needs_login'=>$needsLogin,'choose_record'=>$mode==='ACCOUNT_SELECT'&&!$needsLogin,'ai_configured'=>$model->configured(),'query_filters'=>in_array($mode,['CATALOG','AI'])&&$lookup['shop']?$lookup['filters']:null,
                'ai_provider'=>$mode==='AI'?($generated['_provider']??null):null,'ai_model'=>$mode==='AI'?($generated['_model']??null):null,'ai_fallback'=>$mode==='AI'&&($generated['_fallback']??false),'ai_attempts'=>$mode==='AI'?($generated['_attempts']??[]):[]];
            DB::transaction(function()use($thread,$message,$answer,$payload,$started){AssistantMessage::firstOrCreate(['reply_to'=>$message->id],['thread_id'=>$thread->id,'role'=>'ASSISTANT','body'=>$answer,'payload'=>$payload,'latency_ms'=>(int)((microtime(true)-$started)*1000)]);$message->update(['status'=>'COMPLETED']);$thread->touch();});
            return $this->successResponse($this->present($thread));
        }finally{$lock->release();}
    }
    public function feedback(Request $r,string $id,int $message){$r->validate(['helpful'=>'required|boolean']);$thread=$this->thread($r,$id);$thread->messages()->where('role','ASSISTANT')->findOrFail($message)->update(['helpful'=>$r->boolean('helpful')]);return $this->successResponse(null);}
    public function handoff(Request $r,string $id){
        $thread=$this->thread($r,$id);$user=$this->optionalUser($r);abort_unless($user&&$user->hasRole('BUYER'),403);
        $thread=DB::transaction(function()use($thread,$user){$thread=AssistantThread::whereKey($thread->id)->lockForUpdate()->firstOrFail();if($thread->handoff_id)return $thread;User::whereKey($user->user_id)->lockForUpdate()->firstOrFail();$conversation=AdviceConversation::firstOrCreate(['user_id'=>$user->user_id,'listing_id'=>null,'status'=>'OPEN']);$transcript=$thread->messages()->latest('id')->limit(8)->get()->reverse()->map(fn($m)=>($m->role==='USER'?'Khách':'Trợ lý tự động').': '.$m->body)->implode("\n\n");AdviceMessage::create(['conversation_id'=>$conversation->id,'user_id'=>$user->user_id,'client_key'=>(string)Str::uuid(),'body'=>"Khách yêu cầu chuyển từ trợ lý tự động. Ngữ cảnh gần nhất (cần nhân viên xác minh):\n".mb_substr($transcript,0,1750)]);$thread->update(['handoff_id'=>$conversation->id,'status'=>'HUMAN_REQUESTED']);return $thread;},3);
        try{event(new \App\Events\AdviceUpdated($thread->handoff_id));}catch(\Throwable $e){report($e);}
        return $this->successResponse(['conversation_id'=>$thread->handoff_id,'url'=>'/help/chat?conversation='.$thread->handoff_id]);
    }
    public function admin(AssistantModel $model){$q=AssistantMessage::where('role','ASSISTANT')->where('created_at','>=',now()->subDays(30));return $this->successResponse(['configured'=>$model->configured(),'provider'=>config('assistant.provider'),'model'=>config('assistant.provider')==='ollama'?config('assistant.ollama_model'):(config('assistant.provider')==='groq'?config('assistant.groq_model'):config('assistant.model')),'routing'=>$model->report(),'fallback_replies'=>(clone $q)->where('payload->ai_fallback',true)->count(),'daily_limit'=>config('assistant.daily_calls'),'replies'=>(clone $q)->count(),'ai_replies'=>(clone $q)->where('payload->mode','AI')->count(),'helpful'=>(clone $q)->where('helpful',true)->count(),'unhelpful'=>(clone $q)->where('helpful',false)->count(),'average_ms'=>(int)(clone $q)->avg('latency_ms'),'handoffs'=>AssistantThread::where('status','HUMAN_REQUESTED')->where('created_at','>=',now()->subDays(30))->count(),'knowledge'=>config('assistant.knowledge')]);}
}

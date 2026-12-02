<?php
namespace App\Http\Controllers\Api;
use App\Http\Controllers\Controller;
use App\Models\{ExpertArticle,NewsletterSubscription};
use App\Services\NewsletterService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
class JournalController extends Controller {
    public function subscribe(Request $r,NewsletterService $s){$d=$r->validate(['email'=>'required|email:rfc|max:254','topics'=>'present|array|max:4','topics.*'=>['string','distinct',Rule::in(array_keys(config('journal.sections')))],'consent'=>'required|accepted']);if(!$s->subscribe($d['email'],$d['topics']))return $this->errorResponse('Chưa gửi được thư xác nhận. Vui lòng thử lại; email chưa được kích hoạt tự động.',null,503);return $this->successResponse(['message'=>'Kiểm tra email để xác nhận đăng ký. Nếu chưa thấy thư, hãy xem mục spam.','preview_url'=>app()->environment('local')?config('checkout.mail_preview_url'):null]);}
    public function confirm(Request $r,NewsletterService $s){$d=$r->validate(['token'=>'required|string|regex:/^[a-f0-9]{64}$/']);$s->confirm($d['token']);return $this->successResponse(null,'Đã xác nhận đăng ký ReLoop Journal.');}
    public function unsubscribe(Request $r,NewsletterService $s){$d=$r->validate(['token'=>'required|string|regex:/^[a-f0-9]{64}$/']);$s->unsubscribe($d['token']);return $this->successResponse(null,'Đã hủy đăng ký nhận bài.');}
    public function subscribers(Request $r){$r->validate(['q'=>'nullable|string|max:254','page'=>'nullable|integer|min:1','status'=>'nullable|in:PENDING,ACTIVE,UNSUBSCRIBED']);$q=NewsletterSubscription::query();if($r->filled('q'))$q->where('email','like','%'.$r->input('q').'%');if($r->filled('status'))$q->where('status',$r->input('status'));return $this->successResponse($q->latest()->paginate(25));}
    public function view(Request $r,string $slug){$d=$r->validate(['reader_key'=>'required|uuid']);$article=ExpertArticle::where('slug',$slug)->where('published',true)->firstOrFail();DB::transaction(function()use($d,$article){$inserted=DB::table('article_reads')->insertOrIgnore(['article_id'=>$article->id,'day'=>now()->timezone('Asia/Ho_Chi_Minh')->toDateString(),'reader_hash'=>hash_hmac('sha256',$d['reader_key'],(string)config('app.key'))]);if($inserted)ExpertArticle::whereKey($article->id)->increment('views_count');});return $this->successResponse(null);}
}

<?php
namespace App\Http\Controllers\Api;
use App\Http\Controllers\Controller;
use App\Models\{AdviceConversation, AdviceMessage, ExpertArticle, Listing, User};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class DiscoveryController extends Controller
{
    private function staff(User $user): bool { return $user->hasRole(['ADMIN','INSPECTOR']); }
    private function conversation(Request $request, string $id): AdviceConversation { $row = AdviceConversation::findOrFail($id); abort_unless($row->user_id === $request->user()->user_id || $this->staff($request->user()), 403); return $row; }
    public function articles(Request $r) { $q=ExpertArticle::query(); if (!$r->is('api/admin/*')) $q->where('published', true); return $this->successResponse($q->latest('updated_at')->get()); }
    public function article(string $slug) { return $this->successResponse(ExpertArticle::where('slug', $slug)->where('published', true)->firstOrFail()); }
    public function saveArticle(Request $r, ?string $id = null)
    {
        $d=$r->validate(['title'=>'required|string|max:180','slug'=>'required|alpha_dash:ascii|max:180|unique:expert_articles,slug'.($id ? ','.$id : ''),'category'=>'required|string|max:80','summary'=>'required|string|max:600','body'=>'required|string|min:80|max:30000','sources'=>'present|array|max:10','sources.*'=>'required|url:http,https|max:1000','published'=>'required|boolean']);
        $metadata=$r->validate(['section'=>['sometimes',\Illuminate\Validation\Rule::in(array_keys(config('journal.sections')))],'tags'=>'sometimes|array|max:10','tags.*'=>'string|max:40','cover_image'=>['nullable',\Illuminate\Validation\Rule::in(config('journal.images'))],'cover_alt'=>'nullable|string|max:255','featured'=>'sometimes|boolean']);
        $row=$id ? ExpertArticle::findOrFail($id) : new ExpertArticle(); $row->fill($d+$metadata); if (!$row->exists) $row->author_id=$r->user()->user_id; $row->save(); return $this->successResponse($row);
    }
    public function conversations(Request $r) { $q=AdviceConversation::with(['user:user_id,full_name','listing:listing_id,title'])->latest('updated_at'); if (!$this->staff($r->user())) $q->where('user_id',$r->user()->user_id); return $this->successResponse($q->limit(100)->get()); }
    public function start(Request $r)
    {
        $d=$r->validate(['listing_id'=>'nullable|uuid|exists:listings,listing_id']);
        if (!empty($d['listing_id'])) abort_unless(Listing::whereKey($d['listing_id'])->whereIn('status',['ACTIVE','RESERVED'])->exists(), 422, 'Máy hiện không còn được niêm yết.');
        $row=DB::transaction(function () use ($r,$d) { User::whereKey($r->user()->user_id)->lockForUpdate()->firstOrFail(); return AdviceConversation::firstOrCreate(['user_id'=>$r->user()->user_id,'listing_id'=>$d['listing_id']??null,'status'=>'OPEN']); });
        return $this->successResponse($row);
    }
    public function messages(Request $r, string $id)
    {
        $row=$this->conversation($r,$id); $messages=$row->messages()->with(['user:user_id,full_name','user.roles'])->orderByDesc('id')->limit(100)->get()->reverse()->values()->map(fn($m)=>['id'=>$m->id,'body'=>$m->body,'user_id'=>$m->user_id,'name'=>$m->user->full_name,'staff'=>$this->staff($m->user),'created_at'=>$m->created_at]);
        return $this->successResponse(['conversation'=>$row->load('listing:listing_id,title'),'messages'=>$messages]);
    }
    public function send(Request $r, string $id)
    {
        $d=$r->validate(['body'=>'required|string|min:1|max:2000','client_key'=>'required|uuid']);
        $row=DB::transaction(function () use ($r,$id,$d) { $row=$this->conversation($r,$id); $row=AdviceConversation::whereKey($row->id)->lockForUpdate()->firstOrFail(); abort_unless($row->status==='OPEN',422,'Cuộc trò chuyện đã đóng.'); $row->messages()->firstOrCreate(['user_id'=>$r->user()->user_id,'client_key'=>$d['client_key']],['body'=>$d['body']]); $row->touch(); return $row; });
        try { event(new \App\Events\AdviceUpdated($id)); } catch (\Throwable $e) { report($e); }
        return $this->successResponse(['id'=>$row->id]);
    }
    public function close(Request $r, string $id) { $row=$this->conversation($r,$id); $row->update(['status'=>'CLOSED']); try { event(new \App\Events\AdviceUpdated($id)); } catch (\Throwable $e) { report($e); } return $this->successResponse($row); }
    public function assistant(Request $r, string $id)
    {
        $d=$r->validate(['question'=>'required|string|min:3|max:600']);
        $listing=Listing::with('passportVersion')->whereIn('status',['ACTIVE','RESERVED'])->findOrFail($id);
        $fold=fn($text)=>Str::lower(Str::ascii($text)); $terms=collect(explode(' ', $fold($d['question'])))->filter(fn($word)=>strlen($word)>=3)->unique();
        $chunks=collect();
        foreach ($listing->device_passport_tab['checklist'] ?? [] as $row) $chunks->push(['title'=>'Hồ sơ '.$listing->title, 'text'=>$row['component_name'].': '.$row['status'].' — '.$row['note'], 'url'=>'/products/'.$id.'#device-passport', 'version'=>$listing->passport_version_id]);
        foreach (ExpertArticle::where('published',true)->get() as $article) foreach (preg_split('/\n\s*\n/', $article->body) as $paragraph) $chunks->push(['title'=>$article->title,'text'=>$paragraph,'url'=>'/advice/'.$article->slug,'version'=>$article->updated_at->toIso8601String()]);
        $ranked=$chunks->map(function($chunk) use($terms,$fold) { $hay=$fold($chunk['title'].' '.$chunk['text']); $chunk['score']=$terms->filter(fn($word)=>str_contains($hay,$word))->count(); return $chunk; })->where('score','>',0)->sortByDesc('score')->take(3)->values();
        return $this->successResponse(['mode'=>'EVIDENCE_LOOKUP','answer'=>$ranked->isEmpty() ? 'Chưa có dữ liệu được duyệt phù hợp để trả lời. Hãy hỏi nhân viên; trợ lý không suy đoán tình trạng máy.' : 'Thông tin tìm được trong hồ sơ và bài viết đã xuất bản:', 'sources'=>$ranked->map(fn($chunk)=>['text'=>mb_substr($chunk['text'],0,1200)]+collect($chunk)->except(['score','text'])->all()),'notice'=>'Tra cứu trích đoạn theo từ khóa, chưa sử dụng mô hình AI sinh câu trả lời.']);
    }
}

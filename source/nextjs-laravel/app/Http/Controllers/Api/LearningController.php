<?php
namespace App\Http\Controllers\Api;
use App\Http\Controllers\Controller;
use App\Models\{LearningAttempt, LearningReward};
use App\Services\LearningService;
use Illuminate\Http\Request;
class LearningController extends Controller
{
    public function index(Request $r, LearningService $s) { $attempt = LearningAttempt::where('user_id', $r->user()->user_id)->where('day', $s->day())->first(); return $this->successResponse(['attempt' => $attempt ? $s->view($attempt) : null, 'prizes' => config('learning.prizes'), 'minimum_order' => config('learning.minimum_order'), 'daily_budget' => config('learning.daily_budget'), 'rewards' => LearningReward::where('user_id', $r->user()->user_id)->latest()->limit(100)->get()]); }
    public function start(Request $r, LearningService $s) { return $this->successResponse($s->view($s->start($r->user()))); }
    public function submit(Request $r, string $id, LearningService $s) { $d=$r->validate(['answers'=>'required|array|size:5']); return $this->successResponse($s->view($s->submit($r->user(), $id, $d['answers']))); }
    public function spin(Request $r, string $id, LearningService $s) { return $this->successResponse($s->spin($r->user(), $id)); }
    public function redeem(Request $r, string $id, LearningService $s) { return $this->successResponse($s->redeem($r->user(), $id)); }
}

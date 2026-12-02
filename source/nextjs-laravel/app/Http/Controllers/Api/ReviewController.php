<?php
namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\{Listing, Order, OrderItem, ProductReview};
use App\Services\SupportMedia;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{Auth, DB};
use Illuminate\Validation\ValidationException;

class ReviewController extends Controller
{
    public function showcase(\App\Services\ReviewShowcase $showcase)
    {
        return $this->successResponse($showcase->present());
    }

    private function present(ProductReview $review, bool $private = false): array
    {
        $data = $review->only(['review_id', 'rating', 'title', 'body', 'status', 'official_reply', 'replied_at', 'created_at']);
        $data['customer_name'] = $review->user?->full_name ?? 'Khách hàng ReLoop';
        $data['verified_purchase'] = true;
        $data['product_name'] = $review->item?->product_name;
        $data['listing_id'] = $review->listing_id;
        $data['media'] = SupportMedia::present($review->media, '/reviews/'.$review->review_id.'/media');
        if ($private) $data += ['moderation_note' => $review->moderation_note, 'order_item_id' => $review->order_item_id, 'order_id' => $review->item?->order_id, 'customer_email' => $review->user?->email];
        return $data;
    }
    private function summary($query): array
    {
        $approved = (clone $query)->where('status', 'APPROVED');
        $count = (clone $approved)->count();
        return ['total' => $count, 'average' => round((float) (clone $approved)->avg('rating'), 2), 'positive_percent' => $count ? round((clone $approved)->where('rating', '>=', 4)->count() / $count * 100, 1) : 0,
            'ratings' => (clone $approved)->select('rating', DB::raw('COUNT(*) as total'))->groupBy('rating')->get()];
    }
    public function publicIndex(Request $request, string $listing)
    {
        $item = Listing::with('deviceUnit')->findOrFail($listing);
        $request->validate(['page' => 'sometimes|integer|min:1', 'rating' => 'nullable|integer|min:1|max:5']);
        $base = ProductReview::where('model_id', $item->deviceUnit->model_id);
        $query = (clone $base)->where('status', 'APPROVED')->with(['user', 'item']);
        if ($request->filled('rating')) $query->where('rating', $request->integer('rating'));
        $page = $query->latest()->paginate(10);
        $page->getCollection()->transform(fn ($review) => $this->present($review));
        return $this->successResponse(['page' => $page, 'summary' => $this->summary($base)]);
    }
    public function highlights()
    {
        $query = ProductReview::query();
        $reviews = (clone $query)->where('status', 'APPROVED')->with(['user', 'item'])->latest()->limit(4)->get();
        return $this->successResponse(['reviews' => $reviews->map(fn ($review) => $this->present($review)), 'summary' => $this->summary($query)]);
    }
    public function mine(Request $request)
    {
        $reviews = ProductReview::with(['user', 'item'])->where('user_id', $request->user()->user_id)->latest()->get();
        $eligible = OrderItem::with(['order.fulfillment', 'listing'])->whereHas('order', fn ($q) => $q->where('buyer_id', $request->user()->user_id)
            ->where(fn ($s) => $s->whereIn('status', ['DELIVERED', 'COMPLETED'])->orWhere(fn ($p) => $p->whereIn('status', ['PAID', 'SHIPPED'])->whereHas('fulfillment', fn ($f) => $f->where('status', 'DELIVERED')))))
            ->whereNotIn('order_item_id', $reviews->pluck('order_item_id'))->latest()->get();
        return $this->successResponse(['reviews' => $reviews->map(fn ($r) => $this->present($r, true)), 'eligible_items' => $eligible->map(fn ($i) => $i->only(['order_item_id', 'order_id', 'listing_id', 'product_name', 'unit_price']))]);
    }
    public function store(Request $request)
    {
        $data = $request->validate(['order_item_id' => 'required|uuid', 'rating' => 'required|integer|min:1|max:5', 'title' => 'required|string|min:3|max:160', 'body' => 'required|string|min:10|max:4000', 'media' => 'nullable|array|max:5', 'media.*' => 'file|mimes:jpg,jpeg,png,webp,mp4,mov|max:20480']);
        $item = OrderItem::with('order')->findOrFail($data['order_item_id']);
        abort_unless($item->order->buyer_id === $request->user()->user_id, 403);
        $files = SupportMedia::store($request->file('media', []), 'review-media');
        try {
            $review = DB::transaction(function () use ($request, $data, $item, $files) {
                $order = Order::with('fulfillment')->whereKey($item->order_id)->lockForUpdate()->firstOrFail();
                $received = in_array($order->status, ['DELIVERED', 'COMPLETED'], true) || (in_array($order->status, ['PAID', 'SHIPPED'], true) && $order->fulfillment?->status === 'DELIVERED');
                if (! $received) throw ValidationException::withMessages(['order' => ['Chỉ được đánh giá sau khi đơn hàng đã xác nhận giao thành công.']]);
                if (ProductReview::where('order_item_id', $item->order_item_id)->exists()) throw ValidationException::withMessages(['review' => ['Bạn đã gửi đánh giá cho thiết bị trong đơn này.']]);
                return ProductReview::create(['user_id' => $request->user()->user_id, 'order_item_id' => $item->order_item_id, 'listing_id' => $item->listing_id, 'model_id' => $item->listing->deviceUnit->model_id,
                    'rating' => $data['rating'], 'title' => $data['title'], 'body' => $data['body'], 'media' => $files, 'status' => 'PENDING']);
            }, 3);
        } catch (\Throwable $error) { SupportMedia::discard($files); throw $error; }
        return $this->successResponse($this->present($review->load(['user', 'item']), true), 'Đánh giá đã được gửi và đang chờ kiểm duyệt.', 201);
    }
    public function adminIndex(Request $request)
    {
        $request->validate(['page' => 'sometimes|integer|min:1', 'q' => 'nullable|string|max:255', 'status' => 'nullable|in:PENDING,APPROVED,HIDDEN,BLOCKED,DELETED', 'rating' => 'nullable|integer|min:1|max:5']);
        $query = ProductReview::with(['user', 'item']);
        if ($request->filled('status')) $query->where('status', $request->input('status'));
        if ($request->filled('rating')) $query->where('rating', $request->integer('rating'));
        if ($q = $request->input('q')) $query->where(fn ($s) => $s->where('title', 'like', "%$q%")->orWhereHas('item', fn ($i) => $i->where('product_name', 'like', "%$q%"))->orWhereHas('user', fn ($u) => $u->where('full_name', 'like', "%$q%")));
        $page = $query->latest()->paginate(20); $page->getCollection()->transform(fn ($r) => $this->present($r, true));
        return $this->successResponse(['page' => $page, 'summary' => $this->summary(ProductReview::query()) + ['pending' => ProductReview::where('status', 'PENDING')->count(), 'submitted' => ProductReview::count()]]);
    }
    public function moderate(Request $request, string $id)
    {
        $data = $request->validate(['status' => 'required|in:APPROVED,HIDDEN,BLOCKED,DELETED', 'note' => 'required_unless:status,APPROVED|nullable|string|min:5|max:2000']);
        $review = ProductReview::findOrFail($id);
        $review->update(['status' => $data['status'], 'moderation_note' => $data['note'] ?? null, 'moderated_by' => $request->user()->user_id, 'moderated_at' => now()]);
        return $this->successResponse($this->present($review->load(['user', 'item']), true));
    }
    public function reply(Request $request, string $id)
    {
        $data = $request->validate(['reply' => 'required|string|min:5|max:3000']);
        $review = ProductReview::findOrFail($id);
        $review->update(['official_reply' => $data['reply'], 'replied_by' => $request->user()->user_id, 'replied_at' => now()]);
        return $this->successResponse($this->present($review->load(['user', 'item']), true));
    }
    public function media(Request $request, string $id, int $index)
    {
        $review = ProductReview::findOrFail($id); $user = Auth::guard('sanctum')->user();
        abort_unless($review->status === 'APPROVED' || ($user && $user->status === 'ACTIVE' && ($user->user_id === $review->user_id || $user->hasRole('ADMIN'))), 403);
        return SupportMedia::response($review->media, $index);
    }
}

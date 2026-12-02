<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\{Brand, Category, DeviceUnit, Listing, Order, OrderCancellation, OrderFulfillment, OrderReturn, Payout, ProductModel, Role, TradeInRequest, User, UserRole};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class AdminWorkspaceController extends Controller
{
    private function pagination(Request $request): int
    {
        $request->validate(['page' => 'sometimes|integer|min:1', 'per_page' => 'sometimes|integer|min:1|max:100', 'q' => 'nullable|string|max:255']);
        return (int) $request->input('per_page', 20);
    }

    public function overview(Request $request)
    {
        $request->validate(['days' => 'sometimes|integer|in:7,30,90']);
        $days = (int) $request->input('days', 30);
        $start = now()->startOfDay()->subDays($days - 1);
        $paidStates = ['PAID', 'SHIPPED', 'DELIVERED', 'COMPLETED'];
        $paid = Order::where(fn ($q) => $q->whereIn('status', $paidStates)->orWhereHas('cancellation', fn ($c) => $c->whereIn('refund_status', ['PENDING', 'REFUNDED'])))->where('created_at', '>=', $start)->get(['total_amount', 'created_at']);
        $refunds = OrderReturn::where('status', 'REFUNDED')->where('updated_at', '>=', $start)->get(['refund_amount', 'updated_at']);
        $cancelRefunds = OrderCancellation::where('refund_status', 'REFUNDED')->where('refunded_at', '>=', $start)->get(['refund_amount', 'refunded_at']);
        $daily = [];
        for ($day = $start->copy(); $day <= now(); $day->addDay()) {
            $key = $day->toDateString();
            $daily[$key] = ['date' => $key, 'revenue' => 0, 'orders' => 0, 'refunds' => 0];
        }
        foreach ($paid as $order) {
            $key = $order->created_at->toDateString();
            $daily[$key]['revenue'] += (float) $order->total_amount;
            $daily[$key]['orders']++;
        }
        foreach ($refunds as $refund) {
            $daily[$refund->updated_at->toDateString()]['refunds'] += (float) $refund->refund_amount;
        }
        foreach ($cancelRefunds as $refund) $daily[$refund->refunded_at->toDateString()]['refunds'] += (float) $refund->refund_amount;
        $gross = (float) $paid->sum('total_amount');
        $refunded = (float) $refunds->sum('refund_amount') + (float) $cancelRefunds->sum('refund_amount');
        $orders = Order::with(['buyer:user_id,full_name,email', 'fulfillment'])->withCount('items')->latest()->limit(6)->get();
        return $this->successResponse([
            'days' => $days, 'revenue' => $gross, 'refunds' => $refunded, 'net_revenue' => $gross - $refunded,
            'paid_orders' => $paid->count(), 'average_order' => $paid->count() ? $gross / $paid->count() : 0,
            'total_orders' => Order::count(), 'total_customers' => User::whereHas('roles', fn ($q) => $q->where('role_code', 'BUYER'))->count(),
            'active_listings' => Listing::where('status', 'ACTIVE')->count(), 'stock_devices' => DeviceUnit::where('physical_status', 'IN_STOCK')->count(),
            'tasks' => [
                'unfulfilled_orders' => Order::whereIn('status', $paidStates)->where(fn ($q) => $q->whereDoesntHave('fulfillment')->orWhereHas('fulfillment', fn ($f) => $f->where('status', 'UNFULFILLED')))->count(),
                'pending_payouts' => Payout::whereIn('status', ['PENDING','PROCESSING'])->count(),
                'awaiting_inspection' => TradeInRequest::where('logistics_status', 'WAREHOUSE_RECEIVED')->count(),
                'pending_intake' => TradeInRequest::whereIn('logistics_status', ['PICKUP_SCHEDULED', 'IN_TRANSIT'])->count(),
                'pending_returns' => OrderReturn::whereNotIn('status', ['REFUNDED', 'REJECTED', 'CANCELLED'])->count(),
            ],
            'daily' => array_values($daily), 'recent_orders' => $orders,
            'order_statuses' => Order::select('status', DB::raw('COUNT(*) as total'))->groupBy('status')->get(),
        ]);
    }

    public function orders(Request $request)
    {
        $perPage = $this->pagination($request);
        $query = Order::with(['buyer:user_id,full_name,email,phone', 'fulfillment', 'cancellation'])->withCount('items');
        if ($request->filled('cancellation')) $query->whereHas('cancellation', fn ($q) => $request->input('cancellation') === 'REFUND_PENDING' ? $q->where('refund_status', 'PENDING') : $q->where('status', $request->input('cancellation')));
        if ($search = $request->input('q')) {
            $query->where(fn ($q) => $q->where('order_id', 'like', "%$search%")
                ->orWhereHas('buyer', fn ($b) => $b->where('full_name', 'like', "%$search%")->orWhere('email', 'like', "%$search%")));
        }
        if ($request->filled('status')) $query->where('status', $request->input('status'));
        if ($request->filled('fulfillment')) {
            $status = $request->input('fulfillment');
            $query->where(fn ($q) => $status === 'UNFULFILLED'
                ? $q->whereDoesntHave('fulfillment')->orWhereHas('fulfillment', fn ($f) => $f->where('status', $status))
                : $q->whereHas('fulfillment', fn ($f) => $f->where('status', $status)));
        }
        return $this->successResponse($query->latest()->paginate($perPage));
    }

    public function order(string $id)
    {
        $order = Order::with(['buyer:user_id,full_name,email,phone', 'items', 'payments.transactions', 'fulfillment', 'cancellation'])->findOrFail($id);
        return $this->successResponse(['order' => $order, 'returns' => OrderReturn::where('order_id', $id)->get(['return_id', 'status', 'refund_amount', 'created_at'])]);
    }

    public function fulfill(Request $request, string $id)
    {
        $data = $request->validate([
            'status' => 'required|in:SHIPPED,DELIVERED', 'note' => 'required|string|min:5|max:2000',
            'carrier' => 'required_if:status,SHIPPED|nullable|string|max:255',
            'tracking_code' => 'required_if:status,SHIPPED|nullable|string|max:255',
            'recipient_name' => 'required_if:status,SHIPPED|nullable|string|max:255',
            'recipient_phone' => 'required_if:status,SHIPPED|nullable|string|max:30',
            'delivery_address' => 'required_if:status,SHIPPED|nullable|string|max:2000',
            'cod_reference' => 'nullable|string|min:5|max:120',
            'cod_collected' => 'nullable|boolean',
        ]);
        $result = DB::transaction(function () use ($request, $id, $data) {
            $order = Order::whereKey($id)->lockForUpdate()->firstOrFail();
            if($order->shipping_method==='CARRIER'||\App\Models\CarrierShipment::where('order_id',$id)->whereNotIn('status',['CANCELLED'])->exists())throw ValidationException::withMessages(['shipping'=>['Đơn đã chọn vận chuyển tích hợp. Cập nhật qua mục Vận đơn thử nghiệm để giữ đúng tiến trình và COD.']]);
            if ($order->cancellation?->status === 'REQUESTED') throw ValidationException::withMessages(['order' => ['Cần xử lý yêu cầu hủy đơn trước khi tiếp tục giao hàng.']]);
            if (! in_array($order->status, ['PAID', 'SHIPPED', 'DELIVERED', 'COMPLETED'], true) && ! ($order->status === 'CONFIRMED' && $order->payment_method === 'COD')) {
                throw ValidationException::withMessages(['order' => ['Chỉ được giao đơn đã thanh toán thành công.']]);
            }
            if (OrderReturn::where('order_id', $id)->whereNotIn('status', ['REJECTED', 'CANCELLED'])->exists()) {
                throw ValidationException::withMessages(['order' => ['Đơn có yêu cầu trả hàng/hoàn tiền. Cần xử lý yêu cầu trước khi tiếp tục giao.']]);
            }
            $fulfillment = OrderFulfillment::firstOrNew(['order_id' => $id]);
            $from = $fulfillment->status ?? 'UNFULFILLED';
            if (($data['status'] === 'SHIPPED' && $from !== 'UNFULFILLED') || ($data['status'] === 'DELIVERED' && $from !== 'SHIPPED')) {
                throw ValidationException::withMessages(['status' => ['Trạng thái giao hàng đã thay đổi hoặc chưa đủ điều kiện chuyển bước.']]);
            }
            $events = $fulfillment->events ?? [];
            if ($data['status'] === 'DELIVERED' && $order->payment_method === 'COD') {
                if (empty($data['cod_collected']) || empty($data['cod_reference'])) throw ValidationException::withMessages(['cod_reference' => ['Cần xác nhận đã thu đủ tiền COD và mã đối soát của đơn vị vận chuyển.']]);
                $payment = $order->payments()->firstOrFail();
                $payment->update(['status' => 'PAID']);
                $payment->transactions()->create(['transaction_code' => 'COD-'.strtoupper(\Illuminate\Support\Str::random(12)), 'provider' => 'COD', 'amount' => $order->total_amount, 'status' => 'SUCCESS']);
                $order->update(['status' => 'PAID']);
                foreach ($order->items as $item) {
                    $item->listing->update(['status' => 'SOLD']);
                    $item->listing->deviceUnit?->update(['physical_status' => 'SOLD', 'ownership_status' => 'CUSTOMER']);
                }
                \App\Models\Reservation::where('order_id', $id)->where('status', 'CONFIRMED')->update(['status' => 'COMPLETED']);
            }
            if (! empty($data['cod_reference'])) $events[] = ['status' => 'COD_COLLECTED', 'note' => 'Mã đối soát: '.$data['cod_reference'], 'actor' => $request->user()->full_name, 'at' => now()->toIso8601String()];
            $events[] = ['status' => $data['status'], 'note' => $data['note'], 'actor' => $request->user()->full_name, 'at' => now()->toIso8601String()];
            $fulfillment->fill(collect($data)->except(['note', 'cod_collected', 'cod_reference'])->all());
            $fulfillment->events = $events;
            $fulfillment->save();
            return $fulfillment;
        });
        if ($data['status'] === 'DELIVERED') app(\App\Services\OrderMailService::class)->send($id, true);
        return $this->successResponse($result, 'Đã cập nhật giao hàng và lưu nhật ký xử lý.');
    }

    public function products(Request $request)
    {
        $perPage = $this->pagination($request);
        $query = Listing::with(['deviceUnit.productModel.brand', 'deviceUnit.productModel.category', 'passportVersion']);
        if ($search = $request->input('q')) $query->where(fn ($q) => $q->where('title', 'like', "%$search%")->orWhere('listing_id', 'like', "%$search%"));
        if ($request->filled('status')) $query->where('status', $request->input('status'));
        $page = $query->latest()->paginate($perPage);
        // Admin list needs the grade, not the expensive inspection checklist per row.
        $page->getCollection()->each(fn (Listing $listing) => $listing->setAppends(['grade_code', 'grade_label_vn']));
        return $this->successResponse($page);
    }

    public function updateProduct(Request $request, string $id)
    {
        $data = $request->validate([
            'title' => 'required|string|max:255', 'price' => 'required|numeric|min:1|max:999999999999',
            'description' => 'nullable|string|max:10000', 'image_url' => 'nullable|string|max:1000', 'status' => 'required|in:ACTIVE,HIDDEN',
        ]);
        $this->validatePhotoUrl($data['image_url'] ?? null);
        $listing = DB::transaction(function () use ($id, $data) {
            $listing = Listing::whereKey($id)->lockForUpdate()->firstOrFail();
            if (! in_array($listing->status, ['ACTIVE', 'HIDDEN'], true) || $listing->activeReservation()->exists()) {
                throw ValidationException::withMessages(['listing' => ['Không thể sửa thiết bị đang giữ chỗ hoặc đã bán.']]);
            }
            $listing->update($data);
            return $listing->fresh();
        });
        return $this->successResponse($listing, 'Đã lưu sản phẩm.');
    }

    private function validatePhotoUrl(?string $url): void
    {
        if ($url && ! preg_match('~^(https?://[^\s]+|/storage/product-photos/[a-zA-Z0-9._-]+)$~', $url)) {
            throw ValidationException::withMessages(['image_url' => ['Ảnh phải là URL HTTP/HTTPS hoặc ảnh đã tải lên hệ thống.']]);
        }
    }

    public function photo(Request $request)
    {
        $request->validate(['photo' => 'required|image|mimes:jpg,jpeg,png,webp|max:5120']);
        $path = $request->file('photo')->store('product-photos', 'public');
        return $this->successResponse(['image_url' => '/storage/'.$path], 'Đã tải ảnh sản phẩm.', 201);
    }

    public function inventory(Request $request)
    {
        $perPage = $this->pagination($request);
        $query = DeviceUnit::with(['productModel.brand', 'identifiers', 'passport.versions', 'listings']);
        if ($search = $request->input('q')) {
            $query->where(fn ($q) => $q->where('device_unit_id', 'like', "%$search%")
                ->orWhereHas('productModel', fn ($m) => $m->where('model_name', 'like', "%$search%"))
                ->orWhereHas('identifiers', fn ($i) => $i->where('serial_number', 'like', "%$search%")->orWhere('imei', 'like', "%$search%")));
        }
        if ($request->filled('status')) $query->where('physical_status', $request->input('status'));
        $page = $query->latest()->paginate($perPage);
        $page->getCollection()->each(function ($device) {
            foreach ($device->listings as $listing) $listing->setAppends([]);
        });
        return $this->successResponse($page);
    }

    public function catalog()
    {
        return $this->successResponse([
            'models' => ProductModel::with(['brand', 'category'])->withCount('deviceUnits')->orderBy('model_name')->get(),
            'brands' => Brand::orderBy('name')->get(), 'categories' => Category::orderBy('name')->get(),
            'roles' => Role::all(),
        ]);
    }

    public function createBrand(Request $request)
    {
        $data = $request->validate(['name' => 'required|string|max:255|unique:brands,name']);
        return $this->successResponse(Brand::create($data), 'Đã thêm thương hiệu.', 201);
    }

    public function createCategory(Request $request)
    {
        $data = $request->validate(['name' => 'required|string|max:255|unique:categories,name']);
        return $this->successResponse(Category::create($data), 'Đã thêm danh mục.', 201);
    }

    public function customers(Request $request)
    {
        $perPage = $this->pagination($request);
        $query = User::with('roles')->withCount(['orders', 'tradeInRequests']);
        if ($search = $request->input('q')) $query->where(fn ($q) => $q->where('full_name', 'like', "%$search%")->orWhere('email', 'like', "%$search%")->orWhere('phone', 'like', "%$search%"));
        if ($request->filled('role')) $query->whereHas('roles', fn ($q) => $q->where('role_code', $request->input('role')));
        if ($request->filled('status')) $query->where('status', $request->input('status'));
        return $this->successResponse($query->latest()->paginate($perPage));
    }

    public function returns(Request $request)
    {
        $perPage = $this->pagination($request);
        $query = OrderReturn::with(['listing', 'order.buyer:user_id,full_name,email']);
        if ($request->filled('status')) $query->where('status', $request->input('status'));
        if ($search = $request->input('q')) {
            $query->where(fn ($q) => $q->where('return_id', 'like', "%$search%")->orWhere('order_id', 'like', "%$search%")
                ->orWhereHas('order.buyer', fn ($b) => $b->where('full_name', 'like', "%$search%")->orWhere('email', 'like', "%$search%")));
        }
        $page = $query->latest()->paginate($perPage);
        $page->getCollection()->transform(fn ($case) => array_merge($case->only(['return_id', 'order_id', 'status', 'reason', 'refund_amount', 'wallet_refund_amount', 'created_at']), [
            'product_name' => $case->listing?->title, 'customer' => $case->order?->buyer,
            'evidence_count' => count($case->evidence_files ?? []),
        ]));
        return $this->successResponse($page);
    }

    public function customer(string $id)
    {
        return $this->successResponse([
            'user' => User::with('roles')->withCount(['orders', 'tradeInRequests'])->findOrFail($id),
            'orders' => Order::where('buyer_id', $id)->latest()->limit(10)->get(),
            'trade_ins' => TradeInRequest::with('productModel')->where('user_id', $id)->latest()->limit(10)->get(),
        ]);
    }

    public function updateCustomer(Request $request, string $id)
    {
        $data = $request->validate(['status' => 'required|in:ACTIVE,BLOCKED', 'roles' => 'required|array|min:1', 'roles.*' => ['required', 'distinct', Rule::exists('roles', 'role_code')]]);
        $user = DB::transaction(function () use ($request, $id, $data) {
            // Lock all administrators in a consistent order before changing permissions.
            $admins = User::whereHas('roles', fn ($q) => $q->where('role_code', 'ADMIN'))->orderBy('user_id')->lockForUpdate()->get();
            $user = User::with('roles')->whereKey($id)->lockForUpdate()->firstOrFail();
            $removingAdmin = ! in_array('ADMIN', $data['roles'], true) || $data['status'] !== 'ACTIVE';
            if ($request->user()->user_id === $id && $removingAdmin) {
                throw ValidationException::withMessages(['roles' => ['Bạn không thể tự khóa hoặc gỡ quyền quản trị của chính mình.']]);
            }
            if ($user->hasRole('ADMIN') && $removingAdmin && $admins->where('status', 'ACTIVE')->count() <= 1) {
                throw ValidationException::withMessages(['roles' => ['Hệ thống cần ít nhất một quản trị viên đang hoạt động.']]);
            }
            $user->update(['status' => $data['status']]);
            $roleIds = Role::whereIn('role_code', $data['roles'])->pluck('role_id');
            UserRole::where('user_id', $id)->whereNotIn('role_id', $roleIds)->delete();
            foreach ($roleIds as $roleId) UserRole::firstOrCreate(['user_id' => $id, 'role_id' => $roleId]);
            // Existing sessions must not retain permissions after role/status changes.
            $user->tokens()->delete();
            return $user->fresh('roles');
        });
        return $this->successResponse($user, 'Đã cập nhật quyền và trạng thái. Người dùng cần đăng nhập lại.');
    }

    public function settings()
    {
        $row = DB::table('store_settings')->where('key', 'general')->first();
        return $this->successResponse($row ? json_decode($row->value, true) : ['store_name' => 'ReLoop Tech', 'support_email' => '', 'support_phone' => '', 'drop_off_address' => '', 'packing_instructions' => 'Sao lưu dữ liệu, đăng xuất tài khoản và đóng gói chống sốc trước khi bàn giao.']);
    }

    public function updateSettings(Request $request)
    {
        $data = $request->validate([
            'store_name' => 'required|string|max:100', 'support_email' => 'nullable|email|max:255', 'support_phone' => 'nullable|string|max:30',
            'drop_off_address' => 'nullable|string|max:2000', 'packing_instructions' => 'nullable|string|max:4000',
        ]);
        DB::table('store_settings')->updateOrInsert(['key' => 'general'], ['value' => json_encode($data), 'updated_at' => now(), 'created_at' => now()]);
        return $this->successResponse($data, 'Đã lưu thông tin cửa hàng.');
    }
}

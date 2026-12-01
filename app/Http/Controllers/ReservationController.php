<?php

namespace App\Http\Controllers;

use Illuminate\Support\Facades\Mail;
use App\Mail\BookingConfirmation;
use App\Mail\BookingPendingDeposit;
use Illuminate\Http\Request;
use App\Models\Menu;
use App\Models\Reservation;
use App\Models\Cart;
use App\Models\Table;
use App\Models\Order;
use App\Models\OrderItem;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class ReservationController extends Controller
{
    private const RESERVATION_EMAILS_ENABLED = false; // true để bật gửi email xác nhận đặt bàn cho khách, false để tắt

    public function __construct()
    {
        $this->middleware('auth');
    }

    /**
     * Trang đặt bàn cho khách
     */
    public function index(Request $request)
    {
        app(\App\Services\PendingReservationExpiry::class)->expire();
        Table::releaseExpiredCleaning();

        $menus  = Menu::all();
        $tables = Table::all();
        $editingReservation = null;

        if ($request->filled('reservation_id')) {
            $editingReservation = Reservation::where('user_id', auth()->id())
                ->findOrFail($request->integer('reservation_id'));
            $latestPendingReservation = Reservation::where('user_id', auth()->id())
                ->where('status', 'pending_deposit')
                ->latest('id')
                ->first(['id', 'payment_status']);

            abort_unless(
                $editingReservation->status === 'pending_deposit'
                && $editingReservation->payment_status === 'unpaid'
                && $latestPendingReservation?->payment_status === 'unpaid'
                && (int) $editingReservation->id === (int) $latestPendingReservation->id,
                403,
                'Yêu cầu đặt bàn này không còn được phép chỉnh sửa.'
            );
        }

        $cart = $editingReservation
            ? ($editingReservation->cart_data ?? [])
            : Cart::with('menu')->where('user_id', auth()->id())->get()
                ->filter(fn ($item) => $item->menu && $item->quantity > 0)
                ->map(fn ($item) => [
                    'id' => $item->menu_id,
                    'name' => $item->menu->name,
                    'price' => $item->menu->price,
                    'quantity' => $item->quantity,
                    'image' => $item->menu->image,
                ])->values()->all();

        // Bàn đang được sử dụng/đặt/dọn không thể được khách chọn.
        $occupiedTableIds = Table::where('status', '!=', 'empty')->pluck('id')->toArray();

        // Chỉ khóa bàn theo reservation khi khách đã xác nhận thanh toán (hoặc đã qua bước cọc).
        $busyTableIds = Reservation::blockingTable()->pluck('table_id')->toArray();
        $bookedTableIds = array_unique(array_merge($occupiedTableIds, $busyTableIds));
        $paymentTableIds = Reservation::whereIn('status', Reservation::PAID_STATUSES)
            ->pluck('table_id')
            ->toArray();

        return view('reservation', compact('menus', 'tables', 'bookedTableIds', 'paymentTableIds', 'cart', 'editingReservation'));
    }

    /**
     * Lưu đặt bàn từ khách hàng
     */
public function store(Request $request)
{
    $data = $request->validate([
        'full_name'        => 'required|string|max:255',
        'phone'            => 'required|string|max:20',
        'reservation_date' => 'required|date|after_or_equal:today',
        'reservation_time' => ['required', 'string', 'regex:/^(?:[01]\d|2[0-3]):[0-5]\d$/'],
        'table_id'         => 'required|integer|exists:tables,id',
        'reservation_id'   => 'nullable|integer',
        'notes'            => 'nullable|string|max:2000',
    ]);

    if ($data['reservation_time'] < '06:00' || $data['reservation_time'] > '22:00') {
        return back()->withInput()->withErrors([
            'reservation_time' => 'Nhà hàng chỉ nhận đặt bàn từ 06:00 đến 22:00.',
        ]);
    }

    $reservationDateTime = \Carbon\Carbon::createFromFormat(
        '!Y-m-d H:i',
        $data['reservation_date'] . ' ' . $data['reservation_time'],
        'Asia/Ho_Chi_Minh'
    );
    if (!$reservationDateTime || $reservationDateTime->lessThanOrEqualTo(now('Asia/Ho_Chi_Minh'))) {
        return back()->withInput()->withErrors([
            'reservation_time' => 'Giờ đặt bàn đã qua. Vui lòng chọn thời điểm trong tương lai.',
        ]);
    }

    try {
        [$reservation, $created] = DB::transaction(function () use ($request, $data) {
            \App\Models\User::whereKey(auth()->id())->lockForUpdate()->firstOrFail();
            $latestPendingReservation = Reservation::where('user_id', auth()->id())
                ->where('status', 'pending_deposit')
                ->latest('id')
                ->lockForUpdate()
                ->first();

            if (!empty($data['reservation_id'])) {
                $reservation = Reservation::where('user_id', auth()->id())
                    ->lockForUpdate()
                    ->findOrFail($data['reservation_id']);
                if (
                    $latestPendingReservation?->payment_status !== 'unpaid'
                    || (int) $reservation->id !== (int) $latestPendingReservation->id
                ) {
                    throw new \DomainException('Chỉ có thể chỉnh sửa yêu cầu đặt bàn đang chờ cọc mới nhất.');
                }
            } else {
                if ($latestPendingReservation && $latestPendingReservation->payment_status !== 'unpaid') {
                    throw new \DomainException('Bạn đã gửi xác nhận chuyển khoản. Vui lòng chờ nhân viên đối soát trước khi tạo yêu cầu khác.');
                }
                $reservation = Reservation::where('user_id', auth()->id())
                    ->where('status', 'pending_deposit')
                    ->where('payment_status', 'unpaid')
                    ->latest('id')
                    ->lockForUpdate()
                    ->first();
            }

            if ($reservation && (
                $reservation->status !== 'pending_deposit'
                || $reservation->payment_status !== 'unpaid'
            )) {
                throw new \DomainException('Yêu cầu đã gửi xác nhận cọc nên không thể chỉnh sửa.');
            }

            if (!Table::lockIfAvailableForBooking((int) $data['table_id'])) {
                throw new \DomainException('Bàn này hiện đang được sử dụng, đã đặt hoặc đang dọn. Vui lòng chọn bàn khác.');
            }

            $created = !$reservation;
            $reservation ??= new Reservation();
            $reservation->user_id = auth()->id();
            $reservation->full_name = $data['full_name'];
            $reservation->email = auth()->user()->email;
            $reservation->phone = $data['phone'];
            $reservation->reservation_date = $data['reservation_date'];
            $reservation->reservation_time = $data['reservation_time'];
            $reservation->table_id = $data['table_id'];
            $reservation->notes = $data['notes'] ?? null;
            if ($created) {
                $reservation->status = 'pending_deposit';
                $reservation->payment_status = 'unpaid';
                $reservation->payment_method = 'BANK';
                $reservation->total_price = 0;
                $reservation->cart_data = [];
            }
            $reservation->save();

            $cartItems = Cart::where('user_id', auth()->id())->lockForUpdate()->get();
            $menus = Menu::whereIn('id', $cartItems->pluck('menu_id')->unique())
                ->lockForUpdate()
                ->get()
                ->keyBy('id');
            $wanted = [];
            foreach ($cartItems as $item) {
                $menu = $menus->get($item->menu_id);
                if (!$menu) {
                    throw new \DomainException('Một món trong giỏ không còn tồn tại. Vui lòng cập nhật giỏ hàng.');
                }
                if ((int) $item->quantity > 0) {
                    $wanted[(int) $menu->id] = (int) $item->quantity;
                }
            }

            $itemService = app(\App\Services\ReservationItemService::class);
            $itemService->syncCustomerCart($reservation, $wanted, auth()->id());
            $reservation->refresh();
            $reservation->deposit_amount = Reservation::calcDeposit($itemService->total($reservation));
            $reservation->save();

            return [$reservation, $created];
        });
    } catch (\DomainException $e) {
        return back()->withInput()->with('error', $e->getMessage());
    }

    // KHÔNG khóa bàn ở bước này: bàn chỉ được khóa khi khách bấm "xác nhận thanh toán"
    // ở trang giỏ hàng (CartController::checkout).

    // At this point the booking is only a request awaiting payment and staff verification.
    if ($created && self::RESERVATION_EMAILS_ENABLED) {
        try {
            $reservation->refresh()->load('table');
            Mail::to($reservation->email)->send(new BookingPendingDeposit($reservation));
        } catch (\Throwable $e) {
            \Log::error('Booking pending-deposit email failed.', [
                'reservation_id' => $reservation->id,
                'exception' => $e,
            ]);
        }
    }

    return redirect()->route('cart.index')->with('success', 'Yêu cầu đặt bàn đã được ghi nhận. Vui lòng hoàn tất cọc để giữ bàn.');
}

    /**
     * Thêm món vào giỏ qua AJAX
     */
    public function addToCartAjax(Request $request)
    {
        $data = $request->validate([
            'food_id' => ['required', 'integer', 'exists:menus,id'],
            'quantity' => ['required', 'integer', 'min:0', 'max:50'],
            'is_update' => ['nullable', 'boolean'],
        ]);

        try {
            $cart = DB::transaction(function () use ($data) {
                \App\Models\User::whereKey(auth()->id())->lockForUpdate()->firstOrFail();

                $reservation = Reservation::where('user_id', auth()->id())
                    ->where('status', 'pending_deposit')
                    ->latest('id')
                    ->lockForUpdate()
                    ->first();
                if ($reservation && $reservation->payment_status !== 'unpaid') {
                    throw new \DomainException('Bạn đã gửi xác nhận chuyển khoản. Không thể chỉnh sửa món trong yêu cầu này.');
                }

                $menu = Menu::whereKey($data['food_id'])->lockForUpdate()->firstOrFail();
                $item = Cart::where('user_id', auth()->id())
                    ->where('menu_id', $menu->id)
                    ->lockForUpdate()
                    ->first();
                $isUpdate = (bool) ($data['is_update'] ?? false);
                $quantity = (int) $data['quantity'];
                $newQuantity = $isUpdate ? $quantity : (int) ($item->quantity ?? 0) + 1;

                if ($newQuantity > $menu->stock) {
                    throw new \DomainException("Món '{$menu->name}' hiện chỉ còn {$menu->stock} phần.");
                }

                if ($newQuantity === 0) {
                    $item?->delete();
                } elseif ($item) {
                    $item->quantity = $newQuantity;
                    $item->save();
                } else {
                    Cart::create([
                        'user_id' => auth()->id(),
                        'menu_id' => $menu->id,
                        'quantity' => $newQuantity,
                    ]);
                }

                if ($reservation) {
                    $this->syncPendingReservationCart($reservation);
                }

                return Cart::with('menu')->where('user_id', auth()->id())->get()
                    ->filter(fn ($cartItem) => $cartItem->menu && $cartItem->quantity > 0)
                    ->map(fn ($cartItem) => [
                        'id' => $cartItem->menu_id,
                        'name' => $cartItem->menu->name,
                        'price' => $cartItem->menu->price,
                        'quantity' => $cartItem->quantity,
                        'image' => $cartItem->menu->image,
                    ])->values()->all();
            });
        } catch (\DomainException $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], 422);
        }

        return response()->json(['success' => true, 'cartCount' => count($cart), 'cartData' => $cart]);
    }

    private function syncPendingReservationCart(Reservation $reservation): void
    {
        $cartItems = Cart::where('user_id', $reservation->user_id)->lockForUpdate()->get();
        $menus = Menu::whereIn('id', $cartItems->pluck('menu_id')->unique())
            ->lockForUpdate()
            ->get()
            ->keyBy('id');
        $wanted = [];
        foreach ($cartItems as $item) {
            if (!$menus->has($item->menu_id)) {
                throw new \DomainException('Một món trong giỏ không còn tồn tại. Vui lòng cập nhật giỏ hàng.');
            }
            $wanted[(int) $item->menu_id] = (int) $item->quantity;
        }

        $items = app(\App\Services\ReservationItemService::class);
        $items->syncCustomerCart($reservation, $wanted, auth()->id());
        $reservation->refresh();
        $reservation->deposit_amount = Reservation::calcDeposit($items->total($reservation));
        $reservation->save();
    }
    public function saveNoteAjax(Request $request)
    {
        $reservation          = session()->get('reservation', []);
        $reservation['notes'] = $request->notes;
        session()->put('reservation', $reservation);
        return response()->json(['success' => true]);
    }

    public function autoSave(Request $request)
    {
        return response()->json(['success' => true]);
    }

    /**
     * Danh sách đặt bàn — dùng chung cho Admin và Staff.
     */
    public function adminIndex()
    {
        app(\App\Services\PendingReservationExpiry::class)->expire();
        app(\App\Services\PendingReservationExpiry::class)->expire();
        $user         = auth()->user();
        $reservations = Reservation::with(['user', 'table'])->latest()->get();

        // Staff, hoặc Admin vào route /staff/*  -> giao diện phục vụ
        if ($user->isStaff() || ($user->isAdmin() && request()->is('staff/*'))) {
            return view('staff.reservations', compact('reservations'));
        }

        if ($user->isAdmin()) {
            return view('admin.reservations.index', compact('reservations'));
        }

        abort(403);
    }

/**
 * Khách gửi yêu cầu hủy đặt bàn đã xác nhận cọc.
 */
public function requestCancellation(Request $request, $id)
{
    $data = $request->validate([
        'cancellation_reason' => ['nullable', 'string', 'max:1000'],
    ]);

    try {
        \Illuminate\Support\Facades\DB::transaction(function () use ($id, $data) {
            $reservation = \App\Models\Reservation::where('user_id', auth()->id())
                ->lockForUpdate()
                ->findOrFail($id);

            if (
                !in_array($reservation->status, ['pending', 'confirmed'], true)
                || $reservation->payment_status !== 'deposit_paid'
                || !$reservation->deposit_paid_at
            ) {
                throw new \DomainException(
                    'Chỉ được yêu cầu hủy khi đặt bàn đã được nhân viên xác nhận cọc.'
                );
            }

            $reservationDateTime = \Carbon\Carbon::parse(
                $reservation->reservation_date->format('Y-m-d') . ' ' .
                $reservation->reservation_time
            );

            if (now()->greaterThanOrEqualTo($reservationDateTime->copy()->subHours(2))) {
                throw new \DomainException(
                    'Bạn chỉ được yêu cầu hủy khi còn ít nhất 2 tiếng trước giờ đặt bàn.'
                );
            }

            if ($reservation->cancellation_status === 'pending') {
                throw new \DomainException(
                    'Yêu cầu hủy của bạn đang chờ nhân viên xử lý.'
                );
            }

            $reservation->cancellation_status = 'pending';
            $reservation->cancellation_reason = $data['cancellation_reason'] ?? null;
            $reservation->cancellation_requested_at = now();
            $reservation->cancellation_reviewed_at = null;
            $reservation->cancellation_reviewed_by = null;
            $reservation->save();
        });
    } catch (\DomainException $e) {
        return back()->with('error', $e->getMessage());
    }

    return back()->with(
        'success',
        'Đã gửi yêu cầu hủy đặt bàn. Vui lòng chờ nhân viên xử lý. Tiền cọc không tự động hoàn lại.'
    );
}

/**
 * Nhân viên hoặc quản trị viên duyệt/từ chối yêu cầu hủy.
 */
public function reviewCancellation(Request $request, $id)
{
    $data = $request->validate([
        'decision' => ['required', \Illuminate\Validation\Rule::in(['approve', 'reject'])],
    ]);

    try {
        \Illuminate\Support\Facades\DB::transaction(function () use ($id, $data) {
            $reservation = \App\Models\Reservation::lockForUpdate()->findOrFail($id);

            if ($reservation->cancellation_status !== 'pending') {
                throw new \DomainException(
                    'Yêu cầu hủy này không tồn tại hoặc đã được xử lý.'
                );
            }

            if ($data['decision'] === 'reject') {
                $reservation->cancellation_status = 'rejected';
                $reservation->cancellation_reviewed_at = now();
                $reservation->cancellation_reviewed_by = auth()->id();
                $reservation->save();

                return;
            }

            if (
                !in_array($reservation->status, ['pending', 'confirmed'], true)
                || $reservation->payment_status !== 'deposit_paid'
                || !$reservation->deposit_paid_at
            ) {
                throw new \DomainException(
                    'Đặt bàn không còn đủ điều kiện để hủy theo quy tắc hiện tại.'
                );
            }

            $reservationDateTime = \Carbon\Carbon::parse(
                $reservation->reservation_date->format('Y-m-d') . ' ' .
                $reservation->reservation_time
            );

            if (now()->greaterThanOrEqualTo($reservationDateTime->copy()->subHours(2))) {
                throw new \DomainException(
                    'Đã không còn đủ 2 tiếng trước giờ đặt bàn. Không thể duyệt hủy.'
                );
            }

           // Hủy toàn bộ món còn hiệu lực và xử lý nguyên liệu tương ứng.
$itemService = app(\App\Services\ReservationItemService::class);

$activeQuantities = $itemService->activeQuantities($reservation);

if (!empty($activeQuantities)) {
    $wanted = [];

    foreach ($activeQuantities as $menuId => $quantity) {
        $wanted[$menuId] = 0;
    }

    $itemService->setQuantities(
        $reservation,
        $wanted,
        auth()->id(),
        true,
        $reservation->cancellation_reason ?: 'Khách được duyệt hủy đặt bàn'
    );
}

// Chỉ cập nhật trạng thái hủy sau khi xử lý món thành công.
$reservation->cancellation_status = 'approved';
$reservation->cancellation_reviewed_at = now();
$reservation->cancellation_reviewed_by = auth()->id();

$reservation->status = 'cancelled';

// Ghi nhận tiền cọc đang chờ hoàn.
$reservation->refund_status = 'pending';
$reservation->refunded_at = null;
$reservation->refunded_by = null;

$reservation->save();

            // Chỉ hủy đơn món ăn liên kết chính xác với lượt đặt bàn này.
            $order = \App\Models\Order::where('reservation_id', $reservation->id)
                ->lockForUpdate()
                ->first();

            if ($order && !in_array($order->status, ['paid', 'completed'], true)) {
                $order->status = 'cancelled';
                $order->save();
            }

            // Chỉ giải phóng bàn nếu không còn lượt đặt bàn nào khác giữ bàn.
            $this->releaseTableIfFree($reservation);
        });
    } catch (\DomainException $e) {
        return back()->with('error', $e->getMessage());
    }

    return back()->with(
        'success',
        $data['decision'] === 'approve'
            ? 'Đã duyệt hủy đặt bàn. Tiền cọc đang chờ hoàn.'
            : 'Đã từ chối yêu cầu hủy đặt bàn.'
    );
}
public function confirmRefund($id)
{
    try {
        \Illuminate\Support\Facades\DB::transaction(function () use ($id) {
            $reservation = \App\Models\Reservation::lockForUpdate()
                ->findOrFail($id);

            if (
                $reservation->status !== 'cancelled'
                || $reservation->cancellation_status !== 'approved'
            ) {
                throw new \DomainException(
                    'Đặt bàn chưa được duyệt hủy.'
                );
            }

            if ($reservation->refund_status !== 'pending') {
                throw new \DomainException(
                    'Khoản tiền cọc này không ở trạng thái chờ hoàn.'
                );
            }

            $reservation->refund_status = 'refunded';
            $reservation->refunded_at = now();
            $reservation->refunded_by = auth()->id();
            $reservation->save();
        });
    } catch (\DomainException $e) {
        return back()->with('error', $e->getMessage());
    }

    return back()->with(
        'success',
        'Đã cập nhật trạng thái hoàn tiền cọc.'
    );
}
    /**
     * Cập nhật trạng thái đặt bàn (Admin & Staff) — CHỈ theo máy trạng thái Reservation::TRANSITIONS.
     * Thanh toán đi qua pay() riêng.
     */
    public function updateStatus(Request $request, $id)
    {
        $data = $request->validate([
            'status' => ['required', Rule::in(Reservation::manualTargets())],
        ]);
        $newStatus = $data['status'];

        $oldStatus = null;
        $sendDepositMail = false;

        try {
            $reservation = DB::transaction(function () use ($id, $newStatus, &$oldStatus, &$sendDepositMail) {
                $reservation = Reservation::lockForUpdate()->findOrFail($id);
                $oldStatus   = $reservation->status;

                if (!Reservation::canTransition($oldStatus, $newStatus)) {
                    throw new \DomainException("Không thể chuyển trạng thái từ '{$oldStatus}' sang '{$newStatus}'.");
                }

                if ($oldStatus === 'pending_deposit'
                    && $newStatus === 'pending'
                    && $reservation->payment_status !== 'deposit_submitted') {
                    throw new \DomainException('Khách chưa xác nhận đã chuyển khoản tiền cọc.');
                }

                $itemService = app(\App\Services\ReservationItemService::class);

                // Báo "đã lên món" khi bếp CHƯA nấu xong các món => chặn (admin được phép xử lý thủ công)
                if ($newStatus === 'served'
                    && !auth()->user()?->isAdmin()
                    && $itemService->hasUnfinished($reservation)) {
                    throw new \DomainException('Còn món chưa nấu xong, chưa thể báo đã lên món. Vui lòng chờ bếp hoàn tất.');
                }

                // Admin/staff duyệt cọc hoặc xác nhận đơn => chắc chắn bàn phải được giữ
                if (in_array($newStatus, ['pending', 'confirmed'], true)) {
                    Table::where('id', $reservation->table_id)->where('status', 'empty')->update(['status' => 'reserved']);
                }

                if ($oldStatus === 'pending_deposit' && $newStatus === 'pending') {
                    $reservation->payment_status  = 'deposit_paid';
                    $reservation->deposit_paid_at = now();
                    $sendDepositMail = true;
                }

                $reservation->status = $newStatus;
                $reservation->save();

                // Trạng thái bếp theo TỪNG DÒNG món (không còn gán chung theo menu_id).
                // Service tự sinh lại cart_data/chef_statuses cho các màn hình cũ.
                // Chỉ báo bếp khi đơn thật sự có món còn hiệu lực; nếu không có món đặt trước
                // thì check-in vẫn chuyển trạng thái bàn nhưng không tạo đơn bếp rỗng.
                if ($newStatus === 'arrived') {
    // Khách nhận bàn: tự động gửi món xuống bếp và xuất nguyên liệu.
    // Hàm tự xử lý cả đơn cũ chưa được chuyển sang reservation_items.
    $itemService->markSentToKitchen($reservation);

} elseif ($newStatus === 'ready') {
    $itemService->finishAll($reservation);

} elseif ($newStatus === 'served') {
    $itemService->finishAll($reservation);
    $itemService->serveAll($reservation);
} 

                // Đồng bộ hoá đơn liên kết (nếu có)
                if ($order = $reservation->linkedOrder()) {
                    $order->update(['status' => $newStatus]);
                }

                // Giải phóng / dọn bàn
                if ($newStatus === 'completed') {
                    Table::where('id', $reservation->table_id)->update([
                        'status' => 'cleaning', 'cleanup_started_at' => now(),
                    ]);
                } elseif ($newStatus === 'cancelled') {
                    $this->releaseTableIfFree($reservation);
                } elseif ($newStatus === 'arrived') {
                    Table::where('id', $reservation->table_id)->update(['status' => 'occupied']);
                }

                return $reservation;
            });
        } catch (\DomainException $e) {
            return back()->with('error', $e->getMessage());
        }

        // Gửi mail SAU khi đã lưu thành công (không để lỗi SMTP làm hỏng giao dịch)
        if (self::RESERVATION_EMAILS_ENABLED && $sendDepositMail && $reservation->email) {
            try {
                Mail::to($reservation->email)->send(new BookingConfirmation($reservation->load('table')));
            } catch (\Throwable $e) {
                \Log::error('Booking confirmation email failed.', [
                    'reservation_id' => $reservation->id,
                    'exception' => $e,
                ]);
            }
        } elseif (self::RESERVATION_EMAILS_ENABLED && $sendDepositMail) {
            \Log::warning('Booking confirmation email skipped because the reservation has no email address.', [
                'reservation_id' => $reservation->id,
            ]);
        }

        return back()->with('success', 'Đã cập nhật trạng thái đơn đặt bàn.');
    }

    /**
     * Staff/Admin xác nhận thanh toán tại quầy.
     * Số tiền thực thu = tổng bill - tiền cọc đã nhận. Chỉ thực hiện được khi đơn ở trạng thái 'served'.
     */
    public function checkout($id)
{
    $reservation = Reservation::with('table')->findOrFail($id);

    if ($reservation->status !== 'served') {
        return redirect()->route('staff.reservations.index')
            ->with('error', 'Chỉ thanh toán được khi bàn đã lên món xong.');
    }

    if (app(\App\Services\ReservationItemService::class)->hasUnfinished($reservation)) {
        return redirect()->route('staff.reservations.index')
            ->with('error', 'Còn món gọi thêm chưa nấu xong, chưa thể thanh toán.');
    }

    $total = (int) $reservation->total_price;

    // Khuyến mãi (xem trước): tiền giảm thật sự chỉ được chốt trong pay()
    $promo    = app(\App\Services\PromotionService::class)->summary($reservation, $total);
    $discount = (int) $promo['discount'];

    $due = max(0, $total - $discount - min((int) ($reservation->deposit_amount ?? 0), $total));

    $qrUrl = 'https://img.vietqr.io/image/'
        . config('services.bank.id') . '-' . config('services.bank.account') . '-compact2.png'
        . '?amount=' . $due
        . '&addInfo=' . urlencode('HD' . str_pad($reservation->id, 5, '0', STR_PAD_LEFT))
        . '&accountName=' . urlencode(config('services.bank.name'));

    return view('staff.reservations.checkout', [
        'res'      => $reservation,
        'due'      => $due,
        'qrUrl'    => $qrUrl,
        'promo'    => $promo,
        'discount' => $discount,
    ]);
}
    public function pay(Request $request, $id)
    {
        $data = $request->validate([
            'payment_method' => ['required', Rule::in(['cash', 'transfer'])],
        ]);

        try {
            DB::transaction(function () use ($id, $data) {
                $reservation = Reservation::lockForUpdate()->findOrFail($id);

                if ($reservation->status !== 'served') {
                    throw new \DomainException('Chỉ thanh toán được khi bàn đã lên món xong (trạng thái "Đã lên món").');
                }

                // Có món gọi thêm sau khi đã lên món mà bếp chưa nấu xong => chưa thanh toán
                if (app(\App\Services\ReservationItemService::class)->hasUnfinished($reservation)) {
                    throw new \DomainException('Còn món gọi thêm chưa nấu xong, chưa thể thanh toán.');
                }

                $total   = (int) $reservation->total_price;
                $deposit = min((int) ($reservation->deposit_amount ?? 0), $total);

                // Chốt khuyến mãi (kiểm tra lại mã + tăng lượt dùng) trong cùng transaction với việc thanh toán
                $discount = app(\App\Services\PromotionService::class)->settle($reservation, $total);

                $reservation->status          = $data['payment_method'] === 'cash' ? 'paid_cash' : 'paid_transfer';
                $reservation->payment_status  = 'paid';
                $reservation->discount_amount = $discount;
                $reservation->paid_amount     = max(0, $total - $discount - $deposit);   // phần còn lại thu tại quầy
                $reservation->paid_at        = now();
                $reservation->paid_by        = auth()->id();
                $reservation->save();

                if ($order = $reservation->linkedOrder()) {
                    $order->update(['status' => 'paid', 'payment_method' => $data['payment_method']]);
                }
            });
        } catch (\DomainException $e) {
            return back()->with('error', $e->getMessage());
        }

        $billRoute = request()->is('admin/*') ? 'admin.bills.show' : 'staff.bills.show';

return redirect()->route($billRoute, $id)
    ->with('success', 'Đã xác nhận thanh toán.')
    ->with('auto_print', true);
    }

    /** Trả bàn về trống nếu không còn đơn nào đang hoạt động trên bàn đó. */
    private function releaseTableIfFree(Reservation $reservation): void
    {
        $stillUsed = Reservation::where('table_id', $reservation->table_id)
            ->where('id', '!=', $reservation->id)
            ->blockingTable()
            ->exists();

        if (!$stillUsed) {
            Table::where('id', $reservation->table_id)->update(['status' => 'empty', 'cleanup_started_at' => null]);
        }
    }

    // -------------------------------------------------------
    // Các hàm phụ (Staff / Admin tạo đặt bàn trực tiếp)
    // -------------------------------------------------------

    public function staffCreate()
    {
        $menus  = Menu::all();
        $tables = Table::all();
        return view('admin.reservations.create', compact('menus', 'tables'));
    }

   
public function staffStore(Request $request)
{
    // 1. Kiểm tra xem có phải khách đến trực tiếp (Walk-in) hay không
    $isWalkIn = $request->has('is_walk_in');

    // 2. Validate dữ liệu
    $rules = [
        'reservation_date' => 'required|date',
        'reservation_time' => 'required',
        'table_id'         => 'required|integer|exists:tables,id',
        'foods'            => 'nullable|array',
        'foods.*'          => 'array',
        'foods.*.quantity' => 'required|integer|min:0|max:999',
    ];

    // Chỉ bắt buộc tên và SĐT nếu KHÔNG phải khách Walk-in
    if (!$isWalkIn) {
        $rules['full_name'] = 'required|string|max:255';
        $rules['phone']     = 'required|string|max:20';
        $rules['reservation_date'] .= '|after_or_equal:today';
    }

    $request->validate($rules);

    $selectedDate = $request->input('reservation_date');
    $selectedTime = $request->input('reservation_time');

    $now = now('Asia/Ho_Chi_Minh');
    $today = $now->toDateString();
    $currentTime = $now->format('H:i');

    if (!$isWalkIn) {
        if ($selectedDate < $today) {
            return back()->withInput()->withErrors([
                'reservation_date' => 'Ngày đặt bàn đã qua. Vui lòng chọn ngày khác.',
            ]);
        }

        if ($selectedDate === $today && $selectedTime <= $currentTime) {
            return back()->withInput()->withErrors([
                'reservation_time' => 'Giờ đặt bàn đã qua. Vui lòng chọn giờ khác.',
            ]);
        }
    }

    // 3. Xử lý danh sách món ăn
    $cartData = [];
    $totalAmount = 0;

    if ($request->has('foods')) {
        foreach ($request->foods as $foodId => $details) {
            $menu = Menu::find($foodId);

            if ($menu) {
                $qty = (int) $details['quantity'];
                $subTotal = $menu->price * $qty;
                $totalAmount += $subTotal;

                $cartData[] = [
                    'id'       => $menu->id,
                    'name'     => $menu->name,
                    'price'    => $menu->price,
                    'quantity' => $qty,
                    'image'    => $menu->image,
                ];
            }
        }
    }

    try {
        DB::transaction(function () use (
            $request,
            $isWalkIn,
            $cartData,
            $totalAmount
        ) {
            // 4. Kiểm tra và khóa bàn
            if (!Table::lockIfAvailableForBooking((int) $request->table_id)) {
                throw new \DomainException(
                    'Bàn này hiện đang được sử dụng, đã đặt hoặc đang dọn. Vui lòng chọn bàn khác.'
                );
            }

            // 5. KIỂM TRA TỒN KHO MÓN ĂN (menus.stock)
            // Khóa các dòng menu để tránh hai đơn cùng sử dụng tồn kho.
            $menuIds = collect($cartData)
                ->filter(fn ($item) => (int) $item['quantity'] > 0)
                ->pluck('id')
                ->unique();

            $lockedMenus = Menu::whereIn('id', $menuIds)
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            foreach ($cartData as $item) {
                $quantity = (int) $item['quantity'];

                if ($quantity <= 0) {
                    continue;
                }

                $menu = $lockedMenus->get($item['id']);

                if (!$menu) {
                    throw new \DomainException(
                        'Món ăn không còn tồn tại. Vui lòng tải lại trang.'
                    );
                }

                if ((int) $menu->stock < $quantity) {
                    throw new \DomainException(
                        "Món '{$menu->name}' không đủ số lượng tồn kho. Hiện chỉ còn {$menu->stock} phần."
                    );
                }
            }

            // 6. Tạo thông tin đặt bàn
            $reservation = new Reservation();
            $reservation->user_id          = auth()->id();
            $reservation->full_name        = $request->full_name ?? 'Khách vãng lai';
            $reservation->email            = auth()->user()->email ?? null;
            $reservation->phone            = $request->phone ?? null;
            $reservation->reservation_date = $request->reservation_date;
            $reservation->reservation_time = $request->reservation_time;
            $reservation->table_id         = $request->table_id;
            $reservation->notes            = $request->notes;
            $reservation->status           = $isWalkIn ? 'arrived' : 'confirmed';
            $reservation->payment_status   = 'unpaid';
            $reservation->total_price      = $totalAmount;
            $reservation->cart_data        = $cartData;
            $reservation->save();

            // 7. Cập nhật trạng thái bàn
            $tableStatus = $isWalkIn ? 'occupied' : 'reserved';

            Table::whereKey($request->table_id)->update([
                'status' => $tableStatus,
            ]);

            // 8. Tạo các dòng món ăn
            // Bỏ qua món có số lượng bằng 0.
            $staffLines = array_values(array_filter(
                $cartData,
                fn ($item) => (int) $item['quantity'] > 0
            ));

            app(\App\Services\ReservationItemService::class)->addLines(
                $reservation,
                $staffLines,
                \App\Models\ReservationItem::SOURCE_STAFF_WALKIN,
                auth()->id()
            );

            // 9. Tạo Order nếu là khách Walk-in
            if ($isWalkIn && count($cartData) > 0) {
                \App\Models\Order::create([
                    'user_id'        => auth()->id(),
                    'reservation_id' => $reservation->id,
                    'table_number'   => $request->table_id,
                    'total_price'    => $totalAmount,
                    'status'         => 'pending',
                ]);

                // Đồng bộ dữ liệu hóa đơn
                app(\App\Services\ReservationItemService::class)
                    ->syncCaches($reservation);
            }
        });
    } catch (\DomainException $e) {
        return back()->withInput()->with('error', $e->getMessage());
    }

    // 10. Điều hướng sau khi tạo thành công
    $route = (int) auth()->user()->role_id === 2
        ? 'admin.reservations.index'
        : 'staff.reservations.index';

    return redirect()->route($route)
        ->with('success', 'Đã mở bàn và chuyển Order xuống bếp thành công!');
}


    public function editItems($id)
    {
        $reservation = Reservation::findOrFail($id);
        $menus       = Menu::all();
        $cartItems   = $reservation->cart_data ?? [];

        return view('staff.reservations.edit-items', compact('reservation', 'menus', 'cartItems'));
    }

    /**
 * Staff/Admin lưu danh sách món của một đặt bàn (khách đã đến order).
 * - Lưu món vào reservation.cart_data + cập nhật total_price
 * - Món mới được đánh dấu 'pending' để bếp nhận, món cũ giữ nguyên trạng thái bếp
 * - Nếu bấm "Lưu & gửi xuống bếp": chuyển đặt bàn sang 'serving' để bếp thấy
 */

public function updateItems(Request $request, $id)
{
    $data = $request->validate([
        'items' => ['nullable', 'array'],
        'items.*.id' => ['required', 'integer', 'exists:menus,id'],
        'items.*.quantity' => ['required', 'integer', 'min:0', 'max:999'],
        'send_to_kitchen' => ['nullable', 'boolean'],
    ]);

    try {
        DB::transaction(function () use ($data, $request, $id) {
            $reservation = Reservation::lockForUpdate()->findOrFail($id);

            if (!in_array($reservation->status, ['arrived', 'serving'], true)) {
                throw new \DomainException(
                    'Chỉ order món được khi khách đã đến bàn.'
                );
            }

            $itemService = app(
                \App\Services\ReservationItemService::class
            );

            // Lấy toàn bộ số lượng món đang còn hiệu lực.
            $wanted = [];

            foreach ($itemService->activeQuantities($reservation) as $menuId => $quantity) {
                $wanted[(int) $menuId] = 0;
            }

            // Dựng số lượng mong muốn từ form.
            foreach ($data['items'] ?? [] as $item) {
                $menuId = (int) $item['id'];
                $quantity = (int) $item['quantity'];

                $wanted[$menuId] = ($wanted[$menuId] ?? 0) + $quantity;

                if ($wanted[$menuId] > 999) {
                    throw new \DomainException(
                        'Số lượng một món không được vượt quá 999 phần.'
                    );
                }
            }

            // Thêm món hoặc giảm món qua service quản lý nguyên liệu.
            // Nhân viên không được tự hủy phần đã bắt đầu chế biến.
            $itemService->setQuantities(
                $reservation,
                $wanted,
                auth()->id(),
                false,
                'Nhân viên cập nhật order'
            );

            $reservation->refresh();

            // Chỉ chuyển sang serving khi nhân viên yêu cầu gửi bếp.
            if (
                $request->boolean('send_to_kitchen')
                && $reservation->status === 'arrived'
                && $reservation->reservationItems()->active()->exists()
                && Reservation::canTransition('arrived', 'serving')
            ) {
                $reservation->status = 'serving';
                $reservation->save();
            }

            // Xuất nguyên liệu đã giữ khi thực sự gửi món xuống bếp.
            // Hàm này chỉ xuất các dòng chưa gửi, tránh xuất kho hai lần.
            if (
                $request->boolean('send_to_kitchen')
                && $reservation->status === 'serving'
            ) {
                $itemService->markSentToKitchen($reservation);
            }
        });
    } catch (\DomainException | \InvalidArgumentException $e) {
        return back()->with('error', $e->getMessage());
    }

    $route = auth()->user()->isAdmin()
        ? 'admin.reservations.index'
        : 'staff.reservations.index';

    return redirect()->route($route)->with('success', 'Đã lưu order.');
}

  public function create()
    {
        Table::releaseExpiredCleaning();

        // 2. Sau khi đã làm mới trạng thái, mới tiến hành lấy danh sách Bàn và Menu
        $tables = \App\Models\Table::all();
        $bookedTableIds = array_unique(array_merge(
            Table::where('status', '!=', 'empty')->pluck('id')->toArray(),
            Reservation::blockingTable()->pluck('table_id')->toArray()
        ));
        $menus = \App\Models\Menu::all(); 

        // 3. Gọi đúng file giao diện của Admin/Staff (file vừa được gắn code đếm ngược)
        return view('admin.reservations.create', compact('tables', 'menus', 'bookedTableIds'));
    }
}
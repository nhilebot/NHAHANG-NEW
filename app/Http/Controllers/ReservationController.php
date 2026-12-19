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
use App\Models\ReservationItemIngredient;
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
        app(\App\Services\ReservationCancellationService::class)->scanNoShows();
        Table::releaseExpiredCleaning();

$menus = Menu::with('recipe.items.ingredient')->get();

$ingredientIds = $menus
    ->flatMap(fn ($menu) => $menu->recipe?->items->pluck('ingredient_id') ?? collect())
    ->unique()
    ->values();

$heldByIngredient = $ingredientIds->isEmpty()
    ? collect()
    : ReservationItemIngredient::query()
        ->selectRaw('ingredient_id, SUM(held_quantity) as total_held')
        ->whereIn('ingredient_id', $ingredientIds)
        ->groupBy('ingredient_id')
        ->pluck('total_held', 'ingredient_id');

$menus = $menus->map(function ($menu) use ($heldByIngredient) {
    $menu->available_quantity = $this->calculateAvailableQuantity($menu, $heldByIngredient);
    $menu->is_sold_out = $menu->available_quantity <= 0;
    return $menu;
})->values();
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

                $menu = Menu::with('recipe.items.ingredient')
    ->whereKey($data['food_id'])
    ->lockForUpdate()
    ->firstOrFail();
$item = Cart::where('user_id', auth()->id())
    ->where('menu_id', $menu->id)
    ->lockForUpdate()
    ->first();
$isUpdate = (bool) ($data['is_update'] ?? false);
$quantity = (int) $data['quantity'];
$newQuantity = $isUpdate ? $quantity : (int) ($item->quantity ?? 0) + 1;

$ingredientIds = $menu->recipe?->items->pluck('ingredient_id')->unique()->values() ?? collect();
$heldByIngredient = $ingredientIds->isEmpty()
    ? collect()
    : ReservationItemIngredient::query()
        ->selectRaw('ingredient_id, SUM(held_quantity) as total_held')
        ->whereIn('ingredient_id', $ingredientIds)
        ->groupBy('ingredient_id')
        ->pluck('total_held', 'ingredient_id');

$maxStock = $this->calculateAvailableQuantity($menu, $heldByIngredient);
if ($newQuantity > $maxStock) {
    throw new \DomainException(
        $maxStock <= 0
            ? "Món '{$menu->name}' hiện đã tạm hết nguyên liệu."
            : "Món '{$menu->name}' hiện chỉ còn {$maxStock} phần."
    );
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
    app(\App\Services\ReservationCancellationService::class)->scanNoShows();

    $user = auth()->user();

    // Lấy toàn bộ đơn đặt bàn, bao gồm cả đơn đã gửi biên lai chờ xác nhận cọc.
    $allReservations = Reservation::with([
        'user',
        'table',
        'receipts'
    ])->latest()->get();

    // Staff hoặc Admin truy cập route /staff/*.
    if ($user->isStaff() || ($user->isAdmin() && request()->is('staff/*'))) {

        $now = now()->timestamp;

        // Sắp xếp đơn theo mức độ ưu tiên.
        $reservations = $allReservations->sort(function ($a, $b) use ($now) {

            $getPriority = function ($reservation) use ($now) {

                // Chỉ phân loại ưu tiên đối với đơn đã gửi biên lai và chờ xác nhận cọc.
                if (!$reservation->isAwaitingDepositConfirmation()) {
                    return [0, 0];
                }

                $receiptTime = $reservation->receipts
                    ->min('created_at');

                if (!$receiptTime) {
                    return [0, 0];
                }

                $waitingSeconds = max(
                    0,
                    $now - $receiptTime->timestamp
                );

                $waitingMinutes = $waitingSeconds / 60;

                if ($waitingMinutes >= 15) {
                    $priority = 3;
                } elseif ($waitingMinutes >= 10) {
                    $priority = 2;
                } elseif ($waitingMinutes >= 5) {
                    $priority = 1;
                } else {
                    $priority = 0;
                }

                return [$priority, $waitingSeconds];
            };

            [$priorityA, $waitingA] = $getPriority($a);
            [$priorityB, $waitingB] = $getPriority($b);

            // Mức độ ưu tiên cao hơn đứng trước.
            if ($priorityA !== $priorityB) {
                return $priorityB <=> $priorityA;
            }

            // Cùng mức ưu tiên: đơn chờ lâu hơn đứng trước.
            if ($waitingA !== $waitingB) {
                return $waitingB <=> $waitingA;
            }

            // Nếu bằng nhau: giữ đơn mới hơn đứng trước.
            return $b->created_at <=> $a->created_at;
        })->values();

        return view('staff.reservations', compact('reservations'));
    }

    // Admin truy cập giao diện quản lý riêng: giữ nguyên cách tách đơn cọc.
    $pendingDeposits = $this->awaitingDepositQuery()->get();

    // Đơn chờ xác nhận cọc nằm chung trong bảng (giống trang staff) để admin xem biên lai và xác nhận.
    $reservations = $allReservations;

    if ($user->isAdmin()) {
        return view('admin.reservations.index', compact(
            'reservations',
            'pendingDeposits'
        ));
    }

    abort(403);
}

    /**
     * Truy vấn các đơn đang chờ nhân viên xác nhận cọc (cũ nhất trước) kèm dữ liệu cần hiển thị.
     */
    private function awaitingDepositQuery()
    {
        return Reservation::awaitingDepositConfirmation()
            ->with(['table', 'latestReceipt', 'reservationItems', 'depositChecker:id,name']);
    }

    /**
     * Danh sách "ĐƠN CHỜ XÁC NHẬN CỌC" dạng AJAX để trang nhân viên tự làm mới.
     * Thứ tự do database quyết định (gửi biên lai sớm nhất lên đầu), JavaScript không sắp xếp lại.
     */
    public function pendingDeposits(Request $request)
    {
        app(\App\Services\ReservationCancellationService::class)->scanNoShows();

        $pendingDeposits = $this->awaitingDepositQuery()->get();
        $role = $request->is('admin/*') ? 'admin' : 'staff';

        return response()->json([
            'count'  => $pendingDeposits->count(),
            'now_ms' => now()->timestamp * 1000,
            'html'   => view('partials.pending-deposits-list', [
                'pendingDeposits' => $pendingDeposits,
                'role'            => $role,
            ])->render(),
        ]);
    }

    /**
     * Nhân viên kiểm tra tài khoản ngân hàng nhưng CHƯA THẤY giao dịch.
     * Chỉ ghi chú kết quả đối chiếu: KHÔNG đổi payment_status, KHÔNG hủy đơn, KHÔNG giải phóng bàn.
     * Đơn tiếp tục nằm trong khu vực chờ xác nhận cọc.
     */
    public function markDepositNotFound(Request $request, $id)
    {
        $data = $request->validate([
            'note' => ['required', 'string', 'min:3', 'max:500'],
        ], [
            'note.required' => 'Vui lòng nhập ghi chú (đã kiểm tra những gì, dự định liên hệ khách...).',
            'note.min'      => 'Ghi chú quá ngắn.',
            'note.max'      => 'Ghi chú tối đa 500 ký tự.',
        ]);

        try {
            DB::transaction(function () use ($id, $data) {
                $reservation = Reservation::lockForUpdate()->findOrFail($id);

                if (!$reservation->isAwaitingDepositConfirmation()) {
                    throw new \DomainException('Đơn này không còn ở trạng thái chờ xác nhận cọc (có thể đã được xử lý).');
                }

                $reservation->deposit_check_status = 'not_found';
                $reservation->deposit_check_note   = trim($data['note']);
                $reservation->deposit_checked_at   = now();
                $reservation->deposit_checked_by   = auth()->id();
                $reservation->save();
            });
        } catch (\DomainException $e) {
            if ($request->expectsJson()) {
                return response()->json(['success' => false, 'message' => $e->getMessage()], 422);
            }
            return back()->with('error', $e->getMessage());
        }

        $message = 'Đã ghi nhận: chưa tìm thấy giao dịch. Đơn vẫn chờ đối chiếu, chưa xác nhận thanh toán.';
        if ($request->expectsJson()) {
            return response()->json(['success' => true, 'message' => $message]);
        }
        return back()->with('success', $message);
    }

/**
 * Nhân viên hủy đơn đã gửi biên lai sau khi xác nhận giao dịch chưa vào tài khoản.
 * Chỉ xử lý khi đã ghi nhận kết quả đối chiếu "not_found".
 */
public function cancelUnreceivedDeposit(Request $request, $id)
{
    try {
        $reservation = app(\App\Services\ReservationCancellationService::class)
            ->cancelUnreceivedDeposit(
                (int) $id,
                (int) auth()->id(),
                'Nhân viên xác nhận giao dịch tiền cọc chưa được ghi nhận'
            );
    } catch (\DomainException $e) {
        if ($request->expectsJson()) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], 422);
        }

        return back()->with('error', $e->getMessage());
    }

    $message = 'Đã hủy đặt bàn và giải phóng bàn. Nhà hàng chưa nhận được tiền nên không phát sinh hoàn tiền hoặc mất cọc.';

    if ($request->expectsJson()) {
        return response()->json(['success' => true, 'message' => $message]);
    }

    return back()->with('success', $message);
}

/**
 * Khách hủy đặt bàn trên Website (hủy trực tiếp, không cần nhân viên duyệt).
 * Quy tắc hoàn/mất cọc nằm trong ReservationCancellationService (mốc phút lấy từ config/booking.php).
 */
public function cancel(Request $request, $id)
{
    return $this->handleCancel($request, (int) $id, auth()->id());
}

/** Staff/Admin hủy đặt bàn trên trang Quản lý — cùng quy tắc với khách. */
public function staffCancel(Request $request, $id)
{
    return $this->handleCancel($request, (int) $id, null);
}

private function handleCancel(Request $request, int $id, ?int $ownerId)
{
    $data = $request->validate([
        'cancellation_reason' => ['nullable', 'string', 'max:1000'],
        'confirm_late'        => ['nullable', 'boolean'],
    ]);

    try {
        $reservation = app(\App\Services\ReservationCancellationService::class)->cancel(
            $id,
            $ownerId,
            auth()->id(),
            (bool) ($data['confirm_late'] ?? false),
            $data['cancellation_reason'] ?? null
        );
    } catch (\App\Exceptions\LateCancellationRequiresConfirmation $e) {
        if ($request->expectsJson()) {
            return response()->json([
                'success' => false,
                'needs_confirmation' => true,
                'message' => $e->getMessage(),
            ], 409);
        }
        return back()->with('error', 'Đã quá thời hạn hủy miễn phí. Vui lòng bấm Hủy lại và xác nhận cảnh báo mất cọc.');
    } catch (\DomainException $e) {
        if ($request->expectsJson()) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], 422);
        }
        return back()->with('error', $e->getMessage());
    }

    $message = match ($reservation->cancel_type) {
        Reservation::CANCEL_FREE   => 'Đã hủy đặt bàn. Tiền cọc ' . number_format((int) $reservation->deposit_amount, 0, ',', '.') . 'đ sẽ được nhà hàng hoàn 100% (đang chờ nhân viên chuyển khoản).',
        Reservation::CANCEL_LATE   => 'Đã hủy đặt bàn. Do hủy muộn nên tiền cọc không được hoàn lại.',
        default                    => 'Đã hủy đặt bàn.',
    };

    if ($request->expectsJson()) {
        return response()->json(['success' => true, 'message' => $message]);
    }
    return back()->with('success', $message);
}

/** Nhân viên bấm "Khách không đến" (No-show): mất cọc, mở lại bàn. */
public function markNoShow(Request $request, $id)
{
    try {
        app(\App\Services\ReservationCancellationService::class)->markNoShow((int) $id, auth()->id());
    } catch (\DomainException $e) {
        if ($request->expectsJson()) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], 422);
        }
        return back()->with('error', $e->getMessage());
    }

    $message = 'Đã đánh dấu khách không đến. Tiền cọc được giữ lại (doanh thu phạt cọc) và bàn đã được mở lại.';
    if ($request->expectsJson()) {
        return response()->json(['success' => true, 'message' => $message]);
    }
    return back()->with('success', $message);
}

/**
 * [LUỒNG CŨ - chỉ để xử lý các yêu cầu hủy đã tạo trước khi có hủy trực tiếp]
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

//             if (now()->greaterThanOrEqualTo($reservationDateTime->copy()->subMinutes(5))) {
//     throw new \DomainException(
//         'Đã không còn đủ 5 phút trước giờ đặt bàn. Không thể duyệt hủy.'
//     );
// }

           // Hủy toàn bộ món còn hiệu lực: hoàn số phần món (menus.stock) và xử lý nguyên liệu tương ứng.
app(\App\Services\ReservationItemService::class)->cancelAllForReservation(
    $reservation,
    auth()->id(),
    $reservation->cancellation_reason ?: 'Khách được duyệt hủy đặt bàn'
);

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

            // Hợp lệ: hủy hợp lệ theo luồng mới (cancel_type = free) HOẶC yêu cầu hủy cũ đã được duyệt.
            $isFreeCancel   = $reservation->cancel_type === \App\Models\Reservation::CANCEL_FREE;
            $isLegacyApproved = $reservation->cancellation_status === 'approved';

            if ($reservation->status !== 'cancelled' || (!$isFreeCancel && !$isLegacyApproved)) {
                throw new \DomainException(
                    'Đặt bàn này không thuộc trường hợp hủy hợp lệ cần hoàn cọc.'
                );
            }

            // Chặn xác nhận lần 2 / đơn không ở trạng thái chờ hoàn.
            if ($reservation->refund_status !== \App\Models\Reservation::REFUND_PENDING) {
                throw new \DomainException(
                    'Khoản tiền cọc này không ở trạng thái chờ hoàn hoặc đã được xác nhận hoàn trước đó.'
                );
            }

            $reservation->refund_status = \App\Models\Reservation::REFUND_REFUNDED;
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

        // Hủy đặt bàn: đi qua service để áp dụng đúng quy tắc hoàn/mất cọc (không tự đổi trạng thái thủ công).
        if ($newStatus === 'cancelled') {
            return $this->handleCancel($request, (int) $id, null);
        }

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
    && $newStatus === 'confirmed'
    && $reservation->payment_status !== 'deposit_submitted') {
    throw new \DomainException('Khách chưa gửi biên lai thanh toán tiền cọc.');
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

                
if ($oldStatus === 'pending_deposit' && $newStatus === 'confirmed') {
    $reservation->payment_status = 'deposit_paid';
    $reservation->deposit_paid_at = now();
    $reservation->deposit_confirmed_by = auth()->id();

    // Ghi nhận giao dịch tiền cọc đã được nhân viên xác nhận.
    \App\Models\Payment::firstOrCreate(
        [
            'reservation_id' => $reservation->id,
            'payment_type' => 'deposit',
            'status' => 'completed',
        ],
        [
            'amount' => $reservation->deposit_amount,
            'payment_method' => 'transfer',
            'paid_at' => now(),
            'received_by' => auth()->id(),
            'notes' => 'Nhân viên đã xác nhận giao dịch tiền cọc.',
        ]
    );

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
            if ($request->expectsJson()) {
                return response()->json(['success' => false, 'message' => $e->getMessage()], 422);
            }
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

        if ($request->expectsJson()) {
            return response()->json([
                'success' => true,
                'message' => $sendDepositMail
    ? 'Đã xác nhận tiền cọc và đặt bàn thành công.'
    : 'Đã cập nhật trạng thái đơn đặt bàn.',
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

    // Danh sách mã cho dropdown (giống trang Hóa đơn của khách): chỉ hiện khi đơn chưa gắn mã
    $promoOptions = !$reservation->promotion_id
        ? app(\App\Services\PromotionService::class)->listActive($reservation)
        : [];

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
        'promoOptions' => $promoOptions,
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

            // Không cho thanh toán lại nếu đặt bàn đã có hóa đơn.
            if (
                $reservation->payment_status === 'paid' ||
                \App\Models\Bill::where('reservation_id', $reservation->id)->exists()
            ) {
                throw new \DomainException('Đặt bàn này đã được thanh toán và lập hóa đơn.');
            }

            if ($reservation->status !== 'served') {
                throw new \DomainException(
                    'Chỉ thanh toán được khi bàn đã lên món xong (trạng thái "Đã lên món").'
                );
            }

            if (app(\App\Services\ReservationItemService::class)->hasUnfinished($reservation)) {
                throw new \DomainException('Còn món gọi thêm chưa nấu xong, chưa thể thanh toán.');
            }

            $total = (int) $reservation->total_price;
            $deposit = min((int) ($reservation->deposit_amount ?? 0), $total);

            $discount = app(\App\Services\PromotionService::class)
                ->settle($reservation, $total);

            $remaining = max(0, $total - $discount - $deposit);
            $paidAt = now();

            // Cập nhật trạng thái đặt bàn.
            $reservation->status = $data['payment_method'] === 'cash'
                ? 'paid_cash'
                : 'paid_transfer';

            $reservation->payment_status = 'paid';
            $reservation->discount_amount = $discount;
            $reservation->paid_at = $paidAt;
            $reservation->save();

            // Tạo hóa đơn: mỗi đặt bàn chỉ có một hóa đơn.
            $bill = \App\Models\Bill::create([
                'reservation_id' => $reservation->id,
                'bill_code' => 'HD' . $paidAt->format('Ymd') . '-'
                    . str_pad($reservation->id, 6, '0', STR_PAD_LEFT),
                'subtotal' => $total,
                'discount_amount' => $discount,
                'deposit_amount' => $deposit,
                'total_amount' => max(0, $total - $discount),
                // Tổng tiền đã thanh toán gồm tiền cọc và tiền thanh toán cuối.
                'paid_amount' => $deposit + $remaining,
                'payment_status' => 'paid',
                'payment_method' => $data['payment_method'],
                'issued_at' => $paidAt,
                'created_by' => auth()->id(),
            ]);

            // Ghi nhận giao dịch thanh toán phần tiền còn lại.
            if ($remaining > 0) {
                \App\Models\Payment::create([
                    'reservation_id' => $reservation->id,
                    'bill_id' => $bill->id,
                    'payment_type' => 'final',
                    'amount' => $remaining,
                    'payment_method' => $data['payment_method'],
                    'status' => 'completed',
                    'paid_at' => $paidAt,
                    'received_by' => auth()->id(),
                    'notes' => 'Thanh toán phần tiền còn lại của hóa đơn.',
                ]);
            }

            // Liên kết giao dịch tiền cọc đã ghi nhận trước đó với hóa đơn.
            \App\Models\Payment::where('reservation_id', $reservation->id)
                ->where('payment_type', 'deposit')
                ->where('status', 'completed')
                ->whereNull('bill_id')
                ->update([
                    'bill_id' => $bill->id,
                    'updated_at' => $paidAt,
                ]);

            // Cập nhật trạng thái đơn hàng liên kết.
            if ($order = $reservation->linkedOrder()) {
                $order->update([
                    'status' => 'paid',
                    'payment_method' => $data['payment_method'],
                ]);
            }
        });
    } catch (\DomainException $e) {
        return back()->with('error', $e->getMessage());
    }

    $bill = \App\Models\Bill::where('reservation_id', $id)->firstOrFail();

$billRoute = request()->is('admin/*')
    ? 'admin.bills.show'
    : 'staff.bills.show';

return redirect()->route($billRoute, $bill->id)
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

   
public function staffStore(Request $request)
{
    // Bàn đã dọn đủ 1 phút thì mở lại trước khi kiểm tra
    Table::releaseExpiredCleaning();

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

  public function create()
    {
        app(\App\Services\ReservationCancellationService::class)->scanNoShows();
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
    /**
 * Kiểm tra trạng thái thanh toán hóa đơn cho polling trên trang checkout.
 */
public function paymentStatus(Request $request, $id)
{
    $reservation = Reservation::findOrFail($id);
    $bill = \App\Models\Bill::where('reservation_id', $reservation->id)->first();
    $isPaid = $reservation->payment_status === 'paid' && $bill !== null;

    $billRoute = $request->is('admin/*') ? 'admin.bills.show' : 'staff.bills.show';

    return response()->json([
        'paid'           => $isPaid,
        'payment_status' => $reservation->payment_status,
        'bill_id'        => $bill?->id,
        'bill_url'       => $isPaid ? route($billRoute, $bill->id) : null,
    ]);
}

/**
 * Mô phỏng giao dịch ngân hàng (chỉ hoạt động khi BANK_ALLOW_SIMULATE=true).
 */
public function simulateTransfer(Request $request, $id)
{
    abort_unless(config('services.bank.allow_simulate'), 403, 'Chế độ mô phỏng đang tắt.');

    $reservation = Reservation::findOrFail($id);
    $total   = (int) $reservation->total_price;
    $deposit = min((int) ($reservation->deposit_amount ?? 0), $total);
    $promo   = app(\App\Services\PromotionService::class)->summary($reservation, $total);
    $due     = max(0, $total - (int) $promo['discount'] - $deposit);

    $fakeTxCode = 'SIM-' . now()->format('YmdHis') . '-' . random_int(100, 999);
    $content    = 'HD' . str_pad($reservation->id, 5, '0', STR_PAD_LEFT);

    try {
        $result = app(\App\Http\Controllers\PaymentWebhookController::class)->processTransfer(
            $fakeTxCode,
            $due,
            $content,
            'Mô phỏng tự động xác nhận chuyển khoản (demo đồ án).'
        );
    } catch (\DomainException $e) {
        return response()->json(['success' => false, 'message' => $e->getMessage()], 422);
    }

    $billRoute = $request->is('admin/*') ? 'admin.bills.show' : 'staff.bills.show';
    $billId = $result['bill_id'] ?? null;

    return response()->json([
        'success'          => true,
        'transaction_code' => $fakeTxCode,
        'message'          => $result['message'],
        'bill_url'         => $billId ? route($billRoute, $billId) : null,
    ]);
}
private function calculateAvailableQuantity($menu, $heldByIngredient): int
{
    if ((int) $menu->stock <= 0) {
        return 0;
    }

    $recipe = $menu->recipe;

    if (!$recipe || $recipe->is_sample) {
        return 0;
    }

    $recipeItems = $recipe->items;

    if ($recipeItems->isEmpty()) {
        return 0;
    }

    $possiblePortions = [];

    foreach ($recipeItems as $recipeItem) {
        $ingredient = $recipeItem->ingredient;

        if (!$ingredient || !$ingredient->is_active) {
            return 0;
        }

        $perPortion = $recipeItem->quantityInStockUnit();

        if ($perPortion <= 0) {
            return 0;
        }

        $held = (float) ($heldByIngredient[$ingredient->id] ?? 0);

        $available = max(0, (float) $ingredient->current_stock - $held);

        $possiblePortions[] = (int) floor($available / $perPortion);
    }

    return min((int) $menu->stock, min($possiblePortions));
}
}
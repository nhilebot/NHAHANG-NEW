<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\Menu;
use App\Models\Order;
use App\Models\Cart;
use App\Models\Reservation;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Auth;
use Carbon\Carbon;

class CartController extends Controller
{
/**
     * 1. HIỂN THỊ TRANG GIỎ HÀNG & BILL THANH TOÁN
     */
    public function index(Request $request)
    {
        $userId = auth()->id();
        
        // ✅ DEBUG
        \Log::info('=== CART INDEX DEBUG ===', [
            'user_id' => $userId,
            'user_name' => auth()->user()->name ?? 'No user',
        ]);
        
        // 1. LẤY GIỎ HÀNG TỪ DATABASE
        $dbCart = \App\Models\Cart::with('menu')
                    ->where('user_id', $userId)
                    ->get();

        $cart = $dbCart->map(function($item) {
            return [
                'id'       => $item->menu_id,
                'name'     => $item->menu->name ?? 'Món đã bị xóa',
                'price'    => $item->menu->price ?? 0,
                'quantity' => $item->quantity,
                'image'    => $item->menu->image ?? '',
            ];
        })->toArray();

        // Khi mở từ lịch sử, chỉ tải đúng đặt bàn thuộc tài khoản hiện tại.
        $latestReservation = $request->filled('reservation_id')
            ? Reservation::where('user_id', $userId)->findOrFail($request->integer('reservation_id'))
            : Reservation::where('user_id', $userId)
                ->whereIn('status', Reservation::ACTIVE_STATUSES)
                ->latest('id')
                ->first();
       if ($latestReservation && is_array($latestReservation->cart_data)) {
    // Tra id món theo tên (chỉ nhận tên không bị trùng)
    $menuIdByName = \App\Models\Menu::get(['id', 'name'])
        ->groupBy(fn ($m) => mb_strtolower(trim($m->name)))
        ->filter(fn ($g) => $g->count() === 1)
        ->map(fn ($g) => $g->first()->id);

    $cart = collect($latestReservation->cart_data)->map(function ($row) use ($menuIdByName) {
        $row = (array) $row;
        $row['id'] = $row['id']
            ?? $row['menu_id']
            ?? $menuIdByName[mb_strtolower(trim($row['name'] ?? ''))]
            ?? null;
        return $row;
    })->values()->toArray();
}

$reservationTable = $latestReservation
            ? \App\Models\Table::find($latestReservation->table_id)
            : null;
        $reservationStatusLabel = $latestReservation
            ? \App\Helpers\StatusHelper::getTextWithEmoji($latestReservation->status)
            : 'Chưa đặt';
        $latestPendingReservation = Reservation::where('user_id', $userId)
            ->where('status', 'pending_deposit')
            ->latest('id')
            ->first(['id', 'payment_status']);
        $editableReservationId = $latestPendingReservation?->payment_status === 'unpaid'
            ? $latestPendingReservation->id
            : null;
        $hasTableConflict = $latestReservation
            && \App\Models\Reservation::blockingTable()
                ->where('table_id', $latestReservation->table_id)
                ->where('id', '!=', $latestReservation->id)
                ->exists();
// Chưa có đặt bàn -> phải đi đặt bàn trước, chưa được cọc
$needReservation = !$latestReservation;

// Chỉ được cọc khi: đã có đặt bàn, đang chờ cọc, chưa trả, bàn còn trống, không bị trùng
$canCheckout = $latestReservation
    && $latestReservation->status === 'pending_deposit'
    && $latestReservation->payment_status === 'unpaid'
    && $reservationTable
    && $reservationTable->status === 'empty'
    && !$hasTableConflict
    && (int) $latestReservation->id === (int) $editableReservationId;
        $canEditReservation = $latestReservation
            && $latestReservation->status === 'pending_deposit'
            && $latestReservation->payment_status === 'unpaid'
            && (int) $latestReservation->id === (int) $editableReservationId;
        $checkoutUnavailableMessage = null;
        if ($latestReservation && !$canCheckout) {
            if ($latestReservation->status !== 'pending_deposit'
                || $latestReservation->payment_status !== 'unpaid') {
                $checkoutUnavailableMessage = "Yêu cầu đặt bàn đang ở trạng thái {$reservationStatusLabel}. Vui lòng liên hệ nhân viên để được hỗ trợ.";
            } elseif (!$reservationTable || $reservationTable->status !== 'empty') {
                $tableName = $reservationTable->name ?? ('Số ' . $latestReservation->table_id);
                $checkoutUnavailableMessage = "Bàn {$tableName} hiện không trống. Vui lòng chờ nhân viên dọn bàn hoặc liên hệ nhân viên để được hỗ trợ.";
            } elseif ($hasTableConflict) {
                $tableName = $reservationTable->name;
                $checkoutUnavailableMessage = "Bàn {$tableName} đã được giữ cho khách khác. Vui lòng chọn bàn trống khác hoặc liên hệ nhân viên.";
            } elseif ((int) $latestReservation->id !== (int) $editableReservationId) {
                $checkoutUnavailableMessage = 'Bạn có yêu cầu đặt bàn chờ cọc mới hơn. Hãy tiếp tục thanh toán hoặc chỉnh sửa yêu cầu mới nhất trong lịch sử giao dịch.';
            }
        }

        // ✅ DEBUG
        \Log::info('=== LATEST RESERVATION ===', [
            'found' => $latestReservation ? 'YES' : 'NO',
            'reservation' => $latestReservation ? [
                'id' => $latestReservation->id,
                'full_name' => $latestReservation->full_name,
                'table_id' => $latestReservation->table_id,
            ] : null
        ]);

        if ($latestReservation) {
            // Lấy tên bàn từ bảng tables (nếu không thấy thì in ra mã ID chữa cháy)
            $tableName = $reservationTable?->name ?? ('Số ' . $latestReservation->table_id);
            
            $reservation = [
    'name'      => $latestReservation->full_name,
    'table'     => $tableName,
    'table_id'  => $latestReservation->table_id, // ✅ THÊM DÒNG NÀY
    'date'      => \Carbon\Carbon::parse($latestReservation->reservation_date)->format('d/m/Y'),
    'time'      => \Carbon\Carbon::parse($latestReservation->reservation_time)->format('H:i'),
    'notes'     => $latestReservation->notes ?? 'Không có yêu cầu đặc biệt',
    'status'    => $reservationStatusLabel
];
        } else {
            // Khách chưa đặt bàn, chỉ rẽ ngang vào xem Giỏ hàng
            $reservation = [
    'name'      => auth()->check() ? auth()->user()->name : 'Khách hàng',
    'table'     => 'Chưa chọn',
    'table_id'  => null, // ✅ THÊM DÒNG NÀY
    'date'      => '--/--/----',
    'time'      => '--:--',
    'notes'     => 'Chưa có ghi chú',
    'status'    => $reservationStatusLabel
];
        }

        // 3. TÍNH TỔNG TIỀN
        $total = 0;
        foreach($cart as $item) {
            $total += ($item['price'] ?? 0) * ($item['quantity'] ?? 0);
        }

        // Mã khuyến mãi đang gắn với đặt bàn (chỉ để hiển thị; tiền giảm được chốt lúc thanh toán tại quầy)
        $promoInfo = $latestReservation
            ? app(\App\Services\PromotionService::class)->summary($latestReservation, (int) $total)
            : ['promotion' => null, 'discount' => 0, 'error' => null];
        $appliedPromotion  = $promoInfo['promotion'];
        $promotionDiscount = $promoInfo['discount'];
        $promotionError    = $promoInfo['error'];
        // Danh sách mã để khách chọn (dropdown); trang tự đánh dấu mã nào đủ điều kiện theo tổng tiền món
        $promoOptions = ($latestReservation && !$latestReservation->promotion_id)
            ? app(\App\Services\PromotionService::class)->listActive($latestReservation)
            : [];

        // Trả dữ liệu ra view
        return view('customer.cart.index', compact(
            'cart',
            'total',
            'reservation',
            'latestReservation',
            'canCheckout',
            'checkoutUnavailableMessage',
            'needReservation',
            'canEditReservation',
            'editableReservationId',
            'appliedPromotion',
            'promotionDiscount',
            'promotionError',
            'promoOptions'
        ));
    }

    /**
     * 2. THÊM MÓN VÀO GIỎ HÀNG
     */
    /**
     * 2. THÊM MÓN VÀO GIỎ HÀNG
     */
public function addToCart(Request $request)
{
    // 1. Kiểm tra đăng nhập
    if (!auth()->check()) {
        return response()->json([
            'success' => false,
            'message' => 'Bạn cần đăng nhập!'
        ], 401);
    }

    // 2. Validate dữ liệu đầu vào cơ bản
    $data = $request->validate([
        'menu_id' => ['required', 'integer', 'exists:menus,id'],
        'quantity' => 'required|integer|min:1|max:10',
    ], [
        'quantity.min' => 'Số lượng ít nhất phải là 1.',
        'quantity.max' => 'Bạn không thể đặt quá 10 phần cho mỗi món ăn.',
    ]);

    $userId = auth()->id();
    try {
        DB::transaction(function () use ($data, $userId) {
            \App\Models\User::whereKey($userId)->lockForUpdate()->firstOrFail();
            $this->assertCartEditable($userId);
$menu = Menu::with('recipe.items.ingredient')
                ->whereKey($data['menu_id'])
                ->lockForUpdate()
                ->firstOrFail();

            if ((int) $menu->status !== 1) {
                throw new \DomainException("Món '{$menu->name}' hiện đang tạm ngưng bán.");
            }

            app(\App\Services\MenuAvailabilityService::class)->attachAvailability(collect([$menu]));
            $availableQty = (int) ($menu->available_quantity ?? 0);
            if ($availableQty <= 0) {
                throw new \DomainException("Món '{$menu->name}' hiện tạm thời hết hàng.");
            }

            $cartItem = Cart::where('user_id', $userId)
                ->where('menu_id', $menu->id)
                ->lockForUpdate()
                ->first();
            $newQuantity = (int) ($cartItem->quantity ?? 0) + (int) $data['quantity'];

            if ($newQuantity > $availableQty) {
                throw new \DomainException("Món '{$menu->name}' hiện chỉ còn {$availableQty} phần.");
            }

            if ($cartItem) {
                $cartItem->quantity = $newQuantity;
                $cartItem->save();
            } else {
                Cart::create(['user_id' => $userId, 'menu_id' => $menu->id, 'quantity' => $newQuantity]);
            }
            $this->syncCustomerCartToStaff($userId);
        });
    } catch (\DomainException $e) {
        return response()->json(['success' => false, 'message' => $e->getMessage()], 422);
    }

    // 5. Lấy tổng số lượng món trong giỏ để cập nhật badge trên giao diện
    $count = \App\Models\Cart::where('user_id', $userId)->sum('quantity');

    // ✅ PHẢN HỒI THÀNH CÔNG
    return response()->json([
        'success' => true,
        'message' => 'Đã thêm vào thực đơn!',
        'count' => $count
    ]);
}
public function getCart()
{
    $userId = auth()->id();

    $cart = Cart::with('menu')
        ->where('user_id', $userId)
        ->get();

    return response()->json([
        'success' => true,
        'cart' => $cart->map(function ($item) {
            return [
                'id' => $item->menu->id,
                'name' => $item->menu->name,
                'price' => $item->menu->price,
                'image' => $item->menu->image,
                'quantity' => $item->quantity
            ];
        })
    ]);
}
    /**
     * 3. XÓA SẠCH GIỎ HÀNG
     */
    public function clear()
    {
        $userId = Auth::id();
        try {
            DB::transaction(function () use ($userId) {
                \App\Models\User::whereKey($userId)->lockForUpdate()->firstOrFail();
                $this->assertCartEditable($userId);
                Cart::where('user_id', $userId)->delete();
                $this->syncCustomerCartToStaff($userId);
            });
        } catch (\DomainException $e) {
            return redirect()->back()->with('error', $e->getMessage());
        }
        
        session()->forget(['cart']);
        return redirect()->route('reservation.index')->with('success', 'Đã xóa sạch giỏ hàng!');
    }

    /**
     * 4. THANH TOÁN (Xử lý chốt đơn cuối cùng)
     */
/**
     * 4. THANH TOÁN (Xử lý chốt đơn cuối cùng)
     */
/**
     * 4. THANH TOÁN (Xử lý chốt đơn cuối cùng)
     */
    public function checkout(Request $request)
    {
        $userId = auth()->id();
        $data = $request->validate([
            'reservation_id' => ['nullable', 'integer'],
            'payment_method' => ['nullable', 'in:BANK'],
            'receipt'        => ['required', 'file', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
        ], [
            'receipt.required' => 'Vui lòng tải ảnh biên lai chuyển khoản để hoàn tất đặt cọc.',
            'receipt.file'     => 'Tệp biên lai không hợp lệ.',
            'receipt.image'    => 'Biên lai phải là file ảnh.',
            'receipt.mimes'    => 'Biên lai chỉ chấp nhận ảnh JPG, PNG hoặc WEBP.',
            'receipt.max'      => 'Ảnh biên lai tối đa 5MB.',
            'receipt.uploaded' => 'Tải ảnh lên thất bại (có thể ảnh quá lớn). Vui lòng thử ảnh nhỏ hơn.',
        ]);

        // Lưu file vào kho riêng TRƯỚC; nếu giao dịch DB lỗi thì xóa file ở khối catch bên dưới
        $receiptFile = $request->file('receipt');
        $receiptPath = $receiptFile->store('receipts/deposit/' . $userId, 'local');

        try {
            $reservation = DB::transaction(function () use ($data, $userId, $request, $receiptFile, $receiptPath) {
                \App\Models\User::whereKey($userId)->lockForUpdate()->firstOrFail();

                $reservationQuery = Reservation::where('user_id', $userId)->lockForUpdate();
                $reservation = !empty($data['reservation_id'])
                    ? $reservationQuery->findOrFail($data['reservation_id'])
                    : $reservationQuery
                        ->whereIn('status', Reservation::ACTIVE_STATUSES)
                        ->latest('id')
                        ->first();

                if (!$reservation || !$reservation->table_id) {
                    throw new \DomainException('Vui lòng nhập thông tin đặt bàn trước khi thanh toán cọc.');
                }
                $latestPending = Reservation::where('user_id', $userId)
                    ->where('status', 'pending_deposit')
                    ->latest('id')
                    ->lockForUpdate()
                    ->first(['id', 'payment_status']);
                if (
                    !$latestPending
                    || $latestPending->payment_status !== 'unpaid'
                    || (int) $reservation->id !== (int) $latestPending->id
                ) {
                    throw new \DomainException('Chỉ yêu cầu đặt bàn đang chờ cọc mới nhất có thể tiếp tục thanh toán.');
                }
                if ($reservation->status !== 'pending_deposit' || $reservation->payment_status !== 'unpaid') {
                    throw new \DomainException('Yêu cầu này không còn chờ thanh toán cọc hoặc đã được gửi xác nhận.');
                }

                $table = \App\Models\Table::whereKey($reservation->table_id)->lockForUpdate()->first();
                $conflict = !$table || $table->status !== 'empty'
                    || Reservation::blockingTable()
                        ->where('table_id', $reservation->table_id)
                        ->where('id', '!=', $reservation->id)
                        ->exists();
                if ($conflict) {
                    throw new \DomainException('Bàn này không còn trống. Vui lòng chọn bàn khác hoặc liên hệ nhân viên.');
                }

                $cartItems = Cart::where('user_id', $userId)->lockForUpdate()->get();
                    $menus = Menu::with('recipe.items.ingredient')
                    ->whereIn('id', $cartItems->pluck('menu_id')->unique())
                    ->lockForUpdate()
                    ->get()
                    ->keyBy('id');

                app(\App\Services\MenuAvailabilityService::class)->attachAvailability($menus->values());
                $wanted = [];
                foreach ($cartItems as $item) {
                    $menu = $menus->get($item->menu_id);
                    if (!$menu) {
                        throw new \DomainException('Một món trong giỏ không còn tồn tại. Vui lòng cập nhật giỏ hàng.');
                    }
                    $availableQty = (int) ($menu->available_quantity ?? 0);
                    if ((int) $item->quantity > $availableQty) {
                        throw new \DomainException("Món '{$menu->name}' hiện không đủ số lượng trong kho.");
                    }
                    if ((int) $item->quantity > 0) {
                        $wanted[(int) $menu->id] = (int) $item->quantity;
                    }
                }

                $items = app(\App\Services\ReservationItemService::class);
                $items->syncCustomerCart($reservation, $wanted, $userId);
                $reservation->refresh();
                $reservation->deposit_amount = Reservation::calcDeposit($items->total($reservation));
                $reservation->save();

                $order = Order::where('reservation_id', $reservation->id)
                    ->lockForUpdate()
                    ->latest('id')
                    ->first();
                if ($cartItems->isNotEmpty() && !$order) {
                    $order = Order::create([
                        'user_id' => $userId,
                        'reservation_id' => $reservation->id,
                        'code' => (string) random_int(100000, 999999),
                        'total_price' => $reservation->total_price,
                        'status' => 'pending_payment',
                        'payment_method' => 'BANK',
                        'table_number' => $reservation->table_id,
                        'name' => $reservation->full_name,
                        'phone' => $reservation->phone,
                        'notes' => $request->input('order_notes'),
                    ]);

                    foreach ($cartItems as $item) {
                        $menu = $menus->get($item->menu_id);
                        $menu->stock = (int) $menu->stock - (int) $item->quantity;
                        $menu->save();
                    }
                } elseif ($order && !in_array($order->status, ['cancelled', 'paid', 'completed'], true)) {
                    $order->update([
                        'total_price' => $reservation->total_price,
                        'status' => 'pending_payment',
                        'table_number' => $reservation->table_id,
                    ]);
                } elseif ($order && in_array($order->status, ['cancelled', 'paid', 'completed'], true)) {
                    throw new \DomainException('Đơn hàng liên kết đã được xử lý. Vui lòng liên hệ nhân viên.');
                }

                // Ghi nhận khách đã gửi biên lai -> chờ nhân viên xác nhận.
                // Xóa kết quả đối chiếu cũ (nếu có) để đơn bắt đầu ở trạng thái "chờ xác nhận".
                $submittedAt = now();
                $reservation->payment_status = 'deposit_submitted';
                $reservation->deposit_submitted_at = $submittedAt;
                $reservation->deposit_check_status = null;
                $reservation->deposit_check_note = null;
                $reservation->deposit_checked_at = null;
                $reservation->deposit_checked_by = null;
                $reservation->save();
                $table->update(['status' => 'reserved']);

                // Lưu liên kết ảnh biên lai với đơn đặt bàn (cùng giao dịch với việc gửi cọc)
                \App\Models\ReservationReceipt::create([
                    'reservation_id' => $reservation->id,
                    'uploaded_by'    => $userId,
                    'disk'           => 'local',
                    'path'           => $receiptPath,
                    'original_name'  => \Illuminate\Support\Str::limit($receiptFile->getClientOriginalName(), 200, ''),
                    'mime_type'      => $receiptFile->getMimeType() ?: 'image/jpeg',
                    'size'           => $receiptFile->getSize(),
                ]);

                if ($order) {
                    $items->syncCaches($reservation);
                }

                Cart::where('user_id', $userId)->delete();

                return $reservation;
            });
        } catch (\DomainException $e) {
            \Illuminate\Support\Facades\Storage::disk('local')->delete($receiptPath);

            return redirect()->back()->with('error', $e->getMessage());
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Storage::disk('local')->delete($receiptPath);
            throw $e;
        }

        session()->forget('cart');

        return redirect()->route('orders.history')->with(
            'success',
            'Đã gửi biên lai. Đơn đặt bàn đang chờ nhân viên xác nhận thanh toán.'
        );
    }


public function history()
{
    // Lấy danh sách đơn hàng của người dùng đang đăng nhập
    // Sắp xếp theo thời gian mới nhất
    $orders = \App\Models\Order::where('user_id', auth()->id())->get();
    return view('customer.cart.history', compact('orders')); // Dấu chấm đại diện cho thư mục cart/
}
/**
     * CẬP NHẬT SỐ LƯỢNG (KHI KHÁCH BẤM +/-)
     */
   public function update(Request $request)
{
    $data = $request->validate([
        'id' => ['required', 'integer', 'exists:menus,id'],
        'quantity' => ['required', 'integer', 'min:0', 'max:50'],
    ]);
    $userId = auth()->id();
    try {
        DB::transaction(function () use ($data, $userId) {
            \App\Models\User::whereKey($userId)->lockForUpdate()->firstOrFail();
            $this->assertCartEditable($userId);
            $menu = Menu::with('recipe.items.ingredient')
                ->whereKey($data['id'])
                ->lockForUpdate()
                ->firstOrFail();

            app(\App\Services\MenuAvailabilityService::class)->attachAvailability(collect([$menu]));
            $quantity = (int) $data['quantity'];
            $availableQty = (int) ($menu->available_quantity ?? 0);
            if ($quantity > $availableQty) {
                throw new \DomainException("Món '{$menu->name}' hiện chỉ còn {$availableQty} phần.");
            }

            $item = Cart::where('user_id', $userId)->where('menu_id', $menu->id)->lockForUpdate()->first();
            if ($quantity === 0) {
                $item?->delete();
            } elseif ($item) {
                $item->update(['quantity' => $quantity]);
            }
            $this->syncCustomerCartToStaff($userId);
        });
    } catch (\DomainException $e) {
        return response()->json(['success' => false, 'message' => $e->getMessage()], 422);
    }

    return response()->json(['success' => true]);
}

    /**
     * XÓA MÓN ĂN (KHI KHÁCH BẤM NÚT THÙNG RÁC)
     */
    public function remove($id)
    {
        $userId = auth()->id();
        try {
            DB::transaction(function () use ($id, $userId) {
                \App\Models\User::whereKey($userId)->lockForUpdate()->firstOrFail();
                $this->assertCartEditable($userId);
                Cart::where('user_id', $userId)->where('menu_id', $id)->delete();
                $this->syncCustomerCartToStaff($userId);
            });
        } catch (\DomainException $e) {
            return redirect()->back()->with('error', $e->getMessage());
        }

        // Xóa luôn session phụ trợ (nếu có dùng để hiển thị icon giỏ hàng)
        $cart = session()->get('cart', []);
        if(isset($cart[$id])) { unset($cart[$id]); }
        session()->put('cart', $cart);

        return redirect()->back()->with('success', 'Đã xóa món ăn khỏi giỏ hàng!');
    }

    private function assertCartEditable(int $userId): void
    {
        $reservation = Reservation::where('user_id', $userId)
            ->where('status', 'pending_deposit')
            ->latest('id')
            ->lockForUpdate()
            ->first();

        if ($reservation && $reservation->payment_status !== 'unpaid') {
            throw new \DomainException('Bạn đã gửi xác nhận chuyển khoản. Không thể chỉnh sửa món trong yêu cầu này.');
        }
    }

    /**
     * HÀM TIỆN ÍCH: ĐỒNG BỘ TỪ GIỎ HÀNG KHÁCH -> MÀN HÌNH NHÂN VIÊN
     */
    /**
     * HÀM TIỆN ÍCH: ĐỒNG BỘ TỪ GIỎ HÀNG KHÁCH -> MÀN HÌNH NHÂN VIÊN & DATABASE CHUẨN
     */
    private function syncCustomerCartToStaff($userId)
    {
        $cartItems = Cart::where('user_id', $userId)->lockForUpdate()->get();
        $menus = Menu::whereIn('id', $cartItems->pluck('menu_id')->unique())
            ->lockForUpdate()
            ->get()
            ->keyBy('id');
        $reservation = Reservation::where('user_id', $userId)
            ->where('status', 'pending_deposit')
            ->latest('id')
            ->lockForUpdate()
            ->first();

        if ($reservation) {
            if ($reservation->payment_status !== 'unpaid') {
                throw new \DomainException('Bạn đã gửi xác nhận chuyển khoản. Không thể chỉnh sửa món trong yêu cầu này.');
            }

            $wanted = [];
            foreach ($cartItems as $item) {
                if (!$menus->has($item->menu_id)) {
                    throw new \DomainException('Một món trong giỏ không còn tồn tại. Vui lòng cập nhật giỏ hàng.');
                }
                $wanted[(int) $item->menu_id] = (int) $item->quantity;
            }

            $itemService = app(\App\Services\ReservationItemService::class);
            $itemService->syncCustomerCart($reservation, $wanted, $userId);
            $reservation->refresh();
            $reservation->deposit_amount = Reservation::calcDeposit($itemService->total($reservation));
            $reservation->save();
        }
    }
public function depositStatus($id)
{
    $userId = auth()->id();
    $reservation = Reservation::where('user_id', $userId)->findOrFail($id);

    $timeoutMinutes = (int) config('booking.deposit_timeout_minutes', 30); // 30 phút đặt cọc
    $isExpired = false;

    if (
        $reservation->status === 'pending_deposit'
        && $reservation->payment_status === 'unpaid'
        && $reservation->created_at->copy()->addMinutes($timeoutMinutes)->lte(now())
    ) {
        DB::transaction(function () use ($reservation, &$isExpired) {
            $locked = Reservation::lockForUpdate()->find($reservation->id);
            if (
                !$locked
                || $locked->status !== 'pending_deposit'
                || $locked->payment_status !== 'unpaid'
            ) {
                return;
            }

            $locked->status = 'cancelled';
            $locked->cancellation_status = 'expired';
            $locked->cancel_type = 'unpaid';
            $locked->cancelled_at = now();
            $locked->cancellation_reason = 'Hết hạn thanh toán cọc'; // tùy chọn, nếu muốn hiện thêm dòng Lý do
            $locked->save();

            $hasOtherActive = Reservation::where('table_id', $locked->table_id)
                ->where('id', '!=', $locked->id)
                ->whereIn('status', ['pending_deposit', 'confirmed', 'arrived', 'serving', 'ready', 'served'])
                ->exists();

            if (!$hasOtherActive) {
                \App\Models\Table::where('id', $locked->table_id)
                    ->where('status', 'reserved')
                    ->update(['status' => 'empty']);
            }

            Order::where('reservation_id', $locked->id)
                ->whereIn('status', ['pending', 'pending_payment'])
                ->update(['status' => 'cancelled']);

            $isExpired = true;
        });

        $reservation->refresh();
    }

    $isPaid = $reservation->payment_status === 'deposit_paid'
        && in_array($reservation->status, ['confirmed', 'arrived', 'ready', 'served', 'paid_cash', 'paid_transfer', 'completed'], true);

    if ($isPaid) {
        Cart::where('user_id', $userId)->delete();
        session()->forget('cart');
    }

    return response()->json([
        'paid'           => $isPaid,
        'expired'        => $isExpired || $reservation->cancellation_status === 'expired',
        'payment_status' => $reservation->payment_status,
        'status'         => $reservation->status,
        'redirect_url'   => route('orders.history'),
    ]);
}
public function simulateDeposit($id)
{
    abort_unless(config('services.bank.allow_simulate'), 403, 'Chế độ mô phỏng đang tắt.');

    $reservation = Reservation::where('user_id', auth()->id())->findOrFail($id);
    $amount      = (int) $reservation->deposit_amount;
    $fakeTxCode  = 'SIM-COC-' . now()->format('YmdHis') . '-' . random_int(100, 999);
    $content     = 'COC' . str_pad($reservation->id, 5, '0', STR_PAD_LEFT);

    try {
        $result = app(\App\Http\Controllers\PaymentWebhookController::class)->processTransfer(
            $fakeTxCode,
            $amount,
            $content,
            'Mô phỏng tự động xác nhận tiền cọc (demo đồ án).'
        );
    } catch (\DomainException $e) {
        return response()->json(['success' => false, 'message' => $e->getMessage()], 422);
    }

    return response()->json([
        'success'          => true,
        'transaction_code' => $fakeTxCode,
        'message'          => $result['message'] ?? 'Đã giả lập đặt cọc thành công.',
    ]);
}
}
<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\Order;
use App\Models\Menu;
use App\Models\Reservation;
use App\Models\User;
use App\Models\Role;
use Carbon\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use App\Models\OrderItem;
use App\Models\ReservationItem;

class AdminController extends Controller
{
    public function __construct()
    {
        // Chỉ cần auth — việc kiểm tra role:2 đã được xử lý ở routes/web.php
        $this->middleware('auth');
    }

    public function index()
    {
        app(\App\Services\ReservationCancellationService::class)->scanNoShows();
        $reservations = Reservation::with(['user', 'table'])->latest()->get();
        $orders       = Order::with('user')->latest()->get();
        $menus        = Menu::all();

        // Đơn đã hủy (kể cả đơn đặt bàn được hoàn cọc) KHÔNG tính vào doanh thu.
        $totalRevenue = Order::where('status', '!=', 'cancelled')->sum('total_price');
        $totalToday   = Order::where('status', '!=', 'cancelled')->whereDate('created_at', today())->sum('total_price');
        $totalMonth   = Order::where('status', '!=', 'cancelled')->whereMonth('created_at', now()->month)->sum('total_price');

        // Doanh thu phạt cọc (hủy muộn / khách không đến): nhà hàng giữ 100% tiền cọc.
        $forfeitedTotal = (int) Reservation::forfeited()->sum('deposit_amount');
        $forfeitedToday = (int) Reservation::forfeited()->whereDate('forfeited_at', today())->sum('deposit_amount');

        // ── MÓN BÁN CHẠY NHẤT ──────────────────────────────────────────────
        // Dùng CHUNG một hàm với trang khách (App\Support\BestSellers) để hai nơi luôn khớp nhau:
        // chỉ tính món của đơn khách ĐÃ THANH TOÁN phần còn lại. Admin luôn tính mới (fresh = true), không qua cache.
        $ranking   = \App\Support\BestSellers::ranking(5, true);
        $topMenus  = Menu::whereIn('id', array_keys($ranking))->get()->keyBy('id');
        $topDishes = collect($ranking)->map(fn ($qty, $menuId) => [
            'name' => $topMenus[$menuId]->name ?? ('Món #' . $menuId),
            'qty'  => (int) $qty,
            'menu' => $topMenus[$menuId] ?? null,
        ])->values();

        // Thống kê nhanh trạng thái đặt bàn
        $stats = [
            'pending'   => $reservations->where('status', 'pending')->count(),
            'confirmed' => $reservations->where('status', 'confirmed')->count(),
            'serving'   => $reservations->where('status', 'serving')->count(),
            'completed' => $reservations->where('status', 'completed')->count(),
        ];

        // 🟢 1. Xác định thứ hôm nay (T2 -> CN)
        $dayMap = [
            Carbon::MONDAY    => 'T2',
            Carbon::TUESDAY   => 'T3',
            Carbon::WEDNESDAY => 'T4',
            Carbon::THURSDAY  => 'T5',
            Carbon::FRIDAY    => 'T6',
            Carbon::SATURDAY  => 'T7',
            Carbon::SUNDAY    => 'CN',
        ];
        $todayKey = $dayMap[Carbon::now()->dayOfWeek] ?? 'T2';

        // 🟢 2. Lấy toàn bộ danh sách nhân sự (Staff và Chef)
        $employees = User::whereIn('role_id', [Role::STAFF, Role::CHEF])
            ->orWhereIn('role', ['staff', 'chef'])
            ->get();

        $todayStaffOnDuty = 0;
        $todayChefOnDuty  = 0;
        $shiftDetails = [
            'staff' => ['morning' => 0, 'afternoon' => 0, 'full' => 0],
            'chef'  => ['morning' => 0, 'afternoon' => 0, 'full' => 0],
        ];

        // Mảng chứa thông tin chi tiết phục vụ hiển thị Modal
        $staffListToday = [];
        $chefListToday  = [];

        // Tên ca kèm giờ (hiển thị trong modal danh sách nhân viên trực hôm nay), lấy từ config/shifts.php
        $shiftNames = \App\Support\ShiftSchedule::names();

        // 🟢 3. Lọc người có lịch trực hôm nay (loại bỏ 'off')
        foreach ($employees as $emp) {
            $userShifts = $emp->shifts ?? [];
            $shiftToday = $userShifts[$todayKey] ?? 'off';

            if ($shiftToday !== 'off') {
                $isChef = ($emp->role_id == Role::CHEF || $emp->role === 'chef');

                $empData = [
                    'name'       => $emp->name,
                    'email'      => $emp->email,
                    'phone'      => $emp->phone ?? '—',
                    'shift_code' => $shiftToday,
                    'shift_name' => $shiftNames[$shiftToday] ?? $shiftToday,
                ];

                if ($isChef) {
                    $todayChefOnDuty++;
                    if (isset($shiftDetails['chef'][$shiftToday])) {
                        $shiftDetails['chef'][$shiftToday]++;
                    }
                    $chefListToday[] = $empData;
                } else {
                    $todayStaffOnDuty++;
                    if (isset($shiftDetails['staff'][$shiftToday])) {
                        $shiftDetails['staff'][$shiftToday]++;
                    }
                    $staffListToday[] = $empData;
                }
            }
        }

        // Lưu ý: View hiển thị là admin.index
        return view('admin.index', compact(
            'reservations',
            'orders',
            'menus',
            'topDishes',
            'totalRevenue',
            'totalToday',
            'totalMonth',
            'forfeitedTotal',
            'forfeitedToday',
            'stats',
            'todayKey',
            'todayStaffOnDuty',
            'todayChefOnDuty',
            'shiftDetails',
            'staffListToday',
            'chefListToday'
        ));
    }

    public function updateStock(Request $request, Menu $menu)
    {
        $request->validate(['stock' => 'required|integer|min:0']);
        $menu->update(['stock' => $request->stock]);
        return redirect()->back()->with('success', 'Cập nhật stock thành công.');
    }

    public function updateOrderStatus(Request $request, Order $order)
    {
        $request->validate(['status' => 'required|in:pending,serving,paid']);
        $order->update(['status' => $request->status]);
        return redirect()->back()->with('success', 'Cập nhật trạng thái đơn hàng thành công.');
    }
}
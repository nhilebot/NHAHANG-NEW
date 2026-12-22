<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\Order;
use App\Models\Menu;
use App\Models\Reservation;
use App\Models\User;
use App\Models\Role;
use App\Models\Table;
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
        Table::releaseExpiredCleaning();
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

        // ── Ba khối tổng quan: đặt bàn, trạng thái bàn, nhân viên ──
        $reservationSummary = $this->reservationSummary($reservations);
        $tableSummary       = $this->tableSummary($reservations);

        $chefTotal = $employees->filter(fn ($e) => $e->role_id == Role::CHEF || $e->role === 'chef')->count();
        $staffSummary = [
            'total'       => $employees->count(),
            'staff'       => $employees->count() - $chefTotal,
            'chef'        => $chefTotal,
            'staffOnDuty' => $todayStaffOnDuty,
            'chefOnDuty'  => $todayChefOnDuty,
            'list'        => array_merge(
                array_map(fn ($e) => $e + ['role' => 'Phục vụ'], $staffListToday),
                array_map(fn ($e) => $e + ['role' => 'Đầu bếp'], $chefListToday)
            ),
        ];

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
            'chefListToday',
            'reservationSummary',
            'tableSummary',
            'staffSummary'
        ));
    }

    /** Số lượng đặt bàn theo nhóm trạng thái. */
    private function reservationSummary($reservations): array
    {
        $today = now(config('booking.timezone', 'Asia/Ho_Chi_Minh'))->toDateString();

        $groups = [
            ['Chờ xác nhận cọc', ['pending_deposit'], '#d97706'],
            ['Đã xác nhận', ['pending', 'confirmed'], '#2563eb'],
            ['Đang phục vụ', ['arrived', 'serving', 'ready', 'served'], '#7c3aed'],
            ['Đã thanh toán', ['paid_cash', 'paid_transfer', 'completed'], '#059669'],
            ['Đã hủy', ['cancelled'], '#dc2626'],
        ];

        return [
            'total'  => $reservations->count(),
            // Đặt bàn có giờ hẹn hôm nay, không tính đơn đã hủy
            'today'  => $reservations->filter(fn ($r) => $r->status !== 'cancelled'
                && $r->reservation_date?->toDateString() === $today)->count(),
            'groups' => array_map(fn ($g) => [
                'label' => $g[0],
                'count' => $reservations->whereIn('status', $g[1])->count(),
                'color' => $g[2],
            ], $groups),
        ];
    }

    /** Trạng thái hiện tại của từng bàn, kèm lượt đặt đang giữ bàn (nếu có). */
    private function tableSummary($reservations): array
    {
        $labels = [
            'empty'    => ['Trống', '#059669'],
            'reserved' => ['Đã đặt', '#d97706'],
            'occupied' => ['Có khách', '#dc2626'],
            'serving'  => ['Đang phục vụ', '#7c3aed'],
            'cleaning' => ['Đang dọn', '#0891b2'],
        ];

        $holding = $reservations
            ->whereIn('status', Reservation::TABLE_HOLDING_STATUSES)
            ->sortBy(fn ($r) => $r->reservation_date?->toDateString() . ' ' . $r->reservation_time)
            ->groupBy('table_id');

        $tables = Table::orderBy('id')->get();

        $items = $tables->map(function ($table) use ($labels, $holding) {
            [$label, $color] = $labels[$table->status] ?? [ucfirst((string) $table->status), '#64748b'];
            $res = $table->status === 'empty' ? null : $holding->get($table->id)?->first();

            return [
                'name'     => $table->name,
                'capacity' => $table->capacity,
                'status'   => $table->status,
                'label'    => $label,
                'color'    => $color,
                'note'     => $res
                    ? $res->full_name . ' • ' . substr((string) $res->reservation_time, 0, 5)
                        . ' ' . $res->reservation_date?->format('d/m')
                    : '',
            ];
        })->all();

        $groups = [];
        foreach ($labels as $status => [$label, $color]) {
            $count = $tables->where('status', $status)->count();
            // "Đang phục vụ" chỉ hiện khi thực sự có bàn ở trạng thái này
            if ($status !== 'serving' || $count > 0) {
                $groups[] = ['label' => $label, 'count' => $count, 'color' => $color];
            }
        }

        return ['total' => $tables->count(), 'groups' => $groups, 'items' => $items];
    }
}
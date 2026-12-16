<?php

namespace App\Http\Controllers;

use App\Models\Bill;
use App\Models\Reservation;

class AdminBillController extends Controller
{
    public function index()
    {
        // Lấy hóa đơn thật từ bảng bills.
        $bills = Bill::with([
                'reservation.user',
                'reservation.table',
            ])
            ->latest('issued_at')
            ->paginate(15);

        // Doanh thu hóa đơn phát hành trong ngày.
        $todayRevenue = Bill::whereDate('issued_at', today())
            ->sum('total_amount');

        // Tổng doanh thu hóa đơn.
        $totalRevenue = Bill::sum('total_amount');

        // Tiền cọc bị mất được thống kê riêng, không cộng vào doanh thu hóa đơn.
        $forfeitedToday = (int) Reservation::forfeited()
            ->whereDate('forfeited_at', today())
            ->sum('deposit_amount');

        $forfeitedTotal = (int) Reservation::forfeited()
            ->sum('deposit_amount');

        return view('admin.bills.index', compact(
            'bills',
            'todayRevenue',
            'totalRevenue',
            'forfeitedToday',
            'forfeitedTotal'
        ));
    }

   public function show($id)
{
    $bill = Bill::with([
        'reservation.user',
        'reservation.table',
        'reservation.orderItems',
        'payments',
    ])->findOrFail($id);

    $reservation = $bill->reservation;

    $total = (int) $bill->subtotal;
    $discount = (int) $bill->discount_amount;
    $payable = (int) $bill->total_amount;
    $deposit = (int) $bill->deposit_amount;

    // Giao dịch thanh toán cuối buổi.
    $finalPayment = $bill->payments
        ->where('payment_type', 'final')
        ->where('status', 'completed')
        ->sortByDesc('paid_at')
        ->first();

    // Tổng tiền thanh toán cuối buổi lấy từ bảng payments.
    $remaining = (int) $bill->payments
        ->where('payment_type', 'final')
        ->where('status', 'completed')
        ->sum('amount');

    // Danh sách món thực tế đã được đưa vào đơn hàng.
    $itemsList = $reservation->orderItems;

    return view('admin.bills.show', compact(
        'bill',
        'reservation',
        'total',
        'deposit',
        'remaining',
        'discount',
        'payable',
        'finalPayment',
        'itemsList'
    ));
}
}

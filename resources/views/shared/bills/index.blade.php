
@extends('layouts.admin')

@section('page_title', 'Quản lý hóa đơn')
@section('topbar_title', 'Quản lý hóa đơn')

@section('admin_content')

<div class="card">
    <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:20px;">
        <h2>📄 Danh sách hóa đơn</h2>
    </div>

    @if(auth()->user()->role_id == 2)
        <div style="display:flex;flex-wrap:wrap;gap:20px;margin-bottom:20px;">
            <div class="stat-box">
                <h4>💰 Doanh thu hôm nay</h4>
                <p>{{ number_format($todayRevenue ?? 0) }}đ</p>
            </div>

            <div class="stat-box">
                <h4>🏦 Tổng doanh thu</h4>
                <p>{{ number_format($totalRevenue ?? 0) }}đ</p>
            </div>

            <div class="stat-box">
                <h4>🚫 Phạt cọc hôm nay</h4>
                <p>{{ number_format($forfeitedToday ?? 0) }}đ</p>
            </div>

            <div class="stat-box">
                <h4>🚫 Tổng phạt cọc (hủy muộn / no-show)</h4>
                <p>{{ number_format($forfeitedTotal ?? 0) }}đ</p>
            </div>
        </div>
    @endif

    <table class="table">
        <thead>
            <tr>
                <th>Mã HĐ</th>
                <th>Khách</th>
                <th>Bàn</th>
                <th>Tổng tiền</th>
                <th>Trạng thái</th>
                <th>Ngày</th>
                <th>Xem</th>
            </tr>
        </thead>

        <tbody>
            @forelse($bills as $bill)
                <tr>
                    <td>{{ $bill->bill_code }}</td>

                    <td>{{ $bill->reservation->user->name ?? '---' }}</td>

                    <td>{{ $bill->reservation->table->name ?? '---' }}</td>

                    <td>{{ number_format($bill->total_amount) }}đ</td>

                    <td>
                        {{ $bill->payment_status === 'paid'
                            ? 'Đã thanh toán'
                            : $bill->payment_status }}
                    </td>

                    <td>
                        {{ optional($bill->issued_at)->format('d/m/Y H:i') ?? '---' }}
                    </td>

                    <td>
                        @if(auth()->user()->role_id == 3)
                            <a href="{{ route('staff.bills.show', $bill->id) }}"
                               class="btn btn-primary btn-sm">
                                Chi tiết
                            </a>
                        @else
                            <a href="{{ route('admin.bills.show', $bill->id) }}"
                               class="btn btn-primary btn-sm">
                                Chi tiết
                            </a>
                        @endif
                    </td>
                </tr>
            @empty
                <tr>
                    <td colspan="7" style="text-align:center;">
                        Chưa có hóa đơn
                    </td>
                </tr>
            @endforelse
        </tbody>
    </table>

    <div style="margin-top:20px;">
        {{ $bills->links() }}
    </div>
</div>

@push('styles')
<link rel="stylesheet" href="{{ asset('css/shared/bills-index.css') }}?v=1">
@endpush

@endsection
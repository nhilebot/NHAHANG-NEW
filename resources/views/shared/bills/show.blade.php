
@extends('layouts.admin')

@section('page_title', 'Chi tiết hóa đơn')
@section('topbar_title', 'Chi tiết hóa đơn')

@section('admin_content')

<link rel="stylesheet" href="{{ asset('css/shared/admin-bill.css') }}?v=1">

<div class="bill-wrapper screen-only">

    {{-- HEADER --}}
    <div class="bill-header">
        <div>
            <h1>Hóa đơn {{ $bill->bill_code }}</h1>
            <p>
                Ngày thanh toán:
                {{ optional($bill->issued_at)->format('d/m/Y H:i') ?? '---' }}
            </p>
        </div>

        <div class="status-badge s-{{ $reservation->status }}">
            @php
                $statusText = match($reservation->status) {
                    'pending' => 'Chờ xác nhận',
                    'pending_deposit' => 'Chờ xác nhận cọc',
                    'confirmed' => 'Đã xác nhận',
                    'arrived' => 'Khách đã đến',
                    'serving' => 'Đang phục vụ',
                    'served' => 'Đã phục vụ',
                    'paid_cash' => 'Đã thanh toán tiền mặt',
                    'paid_transfer' => 'Đã chuyển khoản',
                    'completed' => 'Hoàn tất',
                    'cancelled' => 'Đã hủy',
                    default => $reservation->status
                };
            @endphp

            {{ $statusText }}
        </div>
    </div>

    {{-- THÔNG TIN KHÁCH HÀNG VÀ BÀN --}}
    <div class="info-grid">

        <div class="info-card">
            <h3>Thông tin khách hàng</h3>

            <div class="info-item">
                <span>Họ tên</span>
                <strong>{{ $reservation->user->name ?? $reservation->full_name ?? '---' }}</strong>
            </div>

            <div class="info-item">
                <span>Email</span>
                <strong>{{ $reservation->user->email ?? '---' }}</strong>
            </div>
        </div>

        <div class="info-card">
            <h3>Thông tin bàn</h3>

            <div class="info-item">
                <span>Số bàn</span>
                <strong>{{ $reservation->table->name ?? '---' }}</strong>
            </div>

            <div class="info-item">
                <span>Trạng thái</span>
                <strong>{{ $statusText }}</strong>
            </div>
        </div>

    </div>

   
{{-- DANH SÁCH MÓN ĂN --}}
<div class="food-card">
    <h3>Danh sách món ăn</h3>

    <div class="food-scroll">
        <table class="food-table">
            <thead>
                <tr>
                    <th>Món ăn</th>
                    <th class="ctr">SL</th>
                    <th class="num">Giá</th>
                    <th class="num">Thành tiền</th>
                </tr>
            </thead>

            

<tbody>
    @foreach($itemsList as $item)
        <tr>
            <td>{{ $item->product_name ?? 'Món ăn' }}</td>
            <td class="n">{{ $item->quantity ?? 0 }}</td>
            <td class="n">
                {{ number_format($item->price ?? 0, 0, ',', '.') }}đ
            </td>
            <td class="n">
                {{ number_format(
                    ($item->quantity ?? 0) * ($item->price ?? 0),
                    0,
                    ',',
                    '.'
                ) }}đ
            </td>
        </tr>
    @endforeach
</tbody>


        </table>
    </div>
</div>


    {{-- CHI TIẾT THANH TOÁN --}}
    <div class="pay-card">
        <h3>Chi tiết thanh toán</h3>

        <div class="pay-row">
            <span>Tổng giá trị hóa đơn</span>
            <strong>{{ number_format($total, 0, ',', '.') }}đ</strong>
        </div>

        @if($discount > 0)
            <div class="pay-row discount">
                <span>
                    Khuyến mãi
                    @if($reservation->promotion_code)
                        <small>· {{ $reservation->promotion_code }}</small>
                    @endif
                </span>
                <strong>− {{ number_format($discount, 0, ',', '.') }}đ</strong>
            </div>
        @endif

        <div class="pay-row deposit">
            <span>
                Đã thu trước (tiền đặt cọc)

                @if($reservation->deposit_paid_at)
                    <small>
                        · {{ $reservation->deposit_paid_at->format('d/m/Y H:i') }}
                    </small>
                @endif
            </span>

            <strong>− {{ number_format($deposit, 0, ',', '.') }}đ</strong>
        </div>

        <div class="pay-row">
            <span>
                Thanh toán cuối buổi ăn
               <small>
    · {{ $finalPayment?->payment_method === 'transfer'
        ? 'Chuyển khoản'
        : ($finalPayment?->payment_method === 'cash' ? 'Tiền mặt' : '—') }}

    @if($finalPayment?->paid_at)
        · {{ $finalPayment->paid_at->format('d/m/Y H:i') }}
    @endif
</small>
            </span>

            <strong>{{ number_format($remaining, 0, ',', '.') }}đ</strong>
        </div>
    </div>

    {{-- TỔNG TIỀN --}}
    <div class="total-card">
        <div>
            <p>Khách thanh toán cuối buổi</p>

            <h2>{{ number_format($remaining, 0, ',', '.') }}đ</h2>

            <p class="total-formula">
                = {{ number_format($total, 0, ',', '.') }}đ
                @if($discount > 0)
                    − {{ number_format($discount, 0, ',', '.') }}đ khuyến mãi
                @endif
                − {{ number_format($deposit, 0, ',', '.') }}đ đã cọc
            </p>
        </div>
    </div>

    {{-- ACTION --}}
    <div class="action-bar">

        @if(auth()->user()->role_id == 3)
            <a href="{{ route('staff.bills.index') }}" class="btn-back">
                Quay lại danh sách
            </a>
        @else
            <a href="{{ route('admin.bills.index') }}" class="btn-back">
                Quay lại danh sách
            </a>
        @endif

        <button onclick="window.print()" class="btn-print">
            In hóa đơn
        </button>

    </div>
</div>

{{-- BẢN IN --}}
@php
    $methodText = $finalPayment?->payment_method === 'transfer'
        ? 'Chuyển khoản'
        : ($finalPayment?->payment_method === 'cash' ? 'Tiền mặt' : '—');

    $paidAt = $finalPayment?->paid_at ?? $bill->issued_at;
@endphp

<div class="receipt print-only">
    <div class="r-head">
        <h1>{{ config('app.name', 'Nhà hàng') }}</h1>
        <p>Hóa đơn thanh toán</p>
        <p>Số: {{ $bill->bill_code }}</p>
    </div>

    <div class="r-meta">
        <div>
            <span>Khách hàng:</span>
            {{ $reservation->user->name ?? $reservation->full_name ?? '---' }}
        </div>

        <div>
            <span>Bàn:</span>
            {{ $reservation->table->name ?? '---' }}
        </div>

        <div>
            <span>Ngày thanh toán:</span>
            {{ optional($paidAt)->format('d/m/Y H:i') ?? '---' }}
        </div>

        <div>
            <span>Hình thức:</span>
            {{ $methodText }}
        </div>
    </div>

    <table class="r-table">
        <thead>
            <tr>
                <th>Món</th>
                <th class="n">SL</th>
                <th class="n">Đơn giá</th>
                <th class="n">Thành tiền</th>
            </tr>
        </thead>

              <tbody>
            @foreach($itemsList as $item)
                <tr>
                    <td>{{ $item->product_name ?? 'Món ăn' }}</td>
                    <td class="n">{{ $item->quantity ?? 0 }}</td>
                    <td class="n">
                        {{ number_format($item->price ?? 0, 0, ',', '.') }}đ
                    </td>
                    <td class="n">
                        {{ number_format(($item->quantity ?? 0) * ($item->price ?? 0), 0, ',', '.') }}đ
                    </td>
                </tr>
            @endforeach
        </tbody>
    </table>

    <div class="r-sum">
        <div>
            <span>Tổng cộng</span>
            <b>{{ number_format($total, 0, ',', '.') }}đ</b>
        </div>

        @if($discount > 0)
            <div>
                <span>Khuyến mãi</span>
                <b>− {{ number_format($discount, 0, ',', '.') }}đ</b>
            </div>
        @endif

        <div>
            <span>Đã thanh toán trước (tiền đặt cọc)</span>
            <b>− {{ number_format($deposit, 0, ',', '.') }}đ</b>
        </div>

        <div class="grand">
            <span>Còn phải thanh toán</span>
            <b>{{ number_format($remaining, 0, ',', '.') }}đ</b>
        </div>
    </div>

    <p class="r-foot">Cảm ơn quý khách – Hẹn gặp lại!</p>
</div>

@endsection

@extends('layouts.admin')

@section('page_title', 'Lượt dùng mã ' . $promotion->code)
@section('topbar_title', 'Lượt dùng mã khuyến mãi')

@section('admin_content')
@php
    // 'u:12' -> "Tài khoản #12" | 'p:0901234567' -> "SĐT 0901234567" | 'r:5' -> "Đơn cũ #5"
    $who = function ($key) {
        $type = substr((string) $key, 0, 1);
        $val  = substr((string) $key, 2);
        return match ($type) {
            'u'     => 'Tài khoản #' . $val,
            'p'     => 'SĐT ' . $val,
            default => 'Đơn #' . $val,
        };
    };
@endphp

<style>
    .pu-card { background:#fff; border-radius:12px; padding:28px; box-shadow:0 10px 30px rgba(0,0,0,.05); margin-bottom:22px; }
    .pu-head { display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:12px; margin-bottom:6px; }
    .pu-code { font-family:monospace; font-weight:800; background:#FFFBEB; color:#92400E; padding:3px 10px; border-radius:6px; }
    .pu-stats { display:flex; gap:14px; flex-wrap:wrap; margin:14px 0 4px; }
    .pu-stat { background:#F8FAFC; border:1px solid #E2E8F0; border-radius:10px; padding:10px 16px; font-size:13px; color:#64748b; }
    .pu-stat b { display:block; font-size:18px; color:#0f172a; }
    .pu-table { width:100%; border-collapse:collapse; }
    .pu-table th { text-align:left; font-size:12px; text-transform:uppercase; letter-spacing:.04em; color:#64748b; padding:10px 8px; border-bottom:2px solid #E2E8F0; }
    .pu-table td { padding:11px 8px; border-bottom:1px solid #F1F5F9; font-size:14px; }
    .pu-sub { color:#94a3b8; font-size:12px; }
    .pu-btn { padding:9px 16px; border-radius:8px; background:#F1F5F9; color:#334155; font-weight:700; text-decoration:none; font-size:13px; }
    .pu-full { color:#B45309; font-weight:700; }
    .table-scroll { overflow-x:auto; }
</style>

<div class="pu-card">
    <div class="pu-head">
        <h2 style="margin:0;">🎟️ Lượt dùng mã <span class="pu-code">{{ $promotion->code }}</span></h2>
        <a href="{{ route('admin.promotions.index') }}" class="pu-btn">← Quay lại</a>
    </div>
    <div class="pu-sub">{{ $promotion->name }}</div>

    <div class="pu-stats">
        <div class="pu-stat">Tổng lượt đã dùng
            <b>{{ $promotion->used_count }}{{ $promotion->usage_limit ? ' / ' . $promotion->usage_limit : ' / ∞' }}</b></div>
        <div class="pu-stat">Giới hạn mỗi tài khoản
            <b>{{ $promotion->per_user_limit_text }}</b></div>
        <div class="pu-stat">Số khách đã dùng
            <b>{{ $perCustomer->count() }}</b></div>
        <div class="pu-stat">Tổng tiền đã giảm
            <b>{{ number_format($perCustomer->sum('total_discount'), 0, ',', '.') }}đ</b></div>
    </div>
</div>

<div class="pu-card">
    <h3 style="margin-top:0;">Theo từng khách</h3>
    <div class="table-scroll">
    <table class="pu-table">
        <thead><tr><th>Khách</th><th>Nhận diện</th><th>Số lượt đã dùng</th><th>Tiền đã giảm</th></tr></thead>
        <tbody>
        @forelse ($perCustomer as $c)
            <tr>
                <td>{{ $c->name ?: '—' }}@if($c->phone)<div class="pu-sub">{{ $c->phone }}</div>@endif</td>
                <td>{{ $who($c->customer_key) }}</td>
                <td>
                    {{ $c->times }} / {{ $promotion->per_user_limit }}
                    @if($c->times >= $promotion->per_user_limit)<span class="pu-full">· đã hết lượt</span>@endif
                </td>
                <td>{{ number_format($c->total_discount, 0, ',', '.') }}đ</td>
            </tr>
        @empty
            <tr><td colspan="4" style="text-align:center;color:#94a3b8;padding:30px;">Chưa có ai dùng mã này.</td></tr>
        @endforelse
        </tbody>
    </table>
    </div>
</div>

<div class="pu-card">
    <h3 style="margin-top:0;">Chi tiết từng lượt</h3>
    <div class="table-scroll">
    <table class="pu-table">
        <thead><tr><th>Thời gian</th><th>Đơn đặt bàn</th><th>Khách</th><th>Nhận diện</th><th>Giảm</th></tr></thead>
        <tbody>
        @forelse ($usages as $u)
            <tr>
                <td>{{ optional($u->used_at)->format('d/m/Y H:i') }}</td>
                <td>#{{ $u->reservation_id }}</td>
                <td>{{ $u->reservation->full_name ?? '—' }}@if(!empty($u->reservation->phone))<div class="pu-sub">{{ $u->reservation->phone }}</div>@endif</td>
                <td>{{ $who($u->customer_key) }}</td>
                <td>{{ number_format($u->discount_amount, 0, ',', '.') }}đ</td>
            </tr>
        @empty
            <tr><td colspan="5" style="text-align:center;color:#94a3b8;padding:30px;">Chưa có lượt dùng nào.</td></tr>
        @endforelse
        </tbody>
    </table>
    </div>
    <div style="margin-top:18px;">{{ $usages->links() }}</div>
</div>
@endsection

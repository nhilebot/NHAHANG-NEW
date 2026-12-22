{{-- Sơ đồ bàn: dùng chung giao diện và CSS với trang staff --}}
@push('styles')
<link rel="stylesheet" href="{{ asset('css/staff/dashboard.css') }}?v=1">
@endpush
@php
    $tableLabel = ['empty' => 'Trống', 'reserved' => 'Đã đặt', 'occupied' => 'Có khách', 'cleaning' => 'Đang dọn'];
@endphp
<div class="sd-card">
    <h3>🪑 Sơ đồ bàn</h3>
    <div class="sd-legend">
        @foreach($tableLabel as $k => $v)
            <span><i class="tb-{{ $k }}"></i>{{ $v }}</span>
        @endforeach
    </div>
    <div class="sd-tables">
        @forelse($tableSummary['items'] as $table)
            @php
                // Ưu tiên status; nếu controller không gửi thì suy ra từ nhãn
                $label = mb_strtolower($table['label']);
                $status = $table['status'] ?? match (true) {
                    str_contains($label, 'trống') => 'empty',
                    str_contains($label, 'khách') => 'occupied',
                    str_contains($label, 'đặt') => 'reserved',
                    default => 'cleaning',
                };
            @endphp
            <div class="sd-table tb-{{ $status }}"
                 title="{{ $table['label'] }}{{ $table['note'] ? ' · ' . $table['note'] : '' }}">
                <b>{{ $table['name'] }}</b>
                <small>{{ $table['capacity'] }} ghế</small>
            </div>
        @empty
            <p class="sd-muted">Chưa có bàn nào.</p>
        @endforelse
    </div>
    <a href="{{ route('admin.tables.index') }}" class="sd-more">Quản lý bàn →</a>
</div>

{{-- Đặt bàn --}}
<div class="panel">
    <div class="panel-header">
        <div class="panel-title">🛎️ Đặt bàn: {{ $reservationSummary['total'] }} lượt ({{ $reservationSummary['today'] }} hẹn hôm nay)</div>
        <a href="{{ route('admin.reservations.index') }}" class="panel-note">Xem chi tiết →</a>
    </div>
    <div class="ov-chips">
        @foreach($reservationSummary['groups'] as $group)
            <div class="ov-chip" style="--c: {{ $group['color'] }};">
                <strong>{{ $group['count'] }}</strong>
                <span>{{ $group['label'] }}</span>
            </div>
        @endforeach
    </div>
</div>

{{-- Nhân viên --}}
<div class="panel dash-staff">
    <div class="panel-header">
        <div class="panel-title">👨‍🍳 Nhân viên: {{ $staffSummary['total'] }} người</div>
        <a href="{{ route('admin.employees.index') }}" class="panel-note">Lịch ca →</a>
    </div>
    <div class="ov-chips">
        <div class="ov-chip" style="--c: #2563eb;"><strong>{{ $staffSummary['staffOnDuty'] }}/{{ $staffSummary['staff'] }}</strong><span>Phục vụ đang trực</span></div>
        <div class="ov-chip" style="--c: #d97706;"><strong>{{ $staffSummary['chefOnDuty'] }}/{{ $staffSummary['chef'] }}</strong><span>Đầu bếp đang trực</span></div>
    </div>
    @forelse($staffSummary['list'] as $person)
        <div class="ov-person">
            <div><strong>{{ $person['name'] }}</strong><small>{{ $person['role'] }}</small></div>
            <div>{{ $person['shift_name'] }}<small>{{ $person['phone'] }}</small></div>
        </div>
    @empty
        <div class="ov-empty">Hôm nay chưa có ai có lịch trực.</div>
    @endforelse
</div>

{{-- Tự làm mới mỗi 30 giây khi đang mở tab --}}
<script>setInterval(() => { if (!document.hidden) location.reload(); }, 30000);</script>
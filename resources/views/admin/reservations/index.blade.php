@extends('layouts.admin')
@section('title', 'Quản lý Đặt bàn')

@section('admin_content')
@push('styles')
<link rel="stylesheet" href="{{ asset('css/shared/reservations-index.css') }}?v=5">
@endpush

@php
    $role = auth()->user()->isAdmin() ? 'admin' : 'staff';

    $statusClasses = [
        'pending_deposit' => 'st-pending',
        'pending'         => 'st-pending',
        'confirmed'       => 'st-confirmed',
        'arrived'         => 'st-arrived',
        'preparing'       => 'st-serving',
        'serving'         => 'st-serving',
        'ready'           => 'st-served',
        'served'          => 'st-served',
        'completed'       => 'st-success',
        'cancelled'       => 'st-danger',
    ];
@endphp

<div class="reservation-page">

    <div class="reservation-header">
        <div>
            <h4>🗓️ Theo dõi đặt bàn, gọi món, thanh toán và tình trạng phục vụ khách hàng.</h4>
        </div>

        <a href="{{ route('admin.reservations.create') }}"
           class="btn btn-primary">
            <i class="fas fa-plus"></i>
            Đặt bàn tại chỗ
        </a>
    </div>


    @if(session('success'))
        <div class="alert alert-success alert-dismissible fade show" role="alert">
            {{ session('success') }}
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    @endif
    @if(session('error'))
        <div class="alert alert-danger alert-dismissible fade show" role="alert">
            {{ session('error') }}
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    @endif

    <div class="reservation-card">

        <div class="reservation-card-header">
            <h5>
                <i class="fas fa-clipboard-list text-primary"></i>
                Danh sách đặt bàn & phục vụ
            </h5>

            <span class="reservation-muted">
                Tổng số: {{ $reservations->count() }} đơn
            </span>
        </div>

        {{-- BỘ LỌC MỨC ĐỘ ƯU TIÊN --}}
        <div class="reservation-priority-filter">

            <button type="button" class="priority-filter active" data-filter="all">
                Tất cả
                <span class="priority-count" id="count-all">0</span>
            </button>

            <button type="button" class="priority-filter" data-filter="0">
                Bình thường
                <span class="priority-count" id="count-0">0</span>
            </button>

            <button type="button" class="priority-filter" data-filter="1">
                Cần lưu ý
                <span class="priority-count" id="count-1">0</span>
            </button>

            <button type="button" class="priority-filter" data-filter="2">
                Cần xử lý
                <span class="priority-count" id="count-2">0</span>
            </button>

            <button type="button" class="priority-filter" data-filter="3">
                Ưu tiên xử lý
                <span class="priority-count" id="count-3">0</span>
            </button>

        </div>

        <div class="table-responsive">
            <table class="reservation-table">
                <thead>
                    <tr>
                        <th>Khách hàng</th>
                        <th>Thông tin bàn</th>
                        <th>Thời gian</th>
                        <th>Trạng thái</th>
                        <th class="text-center">Thao tác nghiệp vụ</th>
                    </tr>
                </thead>

                <tbody>
                    @forelse($reservations as $res)

                        @php
                            $status = $res->status;

                            $isPaid = in_array(
                                $status,
                                \App\Models\Reservation::PAID_STATUSES,
                                true
                            );

                            $statusClass = $statusClasses[$status] ?? 'st-neutral';

                            // Chỉ tính thời gian chờ đối với đơn đã gửi biên lai cọc.
                            $receiptUploadedAt = null;
                            $priority = 0;

                            if ($res->isAwaitingDepositConfirmation()) {
                                $receipt = $res->receipts->sortBy('created_at')->first();

                                if ($receipt && $receipt->created_at) {
                                    $receiptUploadedAt = $receipt->created_at->timestamp;

                                    $waitingMinutes = max(
                                        0,
                                        (now()->timestamp - $receiptUploadedAt) / 60
                                    );

                                    if ($waitingMinutes >= 15) {
                                        $priority = 3;
                                    } elseif ($waitingMinutes >= 10) {
                                        $priority = 2;
                                    } elseif ($waitingMinutes >= 5) {
                                        $priority = 1;
                                    }
                                }
                            }
                        @endphp

                        <tr class="reservation-row"
                            data-priority="{{ $priority }}"
                            data-uploaded-at="{{ $receiptUploadedAt ?? '' }}">
                            {{-- THÔNG TIN KHÁCH HÀNG --}}
                            <td>
                                <div class="customer-name">
                                    {{ $res->full_name }}
                                </div>

                                <div>
                                    <i class="fas fa-phone text-muted"></i>
                                    {{ $res->phone }}
                                </div>

                                @if($res->email)
                                    <div class="reservation-muted">
                                        <i class="fas fa-envelope"></i>
                                        {{ $res->email }}
                                    </div>
                                @endif

                                <div class="reservation-muted">
                                    Mã đặt bàn: #{{ $res->id }}
                                </div>

                                {{-- GHI CHÚ CỦA KHÁCH --}}
                                @php
                                    $customerNote = trim((string) ($res->note ?? $res->notes ?? ''));
                                @endphp

                                @if($customerNote !== '')
                                    <div class="customer-note" title="{{ $customerNote }}">
                                        <i class="fas fa-sticky-note"></i>
                                        <span>{{ $customerNote }}</span>
                                    </div>
                                @endif
                            </td>

                            {{-- THÔNG TIN BÀN --}}
                            <td>
                                <div class="table-label">
                                    <i class="fas fa-chair"></i>
                                    {{ $res->table->name ?? 'Chưa xếp bàn' }}
                                </div>

                                @if($res->table)
                                    <div class="reservation-muted">
                                        {{ $res->table->capacity }} ghế
                                    </div>
                                @endif

                                @if(
                                    !in_array($status, ['completed', 'cancelled'], true)
                                    && !$isPaid
                                )
                                    <a href="{{ route('staff.reservations.edit_items', $res->id) }}"
                                       class="btn-reservation-edit">
                                        <i class="fas fa-pen-to-square"></i>
                                        Chỉnh sửa đơn
                                    </a>
                                @endif
                            </td>

                            {{-- THỜI GIAN --}}
                            <td>
                                <div>
                                    <i class="far fa-calendar-alt text-primary"></i>
                                    {{ $res->reservation_date ? \Carbon\Carbon::parse($res->reservation_date)->format('d/m/Y') : '—' }}
                                </div>

                                <div class="reservation-muted">
                                    <i class="far fa-clock"></i>
                                    {{ $res->reservation_time ? \Carbon\Carbon::parse($res->reservation_time)->format('H:i') : '—' }}
                                </div>
                            </td>

                            {{-- TRẠNG THÁI --}}
                            <td>
                                <span class="badge-status {{ $statusClass }}">
                                    {{ \App\Helpers\StatusHelper::getTextWithEmoji($status) }}
                                </span>

                                @if($isPaid)
                                    <div class="reservation-muted">
                                        <i class="fas fa-check-circle text-success"></i>
                                        Đã thanh toán
                                    </div>
                                @endif
                                {{-- Cảnh báo đơn PENDING chờ duyệt cọc quá hạn (không tự hủy) --}}
                                @include('partials.pending-overdue-badge', ['res' => $res])

                                @if(($res->payment_status ?? null) === 'deposit_submitted')
                                    <div class="reservation-muted">
                                        <i class="fas fa-clock text-warning"></i>
                                        Khách đã gửi thông tin cọc
                                    </div>
                                @endif
                                @include('partials.deposit-receipt', ['res' => $res])
                            </td>

                            {{-- THAO TÁC NGHIỆP VỤ --}}
                            <td>
                                <form action="{{ route($role . '.reservations.updateStatus', $res->id) }}"
                                      method="POST">
                                    @csrf

                                    <div class="reservation-actions">

                                        {{-- 1. CHỜ XÁC NHẬN CỌC --}}
                                        @if($status === 'pending_deposit')

                                            @if($res->payment_status === 'deposit_submitted')
                                                <button type="submit"
                                                        name="status"
                                                        value="confirmed"
                                                        class="btn btn-warning text-dark"
                                                        onclick="return confirm('Xác nhận đã nhận cọc {{ number_format($res->deposit_amount ?? 0, 0, ',', '.') }}đ qua {{ $res->payment_method == 'BANK' ? 'chuyển khoản' : 'tại quầy' }}?')">
                                                    <i class="fas fa-coins"></i>
                                                    Xác nhận cọc {{ number_format($res->deposit_amount ?? 0, 0, ',', '.') }}đ
                                                </button>
                                            @else
                                                <div class="reservation-muted">
                                                    <i class="fas fa-clock"></i>
                                                    Chờ khách xác nhận chuyển khoản
                                                </div>
                                            @endif

                                        {{-- 2. DUYỆT ĐƠN --}}
                                        @elseif($status === 'pending')
                                            <button type="submit" name="status" value="confirmed" class="btn btn-info text-white">
                                                <i class="fas fa-check-circle"></i>
                                                Duyệt đơn
                                            </button>

                                        {{-- 3. KHÁCH VÀO BÀN --}}
                                        @elseif($status === 'confirmed')
                                            <button type="submit" name="status" value="arrived" class="btn btn-primary">
                                                <i class="fas fa-chair"></i>
                                                Khách vào bàn
                                            </button>

                                        {{-- 4. BÁO BẾP (đang ẩn) --}}
                                        @elseif($status === 'arrived')
                                            <!-- <button type="submit" name="status" value="serving" class="btn btn-warning">
                                                <i class="fas fa-fire"></i> Báo bếp nấu
                                            </button> -->

                                        {{-- 5. ĐÃ BƯNG MÓN --}}
                                        @elseif($status === 'ready')
                                            <button type="submit" name="status" value="served" class="btn btn-primary">
                                                <i class="fas fa-concierge-bell"></i>
                                                Đã bưng món
                                            </button>

                                        {{-- 6. THANH TOÁN --}}
                                        @elseif($status === 'served')
                                            <a href="{{ route('staff.reservations.checkout', $res->id) }}"
                                               class="btn btn-success">
                                                <i class="fas fa-cash-register"></i>
                                                Thanh toán
                                            </a>
                                        @endif

                                        {{-- 7. DỌN BÀN KHI ĐÃ THANH TOÁN --}}
                                        @if($isPaid && !in_array($status, ['completed', 'cancelled'], true))
                                            <button type="submit" name="status" value="completed" class="btn btn-secondary">
                                                <i class="fas fa-broom"></i>
                                                Xong & Dọn bàn
                                            </button>
                                        @endif

                                    </div>
                                </form>

                                @include('partials.reservation-cancel-controls', ['res' => $res, 'role' => $role])

                                {{-- YÊU CẦU HỦY DO KHÁCH GỬI --}}
                                @if(($res->cancellation_status ?? null) === 'pending')

                                    <div class="cancellation-review-box">
                                        <div class="cancellation-review-title">
                                            <i class="fas fa-exclamation-circle"></i>
                                            Khách xin hủy
                                        </div>

                                        <div class="cancellation-review-reason"
                                             title="{{ $res->cancellation_reason ?: 'Không cung cấp' }}">
                                            <strong>Lý do:</strong>
                                            {{ $res->cancellation_reason ?: 'Không cung cấp' }}
                                        </div>

                                        <form action="{{ route($role . '.reservations.reviewCancellation', $res->id) }}"
                                              method="POST"
                                              onsubmit="return confirm('Bạn có chắc muốn xử lý yêu cầu hủy này?')">
                                            @csrf

                                            <div class="cancellation-review-actions">
                                                <button type="submit"
                                                        name="decision"
                                                        value="approve"
                                                        class="btn btn-success">
                                                    <i class="fas fa-check"></i>
                                                    Duyệt hủy
                                                </button>

                                                <button type="submit"
                                                        name="decision"
                                                        value="reject"
                                                        class="btn btn-danger">
                                                    <i class="fas fa-times"></i>
                                                    Từ chối
                                                </button>
                                            </div>
                                        </form>
                                    </div>

                                @elseif(($res->cancellation_status ?? null) === 'approved')

                                    <div class="cancellation-result approved">
                                        <i class="fas fa-check-circle"></i>
                                        Đã duyệt yêu cầu hủy
                                    </div>

                                    {{-- QUẢN LÝ HOÀN TIỀN CỌC --}}
                                    @if(($res->refund_status ?? null) === 'pending')

                                        <div class="cancellation-review-box">
                                            <div class="cancellation-review-title">
                                                <i class="fas fa-money-bill-wave"></i>
                                                Tiền cọc đang chờ hoàn
                                            </div>

                                            <div class="reservation-muted">
                                                Số tiền cọc:
                                                <strong>
                                                    {{ number_format($res->deposit_amount ?? 0, 0, ',', '.') }}đ
                                                </strong>
                                            </div>

                                            <form action="{{ route('staff.reservations.confirmRefund', $res->id) }}"
                                                  method="POST"
                                                  onsubmit="return confirm('Bạn đã thực sự chuyển khoản hoàn tiền cho khách chưa?')">
                                                @csrf

                                                <button type="submit" class="btn btn-success">
                                                    <i class="fas fa-check-circle"></i>
                                                    Đánh dấu đã hoàn cọc
                                                </button>
                                            </form>
                                        </div>

                                    @elseif(($res->refund_status ?? null) === 'refunded')

                                        <div class="cancellation-result approved">
                                            <i class="fas fa-check-circle"></i>
                                            Đã hoàn cọc
                                            <div class="reservation-muted">
                                                Thời gian:
                                                {{ $res->refunded_at?->format('d/m/Y H:i') ?? '—' }}
                                            </div>
                                        </div>

                                    @endif

                                @elseif(($res->cancellation_status ?? null) === 'rejected')

                                    <div class="cancellation-result rejected">
                                        <i class="fas fa-times-circle"></i>
                                        Đã từ chối yêu cầu hủy
                                    </div>

                                @endif
                            </td>
                        </tr>

                    @empty
                        <tr>
                            <td colspan="5" class="empty-reservations">
                                <span class="empty-icon">📅</span>
                                <strong>Chưa có đơn đặt bàn nào</strong>

                                <div class="reservation-muted">
                                    Các yêu cầu đặt bàn sẽ hiển thị tại đây.
                                </div>
                            </td>
                        </tr>
                    @endforelse

                    {{-- THÔNG BÁO KHI NHÓM ƯU TIÊN ĐANG LỌC KHÔNG CÓ ĐƠN --}}
                    <tr class="filter-empty-row" id="filter-empty-row" hidden>
                        <td colspan="5" class="empty-reservations">
                            <span class="empty-icon" id="filter-empty-icon">🔍</span>
                            <strong id="filter-empty-title">Không có đơn nào</strong>

                            <div class="reservation-muted" id="filter-empty-desc"></div>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>

        @if(method_exists($reservations, 'links'))
            <div class="p-3">
                {{ $reservations->links() }}
            </div>
        @endif

    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {

    const tbody = document.querySelector('.reservation-table tbody');
    const filterButtons = document.querySelectorAll('.priority-filter');
    let emptyRow = document.getElementById('filter-empty-row');

    if (!tbody) return;

    let currentFilter = 'all';

    const labels = [
        'Bình thường',
        'Cần lưu ý',
        'Cần xử lý',
        'Ưu tiên xử lý'
    ];

    // Nội dung thông báo khi nhóm đang lọc không có đơn nào.
    const emptyMessages = {
        '0': {
            icon: '📋',
            title: 'Không có đơn ở mức "Bình thường"',
            desc: 'Hiện chưa có đơn nào thuộc nhóm này.'
        },
        '1': {
            icon: '👀',
            title: 'Không có đơn nào "Cần lưu ý"',
            desc: 'Chưa có đơn nào chờ xác nhận cọc từ 5 phút trở lên.'
        },
        '2': {
            icon: '⏳',
            title: 'Không có đơn nào "Cần xử lý"',
            desc: 'Chưa có đơn nào chờ xác nhận cọc từ 10 phút trở lên.'
        },
        '3': {
            icon: '✅',
            title: 'Không có đơn nào "Ưu tiên xử lý"',
            desc: 'Tuyệt vời! Không có đơn nào chờ xác nhận cọc quá 15 phút.'
        }
    };

    function getPriority(waitingMinutes) {
        if (waitingMinutes >= 15) return 3;
        if (waitingMinutes >= 10) return 2;
        if (waitingMinutes >= 5) return 1;
        return 0;
    }

    function formatWaitingTime(seconds) {
        const minutes = Math.floor(seconds / 60);
        const remainingSeconds = seconds % 60;

        if (minutes < 60) {
            return `${minutes} phút ${remainingSeconds} giây`;
        }

        const hours = Math.floor(minutes / 60);
        const remainingMinutes = minutes % 60;

        return `${hours} giờ ${remainingMinutes} phút`;
    }

    function updateEmptyRow(totalRows, visibleRows) {
        if (!emptyRow) return;

        // Không có đơn nào trong hệ thống: đã có dòng "Chưa có đơn đặt bàn nào".
        // Còn có đơn nhưng nhóm đang lọc rỗng: hiện thông báo riêng của nhóm.
        const showEmpty = totalRows > 0 && visibleRows === 0;

        if (showEmpty) {
            const msg = emptyMessages[currentFilter] || {
                icon: '🔍',
                title: 'Không có đơn nào',
                desc: 'Không tìm thấy đơn phù hợp với bộ lọc.'
            };

            document.getElementById('filter-empty-icon').textContent = msg.icon;
            document.getElementById('filter-empty-title').textContent = msg.title;
            document.getElementById('filter-empty-desc').textContent = msg.desc;
        }

        emptyRow.hidden = !showEmpty;
    }

    function updateReservations() {

        const rows = Array.from(
            tbody.querySelectorAll('.reservation-row')
        );

        const counts = {
            all: rows.length,
            0: 0,
            1: 0,
            2: 0,
            3: 0
        };

        const now = Math.floor(Date.now() / 1000);
        let visibleRows = 0;

        rows.forEach(row => {

            const uploadedAt = Number(row.dataset.uploadedAt);
            let priority = 0;
            let waitingSeconds = 0;

            if (uploadedAt > 0) {
                waitingSeconds = Math.max(0, now - uploadedAt);
                priority = getPriority(waitingSeconds / 60);
            }

            row.dataset.priority = priority;
            counts[priority]++;

            // Hiển thị thời gian chờ ngay trong cột trạng thái.
            if (uploadedAt > 0) {

                const statusCell = row.children[3];

                if (statusCell) {

                    let timer = statusCell.querySelector('.deposit-waiting-time');

                    if (!timer) {
                        timer = document.createElement('div');
                        timer.className = 'deposit-waiting-time reservation-muted';
                        statusCell.appendChild(timer);
                    }

                    timer.textContent =
                        labels[priority] + ' · Đã chờ ' +
                        formatWaitingTime(waitingSeconds);
                }
            }

            const isHidden = (
                currentFilter !== 'all' &&
                String(priority) !== currentFilter
            );

            row.hidden = isHidden;

            if (!isHidden) visibleRows++;
        });

        // Cập nhật số lượng trên từng nút lọc.
        Object.keys(counts).forEach(key => {
            const counter = document.getElementById('count-' + key);

            if (counter) {
                counter.textContent = counts[key];
            }
        });

        // Sắp xếp ưu tiên cao trước, cùng mức thì đơn chờ lâu hơn trước.
        rows.sort((a, b) => {

            const priorityA = Number(a.dataset.priority);
            const priorityB = Number(b.dataset.priority);

            if (priorityA !== priorityB) {
                return priorityB - priorityA;
            }

            const timeA = Number(a.dataset.uploadedAt) || 0;
            const timeB = Number(b.dataset.uploadedAt) || 0;

            if (timeA && timeB) {
                return timeA - timeB;
            }

            if (timeA) return -1;
            if (timeB) return 1;

            return 0;
        });

        rows.forEach(row => tbody.appendChild(row));

        // Luôn giữ dòng thông báo ở cuối bảng.
        if (emptyRow) tbody.appendChild(emptyRow);

        updateEmptyRow(rows.length, visibleRows);
    }

    // Chọn nhóm ưu tiên.
    filterButtons.forEach(button => {

        button.addEventListener('click', function () {

            currentFilter = this.dataset.filter;

            filterButtons.forEach(item => {
                item.classList.remove('active');
            });

            this.classList.add('active');

            updateReservations();
        });
    });

// Cập nhật ngay khi mở trang và sau mỗi giây.
    updateReservations();
    setInterval(updateReservations, 1000);

    // TỰ ĐỘNG CẬP NHẬT DANH SÁCH (KHÔNG CẦN F5)
    let isRefreshing = false;

    async function refreshReservationTable() {
        const active = document.activeElement;
        const isTyping = active && tbody.contains(active)
            && ['INPUT', 'TEXTAREA', 'SELECT'].includes(active.tagName);

        if (document.hidden || isTyping || isRefreshing) return;

        isRefreshing = true;
        try {
            const res = await fetch(window.location.href, {
                headers: { 'X-Requested-With': 'XMLHttpRequest' },
                cache: 'no-store'
            });
            if (!res.ok) return;

            const html = await res.text();
            const doc  = new DOMParser().parseFromString(html, 'text/html');
            const newTbody = doc.querySelector('.reservation-table tbody');
            const newCount = doc.querySelector('.reservation-card-header .reservation-muted');

            if (newTbody) {
                tbody.innerHTML = newTbody.innerHTML;
                emptyRow = document.getElementById('filter-empty-row');
                updateReservations();
            }

            const curCount = document.querySelector('.reservation-card-header .reservation-muted');
            if (curCount && newCount) {
                curCount.textContent = newCount.textContent;
            }
        } catch (e) {
            // Bỏ qua lỗi mạng tạm thời
        } finally {
            isRefreshing = false;
        }
    }

    // Tự kiểm tra dữ liệu mới mỗi 5 giây
    setInterval(refreshReservationTable, 5000);

});
</script>
@endsection
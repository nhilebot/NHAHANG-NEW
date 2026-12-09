{{--
    Badge cảnh báo màu cam cho đơn đang chờ xác nhận cọc (PENDING = status 'pending_deposit').
    Hiện khi: now > created_at + PENDING_WARN_MINUTES (config/booking.php).
    CHỈ NHẮC NHÂN VIÊN - hệ thống KHÔNG tự hủy đơn PENDING; nhân viên tự bấm Xác nhận cọc hoặc Hủy đơn.
    Biến: $res (Reservation).
    Nếu chưa quá hạn, badge được render ẩn và JS sẽ tự hiện đúng lúc (không cần tải lại trang).
--}}
@if($res->status === 'pending_deposit' && $res->created_at)
    @php
        $pwWarnMin   = \App\Models\Reservation::pendingWarnMinutes();
        $pwWarnTs    = $res->pendingWarnAt()->getTimestamp();
        $pwOverdue   = $res->isPendingOverdue();
    @endphp

    @once
        <style>
            .pending-overdue-badge {
                display: inline-flex; align-items: center; gap: 5px;
                margin-top: 6px; padding: 3px 9px;
                border-radius: 999px; border: 1px solid #f0a35a;
                background: #fff1e0; color: #b45309;
                font-size: 12px; font-weight: 700; line-height: 1.4;
            }
            .pending-overdue-badge[hidden] { display: none; }
        </style>
        <script>
            // Tự hiện badge khi tới mốc created_at + PENDING_WARN_MINUTES (đồng bộ theo giờ máy chủ).
            (function () {
                if (window.__pendingBadgeTimer) { return; }   // tránh nhân đôi timer khi danh sách refresh AJAX
                window.__pendingBadgeTimer = true;
                var offset = {{ now()->getTimestamp() * 1000 }} - Date.now();
                function tick() {
                    var now = Date.now() + offset;
                    document.querySelectorAll('.pending-overdue-badge[hidden][data-warn-ts]').forEach(function (el) {
                        if (now > parseInt(el.dataset.warnTs, 10) * 1000) { el.hidden = false; }
                    });
                }
                setInterval(tick, 5000);
            })();
        </script>
    @endonce

    <div class="pending-overdue-badge"
         data-warn-ts="{{ $pwWarnTs }}"
         @if(!$pwOverdue) hidden @endif
         title="Đơn tạo lúc {{ $res->created_at->timezone(config('booking.timezone'))->format('H:i d/m/Y') }}. Vui lòng kiểm tra chuyển khoản rồi Xác nhận cọc hoặc Hủy đơn.">
        <i class="fas fa-triangle-exclamation"></i>
        Chờ duyệt cọc quá {{ $pwWarnMin }} phút
    </div>
@endif

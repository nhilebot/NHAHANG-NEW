@php
    // $res = một đơn đặt bàn (Reservation) đã nạp quan hệ receipts
    $receipts = $res->receipts ?? collect();
    // Nội dung chuyển khoản mà trang QR của khách tạo ra (xem cart/index.blade.php)
    $transferNote = 'Dat coc ' . ($res->code ?? $res->id);
    $waitingDeposit = $res->status === 'pending_deposit'
        && ($res->payment_status ?? null) === 'deposit_submitted';
@endphp

@if($receipts->isNotEmpty())
    <div class="receipt-check">
        <div class="receipt-check-title">
            <i class="fas fa-file-invoice-dollar"></i> Biên lai chuyển khoản
        </div>
        <div class="receipt-check-list">
            @foreach($receipts as $receipt)
                <button type="button"
                        class="receipt-check-thumb"
                        title="Bấm để xem và đối chiếu biên lai"
                        data-src="{{ route('deposit-receipts.show', $receipt->id) }}"
                        data-customer="{{ $res->full_name }}"
                        data-amount="{{ number_format($res->deposit_amount ?? 0, 0, ',', '.') }}đ"
                        data-note="{{ $transferNote }}"
                        data-time="{{ $receipt->created_at->format('H:i d/m/Y') }}"
                        onclick="openReceiptViewer(this)">
                    <img src="{{ route('deposit-receipts.show', $receipt->id) }}" alt="Biên lai">
                </button>
            @endforeach
        </div>
    </div>
@elseif($waitingDeposit)
    <div class="reservation-muted">
        <i class="fas fa-exclamation-triangle text-warning"></i>
        Chưa có ảnh biên lai
    </div>
@endif

@once
    <div id="receipt-viewer" class="receipt-viewer" style="display:none;" onclick="closeReceiptViewer(event)">
        <div class="receipt-viewer-box">
            <button type="button" class="receipt-viewer-close" onclick="closeReceiptViewer()" aria-label="Đóng">&times;</button>

            <div class="receipt-viewer-img">
                <img id="rv-img" alt="Biên lai chuyển khoản">
            </div>

            <div class="receipt-viewer-info">
                <div><span>Khách hàng</span><strong id="rv-customer"></strong></div>
                <div><span>Số tiền cọc cần có</span><strong id="rv-amount"></strong></div>
                <div><span>Nội dung chuyển khoản cần khớp</span><strong id="rv-note"></strong></div>
                <div><span>Thời gian khách tải lên</span><strong id="rv-time"></strong></div>
                <a id="rv-open" href="#" target="_blank" rel="noopener">Mở ảnh gốc ở tab mới</a>
            </div>
        </div>
    </div>

    <script>
        function openReceiptViewer(btn) {
            const d = btn.dataset;
            document.getElementById('rv-img').src = d.src;
            document.getElementById('rv-customer').textContent = d.customer;
            document.getElementById('rv-amount').textContent = d.amount;
            document.getElementById('rv-note').textContent = d.note;
            document.getElementById('rv-time').textContent = d.time;
            document.getElementById('rv-open').href = d.src;
            document.getElementById('receipt-viewer').style.display = 'flex';
        }

        function closeReceiptViewer(e) {
            // Bấm vào vùng nền tối mới đóng; bấm bên trong khung thì không đóng
            if (e && e.target !== e.currentTarget) return;
            document.getElementById('receipt-viewer').style.display = 'none';
        }

        document.addEventListener('keydown', function (ev) {
            if (ev.key === 'Escape') closeReceiptViewer();
        });
    </script>
@endonce
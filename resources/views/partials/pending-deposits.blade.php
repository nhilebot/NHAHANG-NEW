{{--
    Khu vực riêng "ĐƠN CHỜ XÁC NHẬN CỌC" cho nhân viên / quản trị.
    Biến: $pendingDeposits (database đã sắp xếp: gửi biên lai sớm nhất lên đầu), $role ('staff' | 'admin').

    - Thời gian chờ KHÔNG lưu cố định: JavaScript tính từ mốc gửi biên lai (data-submitted-ts, giây) và
      đồng bộ lại với giờ máy chủ sau mỗi lần làm mới.
    - Ngưỡng 5 / 10 / 15 phút chỉ là cảnh báo để nhân viên sắp xếp công việc, KHÔNG phải hạn tự hủy đơn.
--}}
@php $pdvRole = $role ?? 'staff'; @endphp

<section class="pdv-section" id="pdv-root"
         data-refresh-url="{{ route($pdvRole . '.reservations.pendingDeposits') }}"
         data-now-ms="{{ now()->timestamp * 1000 }}">

    <div class="pdv-head">
        <div>
            <h5 class="pdv-title"><i class="fas fa-coins"></i> ĐƠN CHỜ XÁC NHẬN CỌC</h5>
            <div class="pdv-muted">
                Khách đã chuyển khoản và gửi biên lai. Xử lý đơn gửi sớm nhất (ở trên cùng) trước.
                Chỉ xác nhận khi tiền đã thực sự vào tài khoản ngân hàng.
            </div>
        </div>
        <div class="pdv-count" title="Tổng số đơn đang chờ xác nhận cọc">
            <span id="pdv-count">{{ $pendingDeposits->count() }}</span>
            <small>đơn đang chờ</small>
        </div>
    </div>

    <div class="pdv-legend">
        <span class="pdv-badge pdv-badge-normal">Dưới 5 phút: Bình thường</span>
        <span class="pdv-badge pdv-badge-notice">Từ 5 phút: Cần lưu ý</span>
        <span class="pdv-badge pdv-badge-action">Từ 10 phút: Cần xử lý</span>
        <span class="pdv-badge pdv-badge-urgent">Từ 15 phút: Ưu tiên xử lý</span>
        <span class="pdv-muted pdv-legend-note">Chỉ là mức cảnh báo, đơn không bị tự động hủy.</span>
    </div>

    <div id="pdv-list">
        @include('partials.pending-deposits-list', ['pendingDeposits' => $pendingDeposits, 'role' => $pdvRole])
    </div>
    <div class="pdv-stale" id="pdv-stale" hidden></div>
</section>

{{-- ===== Hộp thoại xem biên lai (có phóng to) ===== --}}
<div class="pdv-modal" id="pdv-receipt-modal" hidden role="dialog" aria-modal="true" aria-label="Biên lai chuyển khoản">
    <div class="pdv-modal-box pdv-modal-wide">
        <button type="button" class="pdv-x" data-pdv-close aria-label="Đóng">&times;</button>
        <div class="pdv-viewer-img" id="pdv-viewer-img">
            <img id="pdv-rv-img" alt="Biên lai chuyển khoản" title="Bấm vào ảnh để phóng to / thu nhỏ">
            <div class="pdv-muted" id="pdv-rv-error" hidden>Không tải được ảnh biên lai.</div>
        </div>
        <div class="pdv-viewer-info">
            <div><span>Khách hàng</span><strong id="pdv-rv-customer"></strong></div>
            <div><span>Số tiền cọc cần có</span><strong id="pdv-rv-amount"></strong></div>
            <div><span>Nội dung chuyển khoản cần khớp</span><strong id="pdv-rv-note"></strong></div>
            <div><span>Khách gửi biên lai lúc</span><strong id="pdv-rv-time"></strong></div>
            <div class="pdv-viewer-links">
                <button type="button" class="pdv-btn pdv-btn-ghost" id="pdv-rv-zoom"><i class="fas fa-magnifying-glass-plus"></i> Phóng to</button>
                <a id="pdv-rv-open" class="pdv-btn pdv-btn-ghost" href="#" target="_blank" rel="noopener"><i class="fas fa-up-right-from-square"></i> Mở ảnh ở tab mới</a>
            </div>
        </div>
    </div>
</div>

{{-- ===== Hộp thoại xác nhận đã nhận cọc ===== --}}
<div class="pdv-modal" id="pdv-confirm-modal" hidden role="dialog" aria-modal="true" aria-label="Xác nhận đã nhận cọc">
    <div class="pdv-modal-box">
        <button type="button" class="pdv-x" data-pdv-close aria-label="Đóng">&times;</button>
        <h5>Xác nhận đã nhận cọc</h5>
        <div class="pdv-viewer-info">
            <div><span>Đơn</span><strong id="pdv-cf-id"></strong></div>
            <div><span>Khách hàng</span><strong id="pdv-cf-customer"></strong></div>
            <div><span>Số tiền cọc</span><strong id="pdv-cf-amount"></strong></div>
            <div><span>Nội dung chuyển khoản cần khớp</span><strong id="pdv-cf-transfer"></strong></div>
        </div>
        <label class="pdv-check">
            <input type="checkbox" id="pdv-cf-check">
            <span>Tôi đã kiểm tra tài khoản ngân hàng: tiền <strong>đã vào tài khoản</strong>, đúng số tiền và đúng nội dung chuyển khoản của đơn này.</span>
        </label>
        <div class="pdv-error" id="pdv-cf-error" hidden></div>
        <div class="pdv-modal-actions">
            <button type="button" class="pdv-btn pdv-btn-ghost" data-pdv-close>Quay lại</button>
            <button type="button" class="pdv-btn pdv-btn-primary" id="pdv-cf-submit" disabled>
                <i class="fas fa-check"></i> Xác nhận đã nhận cọc
            </button>
        </div>
    </div>
</div>

{{-- ===== Hộp thoại chưa tìm thấy giao dịch ===== --}}
<div class="pdv-modal" id="pdv-notfound-modal" hidden role="dialog" aria-modal="true" aria-label="Chưa tìm thấy giao dịch">
    <div class="pdv-modal-box">
        <button type="button" class="pdv-x" data-pdv-close aria-label="Đóng">&times;</button>
        <h5>Chưa tìm thấy giao dịch</h5>
        <p class="pdv-muted">
            Đơn <strong id="pdv-nf-id"></strong> sẽ <strong>tiếp tục chờ đối chiếu</strong>:
            không đánh dấu đã thanh toán, không hủy đơn và vẫn giữ bàn. Hãy ghi chú để đồng nghiệp theo dõi.
        </p>
        <div class="pdv-chips">
            <button type="button" class="pdv-chip" data-text="Chưa thấy giao dịch trong sao kê, sẽ kiểm tra lại sau ít phút.">Chưa thấy trong sao kê</button>
            <button type="button" class="pdv-chip" data-text="Số tiền trên sao kê chưa khớp tiền cọc, cần liên hệ khách.">Số tiền chưa khớp</button>
            <button type="button" class="pdv-chip" data-text="Đã gọi khách để kiểm tra lại giao dịch.">Đã liên hệ khách</button>
        </div>
        <textarea id="pdv-nf-note" rows="3" maxlength="500" placeholder="Ghi chú (bắt buộc): đã kiểm tra gì, bước tiếp theo..."></textarea>
        <div class="pdv-error" id="pdv-nf-error" hidden></div>
        <div class="pdv-modal-actions">
            <button type="button" class="pdv-btn pdv-btn-ghost" data-pdv-close>Quay lại</button>
            <button type="button" class="pdv-btn pdv-btn-warn" id="pdv-nf-submit">
                <i class="fas fa-magnifying-glass"></i> Ghi nhận, tiếp tục chờ đối chiếu
            </button>
        </div>
    </div>
</div>

{{-- ===== Hộp thoại chi tiết đơn ===== --}}
<div class="pdv-modal" id="pdv-detail-modal" hidden role="dialog" aria-modal="true" aria-label="Chi tiết đơn đặt bàn">
    <div class="pdv-modal-box">
        <button type="button" class="pdv-x" data-pdv-close aria-label="Đóng">&times;</button>
        <h5 id="pdv-detail-title">Chi tiết đơn đặt bàn</h5>
        <div id="pdv-detail-body"></div>
    </div>
</div>

<div class="pdv-toast" id="pdv-toast" hidden></div>

<style>
    .pdv-section{background:#fff;border:1px solid #e5e0d4;border-left:5px solid #c79a3b;border-radius:10px;padding:18px 20px;margin-bottom:22px;box-shadow:0 1px 4px rgba(0,0,0,.05)}
    .pdv-head{display:flex;justify-content:space-between;gap:16px;align-items:flex-start;flex-wrap:wrap;margin-bottom:12px}
    .pdv-title{margin:0 0 4px;font-weight:800;letter-spacing:.4px;color:#111010}
    .pdv-title i{color:#c79a3b;margin-right:6px}
    .pdv-muted{color:#6b7280;font-size:12.5px}
    .pdv-count{min-width:92px;text-align:center;background:#111010;color:#fff;border-radius:10px;padding:8px 14px}
    .pdv-count span{display:block;font-size:26px;font-weight:800;line-height:1.1;color:#f5c75a}
    .pdv-count small{font-size:11px;opacity:.85}
    .pdv-legend{display:flex;flex-wrap:wrap;gap:6px;align-items:center;margin-bottom:12px}
    .pdv-legend-note{margin-left:4px}

    .pdv-badge{display:inline-block;padding:3px 10px;border-radius:999px;font-size:12px;font-weight:700;white-space:nowrap}
    .pdv-badge-normal{background:#e8f5ec;color:#1f6b3a}
    .pdv-badge-notice{background:#fff4cf;color:#7a5b00}
    .pdv-badge-action{background:#ffe1c2;color:#8a4300}
    .pdv-badge-urgent{background:#fcd9d9;color:#a11b1b}

    .pdv-table-wrap{overflow-x:auto}
    .pdv-table{width:100%;border-collapse:collapse;font-size:14px}
    .pdv-table th{background:#faf7ef;color:#4b5563;text-align:left;font-size:12px;text-transform:uppercase;letter-spacing:.3px;padding:9px 10px;border-bottom:2px solid #e5e0d4;white-space:nowrap}
    .pdv-table td{padding:11px 10px;border-bottom:1px solid #eee;vertical-align:top}
    .pdv-name{font-weight:700;color:#111010}
    .pdv-code{font-size:15px}
    .pdv-wait{font-size:15px;white-space:nowrap}
    .pdv-status-line{margin-top:5px;font-size:12.5px;color:#374151}
    .pdv-note{margin-top:4px;font-size:12px;color:#7a5b00;max-width:230px}
    .pdv-row{border-left:4px solid transparent}
    .pdv-level-notice{background:#fffdf3;border-left-color:#e6b800}
    .pdv-level-action{background:#fff8f0;border-left-color:#f08a1c}
    .pdv-level-urgent{background:#fff5f5;border-left-color:#d93636}
    .pdv-level-urgent .pdv-wait{color:#a11b1b}
    .pdv-level-action .pdv-wait{color:#8a4300}

    .pdv-col-actions{min-width:210px}
    .pdv-actions{display:flex;flex-wrap:wrap;gap:6px;align-items:center}
    .pdv-btn{display:inline-flex;align-items:center;gap:6px;border:1px solid transparent;border-radius:7px;padding:6px 11px;font-size:13px;font-weight:600;cursor:pointer;text-decoration:none;line-height:1.3}
    .pdv-btn:disabled{opacity:.55;cursor:not-allowed}
    .pdv-btn-primary{background:#1e7a46;color:#fff}.pdv-btn-primary:hover:not(:disabled){background:#17613a;color:#fff}
    .pdv-btn-warn{background:#fff;color:#8a4300;border-color:#f0b266}.pdv-btn-warn:hover:not(:disabled){background:#fff1e0}
    .pdv-btn-ghost{background:#fff;color:#1f2937;border-color:#cfd4dc}.pdv-btn-ghost:hover{background:#f3f4f6;color:#111}
    .pdv-btn-danger-soft{background:#fff;color:#b42318;border-color:#f3b7b2}.pdv-btn-danger-soft:hover{background:#fdecea}

    .pdv-empty{text-align:center;padding:26px 10px;color:#374151}
    .pdv-empty i{font-size:30px;color:#1e7a46;margin-bottom:6px;display:block}
    .pdv-stale{margin-top:8px;font-size:12px;color:#a11b1b}

    .pdv-modal{position:fixed;inset:0;background:rgba(17,16,16,.6);z-index:2000;display:flex;align-items:center;justify-content:center;padding:14px}
    .pdv-modal[hidden]{display:none}
    .pdv-modal-box{position:relative;background:#fff;border-radius:12px;padding:20px 22px;width:100%;max-width:480px;max-height:92vh;overflow:auto}
    .pdv-modal-wide{max-width:920px;display:grid;grid-template-columns:minmax(0,1.5fr) minmax(0,1fr);gap:18px}
    .pdv-x{position:absolute;right:10px;top:6px;border:0;background:transparent;font-size:28px;line-height:1;cursor:pointer;color:#555;z-index:2}
    .pdv-modal h5{margin:0 0 10px;font-weight:800}
    .pdv-viewer-img{background:#f3f4f6;border-radius:8px;overflow:auto;max-height:78vh;display:flex;align-items:flex-start;justify-content:center;min-height:220px}
    .pdv-viewer-img img{max-width:100%;max-height:76vh;cursor:zoom-in;display:block}
    .pdv-viewer-img img.zoomed{max-width:none;max-height:none;cursor:zoom-out}
    .pdv-viewer-info>div{margin-bottom:10px}
    .pdv-viewer-info span{display:block;font-size:12px;color:#6b7280}
    .pdv-viewer-info strong{font-size:14.5px;word-break:break-word}
    .pdv-viewer-links{display:flex;gap:6px;flex-wrap:wrap}
    .pdv-check{display:flex;gap:9px;align-items:flex-start;background:#faf7ef;border:1px solid #e5e0d4;border-radius:8px;padding:10px 12px;margin:10px 0;font-size:13.5px;cursor:pointer}
    .pdv-check input{margin-top:3px}
    .pdv-modal textarea{width:100%;border:1px solid #cfd4dc;border-radius:8px;padding:8px 10px;font-size:14px;resize:vertical}
    .pdv-chips{display:flex;flex-wrap:wrap;gap:6px;margin-bottom:8px}
    .pdv-chip{border:1px dashed #c79a3b;background:#fffaf0;color:#7a5b00;border-radius:999px;padding:3px 10px;font-size:12px;cursor:pointer}
    .pdv-modal-actions{display:flex;justify-content:flex-end;gap:8px;margin-top:14px;flex-wrap:wrap}
    .pdv-error{margin-top:8px;color:#a11b1b;font-size:13px}
    .pdv-dl{display:grid;grid-template-columns:150px 1fr;gap:6px 12px;margin:0 0 10px;font-size:14px}
    .pdv-dl dt{color:#6b7280;font-weight:500}.pdv-dl dd{margin:0;word-break:break-word}
    .pdv-items-title{font-weight:700;margin:8px 0 4px}
    .pdv-items{margin:0 0 10px;padding-left:18px;font-size:14px}
    .pdv-cancel-form{margin-top:12px;padding-top:10px;border-top:1px dashed #e5e0d4}
    .pdv-toast{position:fixed;right:18px;bottom:18px;z-index:2100;background:#111010;color:#fff;padding:11px 16px;border-radius:9px;max-width:360px;font-size:14px;box-shadow:0 6px 18px rgba(0,0,0,.25)}
    .pdv-toast[hidden]{display:none}
    .pdv-toast.pdv-toast-error{background:#a11b1b}

    /* Màn hình nhỏ: mỗi đơn là một thẻ, không phải kéo ngang */
    @media (max-width: 860px){
        .pdv-modal-wide{grid-template-columns:1fr}
        .pdv-table thead{display:none}
        .pdv-table,.pdv-table tbody,.pdv-table tr,.pdv-table td{display:block;width:100%}
        .pdv-table tr{border:1px solid #e5e0d4;border-radius:10px;margin-bottom:12px;padding:6px 4px}
        .pdv-table td{border:0;padding:6px 10px;display:flex;justify-content:space-between;gap:12px;text-align:right}
        .pdv-table td::before{content:attr(data-label);font-weight:600;color:#6b7280;text-align:left;flex:0 0 auto}
        .pdv-table td.pdv-col-actions{display:block;text-align:left;min-width:0}
        .pdv-table td.pdv-col-actions::before{display:none}
        .pdv-dl{grid-template-columns:1fr}
    }
</style>

<script>
(function () {
    'use strict';

    const root = document.getElementById('pdv-root');
    if (!root || root.dataset.pdvInit) return;
    root.dataset.pdvInit = '1';

    const CSRF = @json(csrf_token());
    const REFRESH_URL = root.dataset.refreshUrl;
    const REFRESH_EVERY_MS = 30000;   // làm mới danh sách từ database
    const TICK_EVERY_MS = 10000;      // cập nhật số phút chờ + mức cảnh báo

    // Chênh lệch giữa đồng hồ máy chủ và đồng hồ trình duyệt -> số phút chờ không phụ thuộc giờ máy nhân viên
    let clockOffset = parseInt(root.dataset.nowMs, 10) - Date.now();
    const nowMs = () => Date.now() + clockOffset;

    const $ = (id) => document.getElementById(id);
    const LEVELS = {
        normal: 'Bình thường', notice: 'Cần lưu ý', action: 'Cần xử lý', urgent: 'Ưu tiên xử lý'
    };
    // Ngưỡng cảnh báo (chỉ để ưu tiên công việc, không tự hủy đơn)
    const levelOf = (m) => m >= 15 ? 'urgent' : (m >= 10 ? 'action' : (m >= 5 ? 'notice' : 'normal'));
    const formatWait = (m) => m < 60 ? m + ' phút' : Math.floor(m / 60) + ' giờ ' + (m % 60) + ' phút';

    function tick() {
        root.querySelectorAll('.pdv-row').forEach(function (row) {
            const ts = parseInt(row.dataset.submittedTs, 10) * 1000;
            const mins = Math.max(0, Math.floor((nowMs() - ts) / 60000));
            const lvl = levelOf(mins);

            const wait = row.querySelector('.pdv-wait');
            if (wait) wait.textContent = formatWait(mins);

            row.className = row.className.replace(/\bpdv-level-\w+/, 'pdv-level-' + lvl);
            const badge = row.querySelector('.pdv-badge');
            if (badge) {
                badge.className = 'pdv-badge pdv-badge-' + lvl;
                badge.textContent = LEVELS[lvl];
            }
        });
    }

    let toastTimer = null;
    function toast(message, isError) {
        const el = $('pdv-toast');
        el.textContent = message;
        el.classList.toggle('pdv-toast-error', !!isError);
        el.hidden = false;
        clearTimeout(toastTimer);
        toastTimer = setTimeout(function () { el.hidden = true; }, 5000);
    }

    let refreshing = false;
    async function refresh() {
        if (refreshing) return;
        refreshing = true;
        try {
            const res = await fetch(REFRESH_URL, {
                credentials: 'same-origin',
                headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }
            });
            if (!res.ok) throw new Error('HTTP ' + res.status);
            const data = await res.json();
            $('pdv-list').innerHTML = data.html;   // thứ tự do database quyết định, không sắp xếp lại bằng JS
            $('pdv-count').textContent = data.count;
            clockOffset = data.now_ms - Date.now();
            $('pdv-stale').hidden = true;
            tick();
        } catch (e) {
            const s = $('pdv-stale');
            s.textContent = 'Không thể làm mới danh sách lúc ' + new Date().toLocaleTimeString('vi-VN') +
                '. Phiên đăng nhập có thể đã hết hạn hoặc mất kết nối; hãy tải lại trang.';
            s.hidden = false;
        } finally {
            refreshing = false;
        }
    }

    // ---------- Hộp thoại ----------
    let openModal = null;
    function show(id) {
        closeAll();
        openModal = $(id);
        openModal.hidden = false;
    }
    function closeAll() {
        document.querySelectorAll('.pdv-modal').forEach(function (m) { m.hidden = true; });
        openModal = null;
        const img = $('pdv-rv-img');
        if (img) { img.classList.remove('zoomed'); img.removeAttribute('src'); }
        const z = $('pdv-rv-zoom');
        if (z) z.innerHTML = '<i class="fas fa-magnifying-glass-plus"></i> Phóng to';
    }
    document.addEventListener('keydown', function (e) { if (e.key === 'Escape') closeAll(); });
    document.querySelectorAll('.pdv-modal').forEach(function (m) {
        m.addEventListener('click', function (e) {
            if (e.target === m || e.target.closest('[data-pdv-close]')) closeAll();
        });
    });

    // Xem biên lai + phóng to
    function toggleZoom() {
        const img = $('pdv-rv-img');
        const on = img.classList.toggle('zoomed');
        $('pdv-rv-zoom').innerHTML = on
            ? '<i class="fas fa-magnifying-glass-minus"></i> Thu nhỏ'
            : '<i class="fas fa-magnifying-glass-plus"></i> Phóng to';
    }
    $('pdv-rv-img').addEventListener('click', toggleZoom);
    $('pdv-rv-zoom').addEventListener('click', toggleZoom);
    $('pdv-rv-img').addEventListener('error', function () { if (this.getAttribute('src')) $('pdv-rv-error').hidden = false; });
    $('pdv-rv-img').addEventListener('load', function () { $('pdv-rv-error').hidden = true; });

    // POST có CSRF; trả về {ok, message}
    async function post(url, fields) {
        const body = new FormData();
        body.append('_token', CSRF);
        Object.keys(fields).forEach(function (k) { body.append(k, fields[k]); });
        const res = await fetch(url, {
            method: 'POST',
            body: body,
            credentials: 'same-origin',
            headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': CSRF }
        });
        let data = {};
        try { data = await res.json(); } catch (e) {}
        let message = data.message || '';
        if (data.errors) message = Object.values(data.errors).flat().join(' ');
        if (!message && !res.ok) message = 'Thao tác thất bại (mã lỗi ' + res.status + ').';
        return { ok: res.ok && data.success !== false, message: message };
    }

    // ---------- Xác nhận đã nhận cọc ----------
    let confirmCtx = null, confirmBusy = false;
    const cfCheck = $('pdv-cf-check'), cfSubmit = $('pdv-cf-submit'), cfError = $('pdv-cf-error');
    cfCheck.addEventListener('change', function () { cfSubmit.disabled = !cfCheck.checked || confirmBusy; });

    cfSubmit.addEventListener('click', async function () {
        if (!confirmCtx || confirmBusy || !cfCheck.checked) return;   // chống bấm nhiều lần
        confirmBusy = true;
        cfSubmit.disabled = true;
        cfError.hidden = true;
        try {
            // Backend tự kiểm tra lại quyền, trạng thái hiện tại (đã xác nhận chưa) và khóa bản ghi.
            const r = await post(confirmCtx.url, { status: 'pending' });
            if (r.ok) {
                closeAll();
                toast(r.message || 'Đã xác nhận nhận cọc.');
            } else {
                cfError.textContent = r.message;
                cfError.hidden = false;
            }
            await refresh();   // đơn đã xử lý sẽ biến mất khỏi khu vực chờ
        } catch (e) {
            cfError.textContent = 'Không gửi được yêu cầu. Vui lòng thử lại.';
            cfError.hidden = false;
        } finally {
            confirmBusy = false;
            cfSubmit.disabled = !cfCheck.checked;
        }
    });

    // ---------- Chưa tìm thấy giao dịch ----------
    let nfCtx = null, nfBusy = false;
    const nfNote = $('pdv-nf-note'), nfError = $('pdv-nf-error'), nfSubmit = $('pdv-nf-submit');
    document.querySelectorAll('.pdv-chip').forEach(function (chip) {
        chip.addEventListener('click', function () { nfNote.value = chip.dataset.text; nfNote.focus(); });
    });
    nfSubmit.addEventListener('click', async function () {
        if (!nfCtx || nfBusy) return;
        if (nfNote.value.trim().length < 3) {
            nfError.textContent = 'Vui lòng nhập ghi chú.';
            nfError.hidden = false;
            return;
        }
        nfBusy = true;
        nfSubmit.disabled = true;
        nfError.hidden = true;
        try {
            const r = await post(nfCtx.url, { note: nfNote.value.trim() });
            if (r.ok) {
                closeAll();
                toast(r.message || 'Đã ghi nhận.');
                await refresh();
            } else {
                nfError.textContent = r.message;
                nfError.hidden = false;
                await refresh();
            }
        } catch (e) {
            nfError.textContent = 'Không gửi được yêu cầu. Vui lòng thử lại.';
            nfError.hidden = false;
        } finally {
            nfBusy = false;
            nfSubmit.disabled = false;
        }
    });

    // ---------- Ủy quyền sự kiện cho các nút trong bảng (bảng được thay mới sau mỗi lần làm mới) ----------
    root.addEventListener('click', function (e) {
        const btn = e.target.closest('button');
        if (!btn) return;
        const d = btn.dataset;

        if (btn.classList.contains('pdv-act-receipt')) {
            $('pdv-rv-error').hidden = true;
            $('pdv-rv-customer').textContent = d.customer;
            $('pdv-rv-amount').textContent = d.amount;
            $('pdv-rv-note').textContent = d.note;
            $('pdv-rv-time').textContent = d.time;
            $('pdv-rv-open').href = d.src;
            show('pdv-receipt-modal');
            $('pdv-rv-img').src = d.src;
        } else if (btn.classList.contains('pdv-act-detail')) {
            const src = $(d.detail);
            if (!src) return;
            $('pdv-detail-title').textContent = d.title;
            $('pdv-detail-body').innerHTML = src.innerHTML;
            show('pdv-detail-modal');
        } else if (btn.classList.contains('pdv-act-confirm')) {
            confirmCtx = { url: d.url };
            $('pdv-cf-id').textContent = '#' + d.id;
            $('pdv-cf-customer').textContent = d.customer;
            $('pdv-cf-amount').textContent = d.amount;
            $('pdv-cf-transfer').textContent = d.transfer;
            cfCheck.checked = false;
            cfSubmit.disabled = true;
            cfError.hidden = true;
            show('pdv-confirm-modal');
        } else if (btn.classList.contains('pdv-act-notfound')) {
            nfCtx = { url: d.url };
            $('pdv-nf-id').textContent = '#' + d.id + ' (' + d.customer + ')';
            nfNote.value = d.note || '';
            nfError.hidden = true;
            show('pdv-notfound-modal');
        }
    });

    tick();
    setInterval(tick, TICK_EVERY_MS);
    setInterval(function () { if (!document.hidden) refresh(); }, REFRESH_EVERY_MS);
    document.addEventListener('visibilitychange', function () { if (!document.hidden) refresh(); });
})();
</script>

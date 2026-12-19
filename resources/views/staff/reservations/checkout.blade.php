@extends('layouts.admin')
@section('title', 'Thanh toán')
@section('page_title', 'Thanh toán')
@section('topbar_title', 'Thanh toán')

@section('admin_content')
@php
    $deposit   = min((int) ($res->deposit_amount ?? 0), (int) $res->total_price);
    $bankId    = config('services.bank.id');
    $bankAcc   = config('services.bank.account');
    $bankName  = config('services.bank.name');
    $transfer  = 'HD' . str_pad($res->id, 5, '0', STR_PAD_LEFT);
    $qrReady   = !empty($bankAcc) && !empty($bankId);
@endphp

<div class="co-wrap">

    {{-- TIÊU ĐỀ --}}
    <div class="co-head">
        <div>
            <h2>💳 Thanh toán</h2>
            <p>{{ $res->table->name ?? '---' }} · {{ $res->full_name }} · #{{ str_pad($res->id, 5, '0', STR_PAD_LEFT) }}</p>
        </div>
        <a href="{{ route('staff.reservations.index') }}" class="co-back">← Quay lại</a>
    </div>

    <div class="co-grid">

        {{-- CỘT TRÁI: TÓM TẮT --}}
        <div class="co-card">
            <h3>🧾 Tóm tắt hóa đơn</h3>

            @php $items = is_array($res->cart_data) ? $res->cart_data : []; @endphp
            @if(count($items))
                <div class="co-items">
                    @foreach($items as $it)
                        <div class="co-item">
                            <span>{{ $it['name'] ?? 'Món' }} <small>× {{ $it['quantity'] }}</small></span>
                            <b>{{ number_format($it['price'] * $it['quantity'], 0, ',', '.') }}đ</b>
                        </div>
                    @endforeach
                </div>
            @endif

            <div class="co-row"><span>Tổng hóa đơn</span><b>{{ number_format($res->total_price, 0, ',', '.') }}đ</b></div>
            @if(($discount ?? 0) > 0)
                <div class="co-row green"><span>Khuyến mãi {{ $promo['promotion']->code }}</span><b>− {{ number_format($discount, 0, ',', '.') }}đ</b></div>
            @endif
            <div class="co-row green"><span>Đã cọc</span><b>− {{ number_format($deposit, 0, ',', '.') }}đ</b></div>

            {{-- MÃ KHUYẾN MÃI --}}
            @php
                $pfx = request()->is('admin/*') ? 'admin' : 'staff';
                $appliedPromo = $promo['promotion'] ?? null;
            @endphp
            <div style="margin:14px 0;padding:12px;border:1px dashed #c9a45c;border-radius:10px;background:#FFFDF8;">
                <div style="font-weight:700;font-size:14px;margin-bottom:8px;">🎟️ Mã khuyến mãi</div>
                @if($appliedPromo)
                    <div style="display:flex;justify-content:space-between;align-items:center;gap:8px;flex-wrap:wrap;">
                        <span><b>{{ $appliedPromo->code }}</b> — {{ $appliedPromo->name }} ({{ $appliedPromo->discount_text }})</span>
                        <form method="POST" action="{{ route($pfx . '.reservations.promotion.remove', $res->id) }}">
                            @csrf @method('DELETE')
                            <button type="submit" style="border:1px solid #FED7D7;background:#fff;color:#C53030;border-radius:6px;padding:5px 10px;cursor:pointer;">Gỡ mã</button>
                        </form>
                    </div>
                    @if(!empty($promo['error']))
                        <div style="margin-top:8px;color:#C53030;font-size:13px;">⚠️ {{ $promo['error'] }} Hãy gỡ mã để tiếp tục thanh toán.</div>
                    @endif
                @else
                    <form method="POST" action="{{ route($pfx . '.reservations.promotion.apply', $res->id) }}" style="display:flex;gap:8px;">
                        @csrf
                        @if(isset($promoOptions))
                            {{-- Dropdown giống trang Hóa đơn của khách: mã đủ điều kiện chọn được, mã chưa đủ hiện mờ kèm "Đơn cần tối thiểu ..." --}}
                            <select name="code" id="promo-select" required
                                    style="flex:1;min-width:0;padding:9px 12px;border:1px solid #E2E8F0;border-radius:8px;background:#fff;"></select>
                        @else
                            <input type="text" name="code" placeholder="Nhập mã" maxlength="30" required
                                   style="flex:1;padding:8px 10px;border:1px solid #E2E8F0;border-radius:8px;text-transform:uppercase;">
                        @endif
                        <button type="submit" id="promo-apply-btn" style="border:none;background:#D4AF37;color:#fff;font-weight:700;border-radius:8px;padding:8px 14px;cursor:pointer;">Áp dụng</button>
                    </form>
                @endif
            </div>

            <div class="co-due">
                <p>Khách cần thanh toán</p>
                <h1>{{ number_format($due, 0, ',', '.') }}đ</h1>
            </div>
        </div>

        {{-- CỘT PHẢI: CHỌN PHƯƠNG THỨC --}}
        <div class="co-card">
            <h3>Chọn phương thức thanh toán</h3>

            <form method="POST" action="{{ route('staff.reservations.pay', $res->id) }}" id="payForm">
                @csrf

                <div class="co-methods">
                    <label class="co-method" data-m="cash">
                        <input type="radio" name="payment_method" value="cash" required>
                        <span class="ico">💰</span>
                        <span><b>Tiền mặt</b><small>Thu trực tiếp tại quầy</small></span>
                    </label>

                    <label class="co-method" data-m="transfer">
                        <input type="radio" name="payment_method" value="transfer">
                        <span class="ico">📱</span>
                        <span><b>Chuyển khoản</b><small>Khách quét mã QR</small></span>
                    </label>
                </div>

                {{-- TIỀN MẶT --}}
                <div class="co-panel" id="panel-cash">
                    <p>Nhận đủ số tiền <b>{{ number_format($due, 0, ',', '.') }}đ</b> từ khách rồi bấm xác nhận.</p>
                </div>

                {{-- CHUYỂN KHOẢN --}}
                <div class="co-panel" id="panel-transfer">
                    @if($qrReady)
                        <div class="co-qr">
                            <img src="{{ $qrUrl }}" alt="QR chuyển khoản"
                                 onerror="this.style.display='none';document.getElementById('qrErr').style.display='block'">
                            <div id="qrErr" class="co-qr-err">Không tải được ảnh QR. Vui lòng cho khách chuyển khoản theo thông tin bên dưới.</div>
                        </div>
                        <div class="co-bank">
                            <div><span>Ngân hàng</span><b>{{ $bankId }}</b></div>
                            <div><span>Số tài khoản</span><b>{{ $bankAcc }}</b></div>
                            <div><span>Chủ tài khoản</span><b>{{ $bankName }}</b></div>
                            <div><span>Số tiền</span><b>{{ number_format($due, 0, ',', '.') }}đ</b></div>
                            <div><span>Nội dung</span><b>{{ $transfer }}</b></div>
                        </div>
                        <p class="co-note">Chỉ bấm xác nhận khi đã thấy tiền về tài khoản.</p>
                        <div id="autoPayBox" style="margin-top:12px;padding:10px 12px;border-radius:8px;background:#F0FDF4;border:1px solid #BBF7D0;font-size:13px;">
    <div id="autoPayStatus" style="color:#166534;font-weight:600;">
        ⏳ Đang tự động lắng nghe giao dịch chuyển khoản...
    </div>
    @if(config('services.bank.allow_simulate'))
        <button type="button" id="simulateTransferBtn"
                style="margin-top:8px;width:100%;border:none;background:#0F766E;color:#fff;font-weight:700;border-radius:8px;padding:9px 12px;cursor:pointer;">
            ⚡ Giả lập đã nhận chuyển khoản {{ number_format($due, 0, ',', '.') }}đ
        </button>
    @endif
</div>
                    @else
                        <div class="co-qr-err" style="display:block">
                            ⚠️ Chưa cấu hình tài khoản ngân hàng. Thêm <code>BANK_ID</code>, <code>BANK_ACCOUNT</code>,
                            <code>BANK_ACCOUNT_NAME</code> vào file .env rồi chạy <code>php artisan config:clear</code>.
                        </div>
                    @endif
                </div>

                <button type="submit" id="confirmBtn" class="co-confirm" disabled>Chọn phương thức thanh toán</button>
            </form>
        </div>
    </div>
</div>

@push('styles')
<link rel="stylesheet" href="{{ asset('css/staff/reservations-checkout.css') }}?v=1">
@endpush

<script>
// ==== Dropdown mã khuyến mãi (giống trang Hóa đơn của khách) ====
// $promoOptions: mỗi phần tử có code, type ('percent' | số tiền), value, min — cùng định dạng controller giỏ hàng truyền cho trang khách.
const PROMO_LIST  = @json($promoOptions ?? []);
const ORDER_TOTAL = {{ (int) $res->total_price }};

function promoDiscountOf(p, total) {
    const d = p.type === 'percent' ? Math.floor(total * p.value / 100) : p.value;
    return Math.max(0, Math.min(d, total));
}

function renderPromoOptions(total) {
    const sel = document.getElementById('promo-select');
    if (!sel) return;
    const fmt = n => new Intl.NumberFormat('vi-VN').format(n) + 'đ';
    const applyBtn = document.getElementById('promo-apply-btn');
    sel.innerHTML = '';

    const valid = [], invalid = [];
    PROMO_LIST.forEach(p => ((total > 0 && total >= p.min) ? valid : invalid).push(p));

    const head = document.createElement('option');
    head.value = '';
    head.disabled = true;
    head.selected = true;
    head.textContent = PROMO_LIST.length ? '— Chọn mã khuyến mãi —' : 'Hiện chưa có mã khuyến mãi';
    sel.appendChild(head);

    valid.forEach(p => {
        const o = document.createElement('option');
        o.value = p.code;
        o.textContent = p.code + ' — Giảm ' + (p.type === 'percent' ? p.value + '%' : fmt(p.value))
                      + ' (−' + fmt(promoDiscountOf(p, total)) + ')';
        sel.appendChild(o);
    });
    invalid.forEach(p => {
        const o = document.createElement('option');
        o.value = p.code;
        o.disabled = true;
        o.textContent = total > 0
            ? p.code + ' — Đơn cần tối thiểu ' + fmt(p.min) + ' để dùng mã'
            : p.code + ' — Chưa có món trong đơn';
        sel.appendChild(o);
    });

    if (applyBtn) applyBtn.disabled = valid.length === 0;
}
document.addEventListener('DOMContentLoaded', () => renderPromoOptions(ORDER_TOTAL));

const money = '{{ number_format($due, 0, ',', '.') }}đ';
const btn   = document.getElementById('confirmBtn');
const promoBlocked = {{ !empty($promo['error']) ? 'true' : 'false' }};

const statusUrl   = '{{ route($pfx . '.reservations.paymentStatus', $res->id) }}';
const simulateUrl = '{{ route($pfx . '.reservations.simulateTransfer', $res->id) }}';
const csrfToken   = '{{ csrf_token() }}';
let pollTimer     = null;

function stopPolling() {
    if (pollTimer) {
        clearInterval(pollTimer);
        pollTimer = null;
    }
}

function showPaidAndRedirect(billUrl, txCode) {
    stopPolling();
    const statusEl = document.getElementById('autoPayStatus');
    const simBtn   = document.getElementById('simulateTransferBtn');
    const msg      = 'Đã tự động nhận tiền' + (txCode ? ' (' + txCode + ')' : '') + '!';

    if (statusEl) {
        statusEl.textContent = '✅ ' + msg + ' Đang mở hóa đơn...';
    }
    if (simBtn) simBtn.disabled = true;
    btn.disabled = true;
    btn.textContent = '✅ Đã thanh toán tự động';

    // Tạo hộp thông báo nổi giữa màn hình
    const overlay = document.createElement('div');
    overlay.style.cssText = 'position:fixed;inset:0;background:rgba(0,0,0,0.45);display:flex;align-items:center;justify-content:center;z-index:9999;';
    overlay.innerHTML = `
        <div style="background:#fff;border-radius:14px;padding:28px 32px;text-align:center;max-width:380px;box-shadow:0 20px 50px rgba(0,0,0,0.25);">
            <div style="font-size:48px;margin-bottom:10px;">✅</div>
            <h3 style="margin:0 0 8px;color:#166534;font-size:20px;">Thanh toán thành công!</h3>
            <p style="margin:0 0 18px;color:#475569;font-size:14px;">${msg}</p>
            <a href="${billUrl || '#'}" style="display:inline-block;background:#16A34A;color:#fff;text-decoration:none;font-weight:700;padding:10px 22px;border-radius:8px;">Xem hóa đơn ngay</a>
            <div style="margin-top:10px;font-size:12px;color:#94A3B8;">Tự động chuyển sau 3 giây...</div>
        </div>
    `;
    document.body.appendChild(overlay);

    if (billUrl) {
        setTimeout(() => { window.location.href = billUrl; }, 3000);
    }
}

function startPolling() {
    if (pollTimer) return;
    checkPaymentStatus();
    pollTimer = setInterval(checkPaymentStatus, 3000);
}

document.querySelectorAll('.co-method').forEach(label => {
    label.querySelector('input').addEventListener('change', () => {
        const m = label.dataset.m;

        document.querySelectorAll('.co-method').forEach(l => l.classList.toggle('active', l === label));
        document.getElementById('panel-cash').classList.toggle('show', m === 'cash');
        document.getElementById('panel-transfer').classList.toggle('show', m === 'transfer');

        btn.disabled = promoBlocked;
        btn.textContent = m === 'transfer'
            ? '✅ Đã nhận chuyển khoản ' + money
            : '✅ Đã thu tiền mặt ' + money;

        if (m === 'transfer' && !promoBlocked) {
            startPolling();
        } else {
            stopPolling();
        }
    });
});

const simBtn = document.getElementById('simulateTransferBtn');
if (simBtn) {
    simBtn.addEventListener('click', async () => {
        if (promoBlocked) {
            alert('Mã khuyến mãi không còn hợp lệ, vui lòng gỡ mã trước.');
            return;
        }
        simBtn.disabled = true;
        simBtn.textContent = '⏳ Đang gửi tín hiệu Webhook giả lập...';
        try {
            const res = await fetch(simulateUrl, {
                method: 'POST',
                headers: {
                    'X-CSRF-TOKEN': csrfToken,
                    'Accept': 'application/json',
                    'Content-Type': 'application/json',
                },
            });
            const data = await res.json();
            if (!res.ok || !data.success) {
                alert(data.message || 'Không thể mô phỏng thanh toán.');
                simBtn.disabled = false;
                simBtn.textContent = '⚡ Giả lập đã nhận chuyển khoản ' + money;
                return;
            }
            showPaidAndRedirect(data.bill_url, data.transaction_code);
        } catch (e) {
            alert('Lỗi kết nối khi gọi mô phỏng.');
            simBtn.disabled = false;
            simBtn.textContent = '⚡ Giả lập đã nhận chuyển khoản ' + money;
        }
    });
}
document.getElementById('payForm').addEventListener('submit', e => {
    if (!confirm('Xác nhận đã nhận đủ ' + money + '? Thao tác này không hoàn tác.')) e.preventDefault();
});
async function checkPaymentStatus() {
    try {
        const res = await fetch(statusUrl, { headers: { 'Accept': 'application/json' } });
        if (!res.ok) return;
        const data = await res.json();
        if (data.paid && data.bill_url) {
            showPaidAndRedirect(data.bill_url);
        }
    } catch (e) {
        // Bỏ qua lỗi mạng tạm thời, vòng lặp sau sẽ thử lại
    }
}
</script>
@endsection
@extends('layouts.customer')

@section('title', 'Thanh toán bàn của bạn')

@section('head')
<link rel="stylesheet" href="{{ asset('css/customer/cart.css') }}?v=1">

<script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
@endsection

@section('content')

@php
    // Dùng chung công thức với controller: có món 20%, không món 100.000đ
$depositAmount = \App\Models\Reservation::calcDeposit((int) $total);
    // Khuyến mãi chỉ trừ vào phần thanh toán tại quầy, KHÔNG làm đổi tiền cọc
    $promotionDiscount = (int) ($promotionDiscount ?? 0);
    $remainingAmount = max(0, $total - $promotionDiscount - $depositAmount);

    $bankID      = config('services.bank.id');
    $accountNo   = config('services.bank.account');
    $accountName = config('services.bank.name'); 
    $info = 'COC' . str_pad($latestReservation->id ?? 0, 5, '0', STR_PAD_LEFT);
    $infoEncoded = urlencode($info);
    $nameEncoded = urlencode($accountName);
    $qrUrl = "https://img.vietqr.io/image/{$bankID}-{$accountNo}-compact.png?amount={$depositAmount}&addInfo={$infoEncoded}&accountName={$nameEncoded}";
    $invoiceNumber = 'INV-' . strtoupper(substr(md5(now()->timestamp . auth()->id()), 0, 8));
    $currentDateTime = now()->format('H:i d/m/Y');
@endphp

<div class="cart-page">
<div class="container">
    @if ($errors->any())
        <div class="alert alert-danger alert-dismissible fade show shadow-sm" role="alert" style="border-radius: 8px; border-left: 4px solid #e74c3c;">
            <ul class="mb-0">
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
            <button type="button" class="close" data-dismiss="alert" aria-label="Close">
                <span aria-hidden="true">&times;</span>
            </button>
        </div>
    @endif
    
    <div class="order-container">
        <h3 class="page-title">Hóa đơn của quý khách</h3>

        @if (session('success'))
            <div id="reservation-success-fallback" class="alert alert-success alert-dismissible fade show" role="status">
                {{ session('success') }}
                <button type="button" class="close" data-dismiss="alert" aria-label="Đóng"><span aria-hidden="true">&times;</span></button>
            </div>
        @endif

        @if (session('error'))
            <div class="alert alert-danger alert-dismissible fade show" role="alert">
                {{ session('error') }}
                <button type="button" class="close" data-dismiss="alert"><span>&times;</span></button>
            </div>
        @endif

        @if ($checkoutUnavailableMessage)
            <div class="alert alert-warning shadow-sm" role="alert" aria-live="assertive">
                <strong><i class="fas fa-exclamation-triangle mr-2" aria-hidden="true"></i>Không thể đặt món lúc này.</strong>
                {{ $checkoutUnavailableMessage }}
            </div>
        @endif

        <div class="bill-info">
    <div class="row">

        {{-- CỘT TRÁI --}}
        <div class="col-md-6">
            <p><strong>Mã phiếu:</strong> {{ $invoiceNumber }}</p>

            <p><strong>Thời gian:</strong> {{ $currentDateTime }}</p>

            <p>
                <strong>Lịch đặt:</strong>
                {{ $reservation['time'] }} - {{ $reservation['date'] }}
            </p>

            <p><strong>Khách hàng:</strong> {{ $reservation['name'] }}</p>
        </div>

        {{-- CỘT PHẢI --}}
        <div class="col-md-6 text-md-right">

            <p>
                <strong>Vị trí:</strong>

                <span style="
                    background: var(--ft-bg, #111010);
                    color: var(--ft-gold, #c9a45c);
                    padding: 4px 12px;
                    border-radius: 20px;
                    font-weight: 600;
                    font-size: 13px;
                ">
                    {{ $reservation['table'] }}
                </span>
            </p>

            <p>
                <strong>Trạng thái:</strong>

                <span class="font-weight-bold status-value">
                    {{ $reservation['status'] }}
                </span>
            </p>

            {{-- GHI CHÚ --}}
            @php
                $notesValue = $reservation['notes'] ?? '';

                $notesEmpty =
                    empty($notesValue)
                    || $notesValue === 'Không có yêu cầu đặc biệt'
                    || $notesValue === 'Chưa có ghi chú';
            @endphp

            @if(!$notesEmpty)
                <p>
                    <strong>Ghi chú:</strong>

                    <span style="
                        color: var(--ct-gold-text, #8a6a28);
                        font-style: italic;
                    ">
                        {{ $notesValue }}
                    </span>
                </p>
            @endif

        </div>

    </div>
</div>

        @if($canEditReservation)
            <div class="mb-3">
                <a href="{{ route('reservation.index', ['reservation_id' => $latestReservation->id ?? request('reservation_id')]) }}"
                   class="btn btn-outline-secondary">
                    Chỉnh sửa bàn, ngày giờ hoặc thông tin đặt bàn
                </a>
            </div>
        @elseif($latestReservation && $latestReservation->status === 'pending_deposit' && $latestReservation->payment_status === 'deposit_submitted')
            <div class="alert alert-info" role="status">
                <strong>Đã gửi biên lai. Đơn đặt bàn đang chờ nhân viên xác nhận thanh toán.</strong><br>
                @if($latestReservation->depositSubmittedTime())
                    Biên lai được gửi lúc {{ $latestReservation->depositSubmittedTime()->format('H:i d/m/Y') }}.
                @endif
                Đơn không bị hủy trong lúc chờ nhân viên đối soát; món và bàn đã được khóa chỉnh sửa.
                Bạn có thể xem lại biên lai trong <a href="{{ route('orders.history') }}">lịch sử đặt bàn</a>.
            </div>
        @endif

        <div class="table-responsive mb-5">
            <table class="table table-order">
                <thead>
                    <tr>
                        <th width="40%">Chi tiết món ăn</th>
                        <th class="text-center">Số lượng</th>
                        <th class="text-right">Đơn giá</th>
                        <th class="text-right">Thành tiền</th>
                        <th class="text-center">Tùy chỉnh</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($cart as $item)
                        @if($item['quantity'] > 0)
                        <tr>
                            <td>
                                <div class="d-flex align-items-center">
                                    <img src="{{ asset($item['image'] ?? 'images/default.jpg') }}" class="item-img-mini">
                                    <strong style="color: var(--ft-bg, #111010);">{{ $item['name'] ?? 'Món không tồn tại' }}</strong>
                                </div>
                            </td>
                            <td class="text-center">
                                <div class="qty-box">
                                    @if($canEditReservation)
                                        <button type="button" class="qty-btn" onclick="changeQty(this, -1)">-</button>
                                    @endif
                                    <input type="text" class="qty-input" data-id="{{ $item['id'] }}" value="{{ $item['quantity'] }}" readonly data-price="{{ $item['price'] ?? 0 }}" data-stock="{{ \App\Models\Menu::find($item['id'])->stock ?? 0 }}">
                                    @if($canEditReservation)
                                        <button type="button" class="qty-btn" onclick="changeQty(this, 1)">+</button>
                                    @endif
                                </div>
                            </td>
                            <td class="text-right" style="color: #718096;">{{ number_format($item['price'] ?? 0, 0, ',', '.') }}đ</td>
                            <td class="text-right font-weight-bold" style="color: var(--ft-bg, #111010); font-size: 15px;">
                                {{ number_format(($item['price'] ?? 0) * $item['quantity'], 0, ',', '.') }}đ
                            </td>
                            <td class="text-center">
                                @if($canEditReservation)
                                <form action="{{ route('cart.remove', $item['id']) }}" method="POST" class="d-inline">
                                    @csrf
                                    <input type="hidden" name="reservation_id" value="{{ $latestReservation->id }}">
                                    <button type="submit" class="btn btn-sm" style="background: #FEE2E2; color: #EF4444; border: none; padding: 6px 10px; border-radius: 6px;" onclick="return confirm('Bạn có chắc chắn muốn bỏ món này?')">
                                        <i class="fa fa-trash"></i>
                                    </button>
                                </form>
                                @endif
                            </td>
                        </tr>
                        @endif
                    @empty
                        <tr><td colspan="5" class="text-center py-4" style="color: #718096;">Danh sách thực đơn trống.</td></tr>
                    @endforelse
                </tbody>
                <tfoot>
    <tr>
        <th colspan="3" class="text-right" style="font-size: 15px; vertical-align: middle;">Tổng thanh toán:</th>
        <th class="text-right total-amount-text" id="grand-total-text">
            {{ number_format($total, 0, ',', '.') }} VNĐ
        </th>
        <th></th>
    </tr>
    <tr id="promo-row" @if(!$promotionDiscount) style="display:none" @endif>
        <th colspan="3" class="text-right" style="font-size: 14px; color:#2f855a;">Khuyến mãi {{ $appliedPromotion->code ?? '' }} (trừ khi thanh toán tại quầy):</th>
        <th class="text-right" style="color:#2f855a; font-weight:700;" id="promo-discount-text">− {{ number_format($promotionDiscount, 0, ',', '.') }} VNĐ</th>
        <th></th>
    </tr>
    <tr>
        <th colspan="3" class="text-right" style="font-size: 14px; color: var(--ct-gold-text, #8a6a28);">Tiền cọc cần thanh toán:</th>
        <th class="text-right" style="color: var(--ct-gold-text, #8a6a28); font-size: 1.2rem; font-weight:700;" id="deposit-total-text">
            {{ number_format($depositAmount, 0, ',', '.') }} VNĐ
        </th>
        <th></th>
    </tr>
    <tr>
        <th colspan="3" class="text-right" style="font-size: 13px; color:#718096;">Còn lại thanh toán tại quầy:</th>
        <th class="text-right" style="color:#718096; font-size: 13px;" id="remaining-total-text">
            {{ number_format($remainingAmount, 0, ',', '.') }} VNĐ
        </th>
        <th></th>
    </tr>
</tfoot>
            </table>
        </div>

@if($canCheckout)
    {{-- ===== MÃ KHUYẾN MÃI (khách chỉ gắn mã; tiền giảm được trừ khi thanh toán tại quầy) ===== --}}
    <div class="promo-box" style="margin:0 0 24px;padding:16px 18px;border:1px dashed var(--ft-gold, #c9a45c);border-radius:12px;background:#FFFDF8;">
        <h6 style="font-weight:700;margin-bottom:10px;"><i class="fas fa-ticket-alt mr-2" style="color: var(--ct-gold-text, #8a6a28);"></i>Mã khuyến mãi</h6>

        @if(session('promo_success'))
            <div class="small" style="color:#2f855a;margin-bottom:8px;">{{ session('promo_success') }}</div>
        @endif
        @if(session('promo_error'))
            <div class="small" style="color:#C53030;margin-bottom:8px;">{{ session('promo_error') }}</div>
        @endif

        @if(!empty($appliedPromotion))
            <div style="display:flex;justify-content:space-between;align-items:center;gap:10px;flex-wrap:wrap;">
                <div>
                    <strong>{{ $appliedPromotion->code }}</strong> — {{ $appliedPromotion->name }}
                    <span class="small" style="color:#718096;">({{ $appliedPromotion->discount_text }})</span>
                    @if(!empty($promotionError))
                        <div class="small" style="color:#C53030;">⚠️ {{ $promotionError }}</div>
                    @endif
                </div>
                <form action="{{ route('cart.promotion.remove') }}" method="POST">
                    @csrf
                    @method('DELETE')
                    <button type="submit" class="btn btn-sm" style="background:#FEE2E2;color:#EF4444;border:none;border-radius:6px;padding:6px 12px;">Gỡ mã</button>
                </form>
            </div>
        @else
            {{-- Dropdown: mã đủ điều kiện chọn được; mã chưa đủ hiện "Đơn cần tối thiểu ..." (xem renderPromoOptions) --}}
            <form action="{{ route('cart.promotion.apply') }}" method="POST" style="display:flex;gap:8px;">
                @csrf
                <select name="code" id="promo-select" required
                        style="flex:1;min-width:0;padding:9px 12px;border:1px solid #E2E8F0;border-radius:8px;background:#fff;"></select>
                <button type="submit" id="promo-apply-btn" class="btn" style="background:var(--ft-gold, #c9a45c);color:#fff;font-weight:700;border-radius:8px;padding:9px 18px;">Áp dụng</button>
            </form>
        @endif
        <div class="small" style="color:#718096;margin-top:8px;">Tiền cọc vẫn tính trên tiền món gốc. Khoản giảm được trừ vào số tiền thanh toán tại quầy.</div>
    </div>
@endif

{{-- ===== KHỐI NÚT / FORM CỌC ===== --}}
@if($canCheckout)
    {{-- Đã có đặt bàn, đang chờ cọc: hiện form + QR (giỏ trống thì QR là 100.000đ) --}}
    <form id="checkoutForm" action="{{ route('cart.checkout') }}" method="POST" enctype="multipart/form-data">
        @csrf
        <input type="hidden" name="reservation_id" value="{{ $latestReservation->id }}">
        <input type="hidden" name="total_price" value="{{ $total }}">
        <input type="hidden" name="deposit_amount" id="deposit_amount_input" value="{{ $depositAmount }}">
        <input type="hidden" name="table_number" value="{{ $reservation['table_id'] }}">
        <input type="hidden" name="order_notes" value="{{ $reservation['notes'] ?? '' }}">

        <div class="payment-methods-box mt-2">
            <h5>
                <i class="fas fa-gem mr-2" style="color: var(--ct-gold-text, #8a6a28);"></i> Phương thức đặt cọc
            </h5>

            {{-- Cọc bắt buộc qua chuyển khoản, không cho chọn phương thức khác --}}
            <input type="hidden" name="payment_method" value="BANK">

            <div class="bank-transfer-card">
                <div class="bank-transfer-header">
                    <i class="fas fa-qrcode"></i>
                    <div>
                        <h6>Chuyển khoản ngân hàng</h6>
                        <small>Quét mã QR bên dưới để đặt cọc giữ bàn</small>
                    </div>
                </div>

<div id="qr-inline-area" style="display:block; text-align:center;">
                    <h6 class="font-weight-bold mb-3">Mã QR thanh toán tự động</h6>
                    <img id="qr-payment-img" src="{{ $qrUrl }}" alt="QR Code Payment" class="img-fluid mb-3">

                    <div class="bank-info-box">
                        <p class="small mb-1">Số tiền cọc cần chuyển: <strong id="qr-deposit-amount" style="color:#c0392b;">{{ number_format($depositAmount, 0, ',', '.') }}đ</strong></p>
                        <p class="small mb-1">Chủ tài khoản: <strong style="color:var(--ft-bg, #111010);">{{ $accountName }}</strong></p>
                        <p class="small mb-0">Nội dung CK: <strong style="color: var(--ct-gold-text, #8a6a28);">{{ $info }}</strong></p>
                    </div>

                    {{-- ĐỒNG HỒ ĐẾM NGƯỢC 30 PHÚT --}}
                    <div id="depositCountdownBox" style="margin-top:12px;padding:10px 12px;font-size:13px;color:#92400E;">
                        <i class="fas fa-hourglass-half mr-1"></i>
                        Thời gian giữ bàn còn lại:
                        <strong id="depositCountdownText" style="font-size:15px;color:#B45309;">30:00</strong>
                        <div class="small mt-1" style="color:#A16207;">Vui lòng hoàn tất chuyển khoản trước khi hết giờ.</div>
                    </div>

                    <div id="depositAutoPayBox" style="margin-top:12px;padding:10px 12px;border-radius:8px;background:#F0FDF4;border:1px solid #BBF7D0;font-size:13px;">
                        <div id="depositAutoPayStatus" style="color:#166534;font-weight:600;">
                            ⏳ Đang tự động lắng nghe giao dịch đặt cọc ({{ $info }})...
                        </div>
                        @if(config('services.bank.allow_simulate'))
                            <button type="button" id="simulateDepositBtn"
                                    style="margin-top:8px;width:100%;border:none;background:#0F766E;color:#fff;font-weight:700;border-radius:8px;padding:9px 12px;cursor:pointer;">
                                ⚡ Giả lập đã nhận tiền cọc {{ number_format($depositAmount, 0, ',', '.') }}đ
                            </button>
                        @endif
                    </div>
                </div>
            </div>
        </div>

        <details style="margin-top:24px;border:1px dashed #cbd5e1;border-radius:10px;padding:12px 16px;background:#f8fafc;text-align:left;">
    <summary style="cursor:pointer;font-weight:600;color:#475569;">
        Đã chuyển khoản nhưng chưa tự động xác nhận? (Gửi biên lai thủ công)
    </summary>
    <div class="text-center mt-3">
        <div class="receipt-upload-box">
            <h5>
                <i class="fas fa-file-invoice-dollar mr-2" style="color: var(--ct-gold-text, #8a6a28);"></i>
                Tải ảnh biên lai chuyển khoản
            </h5>
            <p class="small" style="color:#718096;">
                Chỉ cần dùng khi hệ thống chưa tự động nhận giao dịch hoặc bạn chuyển sai nội dung.
            </p>
            <input type="file" name="receipt" id="receipt-input"
                   accept="image/jpeg,image/png,image/webp">
            <img id="receipt-preview" alt="Xem trước biên lai" style="display:none;">
            <div class="small" style="color:#718096;">Ảnh JPG, PNG hoặc WEBP, tối đa 5MB.</div>
        </div>
        <button type="button" class="btn-checkout" data-toggle="modal" data-target="#billModal">
            Gửi biên lai đối soát <span id="checkout-deposit-text">{{ number_format($depositAmount, 0, ',', '.') }}</span>đ
        </button>
    </div>
</details>
    </form>

@elseif($needReservation)
    {{-- Chưa có đặt bàn: chưa cho cọc, dẫn khách sang trang đặt bàn --}}
    <div style="background:#FCFBF8; border:2px solid #E2E8F0; border-radius:12px; padding:35px 30px; text-align:center; margin:30px 0;">
        <p style="font-size:17px; color:var(--ft-bg, #111010); font-weight:600; margin-bottom:8px;">
            <i class="fas fa-calendar-check mr-2" style="color: var(--ct-gold-text, #8a6a28);"></i>Bạn chưa chọn bàn
        </p>
        <p style="color:#718096; margin-bottom:20px;">
            Vui lòng nhập thông tin đặt bàn (bàn, ngày, giờ) trước khi đặt cọc.
        </p>
        <a href="{{ route('reservation.index') }}" class="btn-checkout"
           style="width:auto; max-width:320px; text-decoration:none; display:inline-block;">
            Đặt bàn ngay
        </a>
        @unless(count($cart))
            <a href="{{ route('menu.index') }}" class="btn-checkout btn-checkout--dark"
               style="width:auto; max-width:320px; text-decoration:none; display:inline-block; margin-left:10px;">
                Thêm món ăn
            </a>
        @endunless
    </div>
@endif
{{-- ===== HẾT KHỐI ===== --}}
    </div>
</div>
</div>{{-- /.cart-page --}}

<div class="modal fade" id="billModal" tabindex="-1" role="dialog" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered" style="max-width: 400px;">
        <div class="modal-content premium-bill">
            <div class="modal-body p-4">
                <div class="bill-header-gold">
                    <img src="{{ asset('images/logo.png') }}" alt="Aurora Garden" style="height: 115px; width: auto;">
                    <!-- <h5 class="bill-title-luxury">Aurora Garden</h5> -->
                    <p class="small text-muted mb-0" style="font-size: 12px;">Đỉnh cao ẩm thực truyền thống</p>
                </div>
                
                <div class="luxury-divider"></div>
                
                <div class="mb-3" style="font-size: 13px; line-height: 1.6;">
                    <p class="mb-1"><span style="color: #718096; display: inline-block; width: 75px;">Số phiếu:</span> <strong>{{ $invoiceNumber }}</strong></p>
                    <p class="mb-1"><span style="color: #718096; display: inline-block; width: 75px;">Thời gian:</span> <strong>{{ $currentDateTime }}</strong></p>
                    <p class="mb-1"><span style="color: #718096; display: inline-block; width: 75px;">Phục vụ:</span> <strong style="color: var(--ct-gold-text, #8a6a28);">{{ $reservation['table'] ?? '1' }}</strong></p>
                    <p class="mb-1"><span style="color: #718096; display: inline-block; width: 75px;">Thanh toán:</span> <strong id="bill-payment-method-text">Chuyển khoản QR (đặt cọc)</strong></p>
                    {{-- ✅ THÊM MỚI: GHI CHÚ TRONG MODAL BILL --}}
                    @if(!$notesEmpty)
                        <p class="mb-1">
                            <span style="color: #718096; display: inline-block; width: 75px;">Ghi chú:</span> 
                            <strong style="color: var(--ct-gold-text, #8a6a28); font-style: italic;">{{ $notesValue }}</strong>
                        </p>
                    @endif
                </div>

                <table class="table-premium mt-3">
                    <thead>
                        <tr>
                            <th class="text-left">Tên món</th>
                            <th class="text-center">SL</th>
                            <th class="text-right">Tổng</th>
                        </tr>
                    </thead>
                    <tbody id="bill-items">
                        @foreach($cart as $item)
                            @if($item['quantity'] > 0)
                            <tr>
                                <td style="font-weight: 500;">{{ $item['name'] }}</td>
                                <td class="text-center">{{ $item['quantity'] }}</td>
                                <td class="text-right">{{ number_format($item['price'] * $item['quantity'], 0, ',', '.') }}đ</td>
                            </tr>
                            @endif
                        @endforeach
                    </tbody>
                </table>
                
               <div class="total-highlight">
    <div class="d-flex justify-content-between align-items-center">
        <span class="font-weight-bold" style="font-size: 14px; letter-spacing: .3px;">Tổng hóa đơn</span>
        <span class="h5 mb-0 font-weight-bold" id="bill-total">{{ number_format($total, 0, ',', '.') }}đ</span>
    </div>
</div>
<div class="total-highlight" style="margin-top: 8px; background:#FFFDF8; color:var(--ft-bg, #111010); border:1px dashed var(--ft-gold, #c9a45c);">
    <div class="d-flex justify-content-between" id="bill-discount-row" style="font-size:13px; color:#2f855a;@if(!$promotionDiscount) display:none;@endif">
        <span>Khuyến mãi</span><strong id="bill-discount">− {{ number_format($promotionDiscount, 0, ',', '.') }}đ</strong>
    </div>
    <div class="d-flex justify-content-between" style="font-size:13px;">
        <span>Đặt cọc</span><strong style="color: var(--ct-gold-text, #8a6a28);" id="bill-deposit">{{ number_format($depositAmount, 0, ',', '.') }}đ</strong>
    </div>
    <div class="d-flex justify-content-between" style="font-size:13px; color:#718096;">
        <span>Còn lại tại quầy</span><span id="bill-remaining">{{ number_format($remainingAmount, 0, ',', '.') }}đ</span>
    </div>
</div>
                {{-- (đã bỏ một thẻ </div> thừa ở đây: nó đóng .modal-body quá sớm) --}}

                <div class="text-center mt-4">
                    <p style="font-size: 12px; font-style: italic; color: #718096;" class="mb-0">Trân trọng cảm ơn quý khách!</p>
                </div>
                
                <button type="button" class="btn-luxury-pay" onclick="submitOrder()">Xác nhận thanh toán</button>
            </div>
        </div>
    </div>
</div>

<script>
    // Hằng số & hàm tạo QR: đặt ở phạm vi toàn cục để updateGrandTotal() và các hàm khác dùng được
        const QR_BANK_ID = "{{ $bankID }}";
const QR_ACCOUNT_NO = "{{ $accountNo }}";
const QR_ACCOUNT_NAME = "{{ $nameEncoded }}";
const QR_INFO = "{{ $infoEncoded }}";

// ==== PROMO-JS-START ====
// Quy tắc khuyến mãi (khớp Promotion::discountFor ở PHP) — chỉ để hiển thị khi khách bấm +/-
@php
    $promoJs = (isset($appliedPromotion) && $appliedPromotion && empty($promotionError))
        ? ['type' => $appliedPromotion->discount_type, 'value' => (int) $appliedPromotion->discount_value,
           'min' => (int) $appliedPromotion->min_order_amount]
        : null;
    $promoListJs = $promoOptions ?? [];
@endphp
const PROMO = @json($promoJs);
const PROMO_LIST = @json($promoListJs);

function promoDiscountOf(p, total) {
    const d = p.type === 'percent' ? Math.floor(total * p.value / 100) : p.value;
    return Math.max(0, Math.min(d, total));
}
function calcPromoDiscount(total) {
    if (!PROMO || total <= 0 || total < PROMO.min) return 0;
    return promoDiscountOf(PROMO, total);
}

// Dropdown mã khuyến mãi: mã hợp lệ với tổng tiền món hiện tại => chọn được;
// mã chưa hợp lệ => hiện mờ kèm "Đơn cần tối thiểu ... để dùng mã".
function renderPromoOptions(total) {
    const sel = document.getElementById('promo-select');
    if (!sel) return;
    const fmt = n => new Intl.NumberFormat('vi-VN').format(n) + 'đ';
    const btn = document.getElementById('promo-apply-btn');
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

    if (btn) btn.disabled = valid.length === 0;
}
// ==== PROMO-JS-END ====
document.addEventListener('DOMContentLoaded', function () { renderPromoOptions({{ (int) $total }}); });

function buildQrUrl(amount) {
    return `https://img.vietqr.io/image/${QR_BANK_ID}-${QR_ACCOUNT_NO}-compact.png?amount=${amount}&addInfo=${QR_INFO}&accountName=${QR_ACCOUNT_NAME}`;
}

    function changeQty(btn, value) {
        const row = btn.closest('tr');
        const input = row.querySelector('.qty-input');
        const stockAvailable = parseInt(input.dataset.stock);
        const menuId = input.dataset.id;
        
        let qty = parseInt(input.value);
        let newQty = qty + value;

        if (newQty < 0) return; 

        if (newQty === 0) {
            if (confirm('Bạn có chắc chắn muốn bỏ món này khỏi thực đơn?')) {
                row.remove();
                try { updateGrandTotal(); } catch (e) { console.error(e); }
            } else {
                return;
            }
        } else {
            if (value > 0 && newQty > stockAvailable) {
                alert('Hết hàng! Còn ' + stockAvailable + ' phần.');
                return;
            }
            input.value = newQty;
            try { updateRowTotal(row); updateGrandTotal(); } catch (e) { console.error(e); }
        }

        fetch('{{ route("cart.update") }}', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': '{{ csrf_token() }}'
            },
            body: JSON.stringify({ 
                id: menuId, 
                quantity: newQty
            })
        })
        .then(response => response.json())
        .then(data => {
            if(!data.success) {
                alert(data.message || "Có lỗi xảy ra, vui lòng thử lại!");
                location.reload();
            } else {
                location.reload();
            }
        })
        .catch(error => console.error('Lỗi đồng bộ:', error));
    }

    function updateRowTotal(row) {
        const qty = parseInt(row.querySelector('.qty-input').value);
        const price = parseInt(row.querySelector('.qty-input').dataset.price);
        row.querySelector('.font-weight-bold').innerText = new Intl.NumberFormat('vi-VN').format(qty * price) + 'đ';
    }

   // Vẽ lại hoá đơn (modal) theo đúng các món đang có trong bảng, để luôn khớp khi bấm +/-
   function refreshBill(total, depositAmount, remainingAmount, discount) {
    discount = discount || 0;
    const fmt = n => new Intl.NumberFormat('vi-VN').format(n) + 'đ';
    const tbody = document.getElementById('bill-items');
    if (tbody) {
        tbody.innerHTML = '';
        document.querySelectorAll('.table-order tbody tr').forEach(row => {
            const input = row.querySelector('.qty-input');
            if (!input) return;
            const qty = parseInt(input.value);
            if (!(qty > 0)) return;
            const name = row.querySelector('strong') ? row.querySelector('strong').textContent : '';
            const tr = document.createElement('tr');
            const tdName = document.createElement('td');
            tdName.style.fontWeight = '500';
            tdName.textContent = name;                 // textContent: không chèn HTML (chống XSS)
            const tdQty = document.createElement('td');
            tdQty.className = 'text-center';
            tdQty.textContent = qty;
            const tdSum = document.createElement('td');
            tdSum.className = 'text-right';
            tdSum.textContent = fmt(qty * parseInt(input.dataset.price));
            tr.append(tdName, tdQty, tdSum);
            tbody.appendChild(tr);
        });
    }
    const set = (id, v) => { const el = document.getElementById(id); if (el) el.textContent = fmt(v); };
    set('bill-total', total);
    const dRow = document.getElementById('bill-discount-row');
    if (dRow) {
        dRow.style.display = discount > 0 ? 'flex' : 'none';
        const dEl = document.getElementById('bill-discount');
        if (dEl) dEl.textContent = '− ' + fmt(discount);
    }
    set('bill-deposit', depositAmount);
    set('bill-remaining', remainingAmount);
   }

   function updateGrandTotal() {
    let total = 0;
    document.querySelectorAll('.qty-input').forEach(input => {
        total += parseInt(input.value) * parseInt(input.dataset.price);
    });

    // Phải khớp Reservation::calcDeposit() ở PHP: có món 20%, không món 100.000đ
const TABLE_ONLY_DEPOSIT = {{ \App\Models\Reservation::TABLE_ONLY_DEPOSIT }};
const depositAmount = total > 0 ? Math.round(total * 20 / 100) : TABLE_ONLY_DEPOSIT;
    const promoDiscount = calcPromoDiscount(total);
    const remainingAmount = Math.max(0, total - promoDiscount - depositAmount);

    document.getElementById('grand-total-text').innerText = new Intl.NumberFormat('vi-VN').format(total) + ' VNĐ';
    document.getElementById('deposit-total-text').innerText = new Intl.NumberFormat('vi-VN').format(depositAmount) + ' VNĐ';
    const btnDeposit = document.getElementById('checkout-deposit-text');
    if (btnDeposit) btnDeposit.innerText = new Intl.NumberFormat('vi-VN').format(depositAmount);
    const qrDeposit = document.getElementById('qr-deposit-amount');
    if (qrDeposit) qrDeposit.innerText = new Intl.NumberFormat('vi-VN').format(depositAmount) + 'đ';
    document.getElementById('remaining-total-text').innerText = new Intl.NumberFormat('vi-VN').format(remainingAmount) + ' VNĐ';

    const promoRow = document.getElementById('promo-row');
    if (promoRow) {
        promoRow.style.display = promoDiscount > 0 ? '' : 'none';
        document.getElementById('promo-discount-text').innerText = '− ' + new Intl.NumberFormat('vi-VN').format(promoDiscount) + ' VNĐ';
    }

    refreshBill(total, depositAmount, remainingAmount, promoDiscount);
    renderPromoOptions(total);

        const totalInput = document.querySelector('input[name="total_price"]');
    if (totalInput) totalInput.value = total;
    const depositInput = document.getElementById('deposit_amount_input');
    if (depositInput) depositInput.value = depositAmount;

    const qrImg = document.getElementById('qr-payment-img');
    if (qrImg) {
        qrImg.src = buildQrUrl(depositAmount);
    }
}

       function submitOrder() {
        const receipt = document.getElementById('receipt-input');
        if (receipt && !receipt.files.length) {
            alert('Vui lòng tải ảnh biên lai chuyển khoản trước khi xác nhận đặt cọc.');
            return;
        }
        if (window.__checkoutSubmitting) return;   // chống bấm nhiều lần -> không gửi trùng biên lai
        window.__checkoutSubmitting = true;
        document.querySelectorAll('.btn-luxury-pay, .btn-checkout').forEach(function (b) { b.disabled = true; });
        document.getElementById('checkoutForm').submit();
    }

    // Xem trước ảnh biên lai + chặn mở hóa đơn khi chưa chọn ảnh
    document.addEventListener('DOMContentLoaded', function () {
        const input = document.getElementById('receipt-input');
        const preview = document.getElementById('receipt-preview');
        const openBtn = document.querySelector('[data-target="#billModal"]');
        if (!input) return;

        input.addEventListener('change', function () {
            const file = this.files[0];
            if (!file) { preview.style.display = 'none'; return; }
            if (file.size > 5 * 1024 * 1024) {
                alert('Ảnh biên lai tối đa 5MB.');
                this.value = '';
                preview.style.display = 'none';
                return;
            }
            preview.src = URL.createObjectURL(file);
            preview.style.display = 'block';
        });

        if (openBtn) {
            openBtn.addEventListener('click', function (e) {
                if (!input.files.length) {
                    e.preventDefault();
                    e.stopPropagation();
                    alert('Vui lòng tải ảnh biên lai chuyển khoản trước khi xác nhận đặt cọc.');
                    input.focus();
                }
            }, true);
        }
    });

    document.addEventListener('DOMContentLoaded', function () {
        const qrArea = document.getElementById('qr-inline-area');
        const labelCod = document.getElementById('label-cod');
        const labelBank = document.getElementById('label-bank');
        const radios = document.querySelectorAll('input[name="payment_method"]');

       function updateUI(value) {
    const methodText = document.getElementById('bill-payment-method-text');
    if (value === 'BANK') {
        qrArea.style.display = 'block';
        labelBank.classList.add('active');
        labelCod.classList.remove('active');
        if (methodText) methodText.innerText = 'Chuyển khoản QR';

        const currentDeposit = document.getElementById('deposit_amount_input').value;
        document.getElementById('qr-payment-img').src = buildQrUrl(currentDeposit);
    } else {
        qrArea.style.display = 'none';
        labelCod.classList.add('active');
        labelBank.classList.remove('active');
        if (methodText) methodText.innerText = 'Tại bàn (tiền mặt / POS)';
    }
}
        radios.forEach(radio => {
            radio.addEventListener('change', function () {
                updateUI(this.value);
            });
        });
    });
</script>
@endsection

@section('scripts')
    @if (session('success'))
        <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
        <script>
            document.addEventListener('DOMContentLoaded', function () {
                if (typeof Swal === 'undefined') return;
                const fallback = document.getElementById('reservation-success-fallback');
                if (fallback) fallback.remove();

                Swal.fire({
                    icon: 'success',
                    title: 'Đã ghi nhận đặt bàn!',
                    text: @json(session('success')),
                    timer: 1000,
                    timerProgressBar: true,
                    confirmButtonColor: '#1A2228'
                });
            });
        </script>
    @endif

    @if($canCheckout && $latestReservation)
        <script>
            (function () {
                const depositStatusUrl = @json(route('cart.depositStatus', $latestReservation->id));
                const simulateUrl      = @json(route('cart.simulateDeposit', $latestReservation->id));
                const csrfToken        = @json(csrf_token());
                const expiresAtMs      = {{ $latestReservation->created_at->copy()->addMinutes(30)->getTimestamp() * 1000 }}; // thời gian 30 phút kể từ lúc tạo đặt bàn 
                let depositPollTimer   = null;
                let countdownTimer     = null;

                function startDepositCountdown() {
                    const boxEl  = document.getElementById('depositCountdownBox');
                    const textEl = document.getElementById('depositCountdownText');
                    if (!boxEl || !textEl) return;

                    function tick() {
                        const diffSec = Math.floor((expiresAtMs - Date.now()) / 1000);
                        if (diffSec <= 0) {
    if (countdownTimer) clearInterval(countdownTimer);
    if (depositPollTimer) clearInterval(depositPollTimer);
    textEl.textContent = '00:00';
    boxEl.style.background = '#FEF2F2';
    boxEl.style.borderColor = '#FECACA';
    boxEl.style.color = '#991B1B';
    boxEl.innerHTML = '<strong>⛔ Đã hết thời gian thanh toán cọc.</strong> Hệ thống đang hủy đơn và giải phóng bàn...';
    const simBtn = document.getElementById('simulateDepositBtn');
    if (simBtn) simBtn.disabled = true;

    checkDepositStatus();
    return;
}
                        const mins = String(Math.floor(diffSec / 60)).padStart(2, '0');
                        const secs = String(diffSec % 60).padStart(2, '0');
                        textEl.textContent = `${mins}:${secs}`;
                    }

                    tick();
                    countdownTimer = setInterval(tick, 1000);
                }

                async function checkDepositStatus() {
                    try {
                        const res = await fetch(depositStatusUrl, { headers: { 'Accept': 'application/json' } });
                        if (!res.ok) return;
                        const data = await res.json();
                        if (data.expired) {
    if (countdownTimer) clearInterval(countdownTimer);
    if (depositPollTimer) clearInterval(depositPollTimer);
    const boxEl = document.getElementById('depositCountdownBox');
    if (boxEl) {
        boxEl.style.background = '#FEF2F2';
        boxEl.style.borderColor = '#FECACA';
        boxEl.style.color = '#991B1B';
        boxEl.innerHTML = `<strong>⛔ Đơn đặt bàn đã bị hủy do hết hạn thanh toán cọc.</strong> <a href="${data.redirect_url}">Xem lịch sử đặt bàn</a>.`;
    }
    const simBtn = document.getElementById('simulateDepositBtn');
    if (simBtn) simBtn.disabled = true;
}
                    } catch (e) {
                        // Bỏ qua lỗi mạng tạm thời
                    }
                }
async function checkDepositStatus() {
    try {
        const res = await fetch(depositStatusUrl, { headers: { 'Accept': 'application/json' } });
        if (!res.ok) return;
        const data = await res.json();

        if (data.paid) {
            if (countdownTimer) clearInterval(countdownTimer);
            if (depositPollTimer) clearInterval(depositPollTimer);
            const statusEl = document.getElementById('depositAutoPayStatus');
            if (statusEl) {
                statusEl.textContent = '✅ Đã tự động nhận tiền cọc! Đang chuyển sang lịch sử đặt bàn...';
            }

            const overlay = document.createElement('div');
            overlay.style.cssText = 'position:fixed;inset:0;background:rgba(0,0,0,0.45);display:flex;align-items:center;justify-content:center;z-index:9999;';
            overlay.innerHTML = `
                <div style="background:#fff;border-radius:14px;padding:28px 32px;text-align:center;max-width:380px;box-shadow:0 20px 50px rgba(0,0,0,0.25);">
                    <div style="font-size:48px;margin-bottom:10px;">✅</div>
                    <h3 style="margin:0 0 8px;color:#166534;font-size:20px;">Đặt cọc thành công!</h3>
                    <p style="margin:0 0 18px;color:#475569;font-size:14px;">Hệ thống đã tự động xác nhận tiền cọc và giữ bàn cho bạn.</p>
                    <a href="${data.redirect_url}" style="display:inline-block;background:#16A34A;color:#fff;text-decoration:none;font-weight:700;padding:10px 22px;border-radius:8px;">Xem lịch sử đặt bàn</a>
                    <div style="margin-top:10px;font-size:12px;color:#94A3B8;">Tự động chuyển sau 3 giây...</div>
                </div>
            `;
            document.body.appendChild(overlay);

            setTimeout(() => { window.location.href = data.redirect_url; }, 3000);
            return;
        }

        if (data.expired) {
            if (countdownTimer) clearInterval(countdownTimer);
            if (depositPollTimer) clearInterval(depositPollTimer);
            const boxEl = document.getElementById('depositCountdownBox');
            if (boxEl) {
                boxEl.style.background = '#FEF2F2';
                boxEl.style.borderColor = '#FECACA';
                boxEl.style.color = '#991B1B';
                boxEl.innerHTML = `<strong>⛔ Đơn đặt bàn đã bị hủy do hết hạn thanh toán cọc.</strong> <a href="${data.redirect_url}">Xem lịch sử đặt bàn</a>.`;
            }
            const simBtn = document.getElementById('simulateDepositBtn');
            if (simBtn) simBtn.disabled = true;
        }
    } catch (e) {
        // Bỏ qua lỗi mạng tạm thời
    }
}
                document.addEventListener('DOMContentLoaded', function () {
                    checkDepositStatus();
                    depositPollTimer = setInterval(checkDepositStatus, 3000);
startDepositCountdown();
                    const simDepBtn = document.getElementById('simulateDepositBtn');
                    if (simDepBtn) {
                        simDepBtn.addEventListener('click', async function () {
                            simDepBtn.disabled = true;
                            simDepBtn.textContent = '⏳ Đang gửi tín hiệu giả lập cọc...';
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
                                    alert(data.message || 'Không thể giả lập đặt cọc.');
                                    simDepBtn.disabled = false;
                                    simDepBtn.textContent = '⚡ Giả lập đã nhận tiền cọc';
                                    return;
                                }
                                checkDepositStatus();
                            } catch (e) {
                                alert('Lỗi kết nối khi giả lập đặt cọc.');
                                simDepBtn.disabled = false;
                                simDepBtn.textContent = '⚡ Giả lập đã nhận tiền cọc';
                            }
                        });
                    }
                });
            })();
        </script>
    @endif
@endsection
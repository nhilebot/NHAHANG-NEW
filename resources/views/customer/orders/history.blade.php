@extends('layouts.customer')

@section('title', 'Lịch sử giao dịch')

@section('head')
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">

<link rel="stylesheet" href="{{ asset('css/customer/orders-history.css') }}?v=2">
@endsection

@section('content')
<div class="history-container">
    <h2 class="title-page">Lịch sử giao dịch</h2>

    <p class="history-subtitle">
        Theo dõi các lượt đặt bàn và đơn hàng của bạn tại Aurora Graden.
    </p>

    {{-- THÔNG BÁO --}}
    @if(session('success'))
        <div class="flash-message flash-success">
            <i class="fa-solid fa-circle-check"></i>
            {{ session('success') }}
        </div>
    @endif

    @if(session('error'))
        <div class="flash-message flash-error">
            <i class="fa-solid fa-circle-exclamation"></i>
            {{ session('error') }}
        </div>
    @endif

    {{-- BỘ LỌC CHUNG --}}
    <div class="order-tabs">
        <div class="tab-item" onclick="filterTransactions('all', this)">
            <i class="fa-solid fa-layer-group"></i> Tất cả
        </div>
        <div class="tab-item" onclick="filterTransactions('reservation', this)">
            <i class="fa-solid fa-calendar-check"></i> Đặt bàn
        </div>
        <div class="tab-item active" onclick="filterTransactions('order', this)">
            <i class="fa-solid fa-receipt"></i> Đơn hàng
        </div>
    </div>

    <div id="transaction-wrapper" class="transaction-list">

        {{-- LỊCH SỬ ĐẶT BÀN --}}
        @forelse($reservations as $reservation)
            @php
                $reservationDateTime = $reservation->bookingAt();

                // Khách tự hủy trực tiếp: đơn chưa cọc, hoặc đã được xác nhận cọc (chưa check-in).
                // Hoàn/mất cọc do server quyết định (config/booking.php).
                $canCancel = $reservation->canCustomerCancel();
                $depositHeld = $reservation->hasDepositHeld();
                $bookingAtTs = $reservationDateTime?->getTimestamp() ?? 0;

                $reservationStatusText = match ($reservation->status) {
                    'pending_deposit' => $reservation->payment_status === 'deposit_submitted'
                        ? ($reservation->deposit_check_status === 'not_found'
                            ? 'Nhân viên đang đối chiếu giao dịch'
                            : 'Đã gửi biên lai - chờ nhân viên xác nhận')
                        : 'Chờ khách thanh toán cọc',
                    'pending' => 'Chờ xác nhận đặt bàn',
                    'confirmed' => 'Đã xác nhận',
                    'arrived' => 'Khách đã đến',
                    'serving' => 'Đang phục vụ',
                    'ready' => 'Món ăn đã sẵn sàng',
                    'served' => 'Đã phục vụ',
                    'completed' => 'Hoàn tất',
                    'cancelled' => match (true) {
                        $reservation->cancellation_status === 'expired' => 'Đã hủy do hết hạn cọc',
                        $reservation->cancel_type === 'no_show'         => 'Đã hủy - khách không đến',
                        default                                         => 'Đã hủy',
                    },
                    default => $reservation->status,
                };

                $reservationStatusClass = match ($reservation->status) {
                    'pending_deposit', 'pending' => 'status-pending',
                    'confirmed' => 'status-confirmed',
                    'arrived', 'serving', 'ready', 'served' => 'status-serving',
                    'completed' => 'status-completed',
                    'cancelled' => 'status-cancelled',
                    default => 'status-pending',
                };
            @endphp

            <div class="order-block transaction-item" data-type="reservation">
                <div class="order-header">
                    <span class="order-id">
                        <i class="fa-solid fa-calendar-check"></i>
                        ĐẶT BÀN {{ $reservation->code ?? ('#' . $reservation->id) }}
                    </span>

                    <span class="status-badge {{ $reservationStatusClass }}">
                        {{ $reservationStatusText }}
                    </span>
                </div>

                <div class="transaction-content">
                    <div class="transaction-info">
                        <div class="info-item">
                            <strong><i class="fa-solid fa-calendar-days"></i> Ngày giờ đặt bàn</strong>
                            {{ $reservationDateTime->format('H:i - d/m/Y') }}
                        </div>

                        <div class="info-item">
                            <strong><i class="fa-solid fa-chair"></i> Bàn số</strong>
                            {{ $reservation->table->name ?? $reservation->table_id }}
                        </div>

                        <div class="info-item">
                            <strong><i class="fa-solid fa-wallet"></i> Tiền cọc</strong>
                            {{ number_format($reservation->deposit_amount ?? 0, 0, ',', '.') }}đ
                        </div>

                        <div class="info-item">
                            <strong><i class="fa-solid fa-receipt"></i> Tổng tiền món</strong>
                            {{ number_format($reservation->total_price ?? 0, 0, ',', '.') }}đ
                        </div>

                        <div class="info-item">
                            <strong><i class="fa-solid fa-credit-card"></i> Thanh toán cọc</strong>
                            {{ $reservation->depositStateLabel() }}
                        </div>

                        @if(in_array($reservation->payment_status, ['deposit_submitted', 'deposit_paid'], true) && $reservation->depositSubmittedTime())
                            <div class="info-item">
                                <strong><i class="fa-solid fa-paper-plane"></i> Gửi biên lai lúc</strong>
                                {{ $reservation->depositSubmittedTime()->format('H:i d/m/Y') }}
                            </div>
                        @endif

                        @if($reservation->payment_status === 'deposit_paid' && $reservation->deposit_paid_at)
                            <div class="info-item">
                                <strong><i class="fa-solid fa-circle-check"></i> Nhân viên xác nhận lúc</strong>
                                {{ $reservation->deposit_paid_at->format('H:i d/m/Y') }}
                            </div>
                        @endif
                    </div>

                    @if($reservation->cancellation_status === 'pending')
                        <div class="cancellation-message cancellation-pending">
                            <i class="fa-solid fa-clock"></i>
                            Yêu cầu hủy đang chờ nhân viên xử lý.
                        </div>
                 
@elseif($reservation->cancellation_status === 'approved')
    <div class="cancellation-message cancellation-approved">
        <i class="fa-solid fa-circle-check"></i>
        Yêu cầu hủy đã được duyệt.
    </div>

    {{-- TRẠNG THÁI HOÀN TIỀN CỌC --}}
    @if($reservation->refund_status === 'pending')
        <div class="cancellation-message cancellation-pending">
            <i class="fa-solid fa-clock"></i>
            Tiền cọc đang chờ nhân viên hoàn trả.

            <div>
                Số tiền chờ hoàn:
                <strong>
                    {{ number_format($reservation->deposit_amount ?? 0, 0, ',', '.') }}đ
                </strong>
            </div>
        </div>

    @elseif($reservation->refund_status === 'refunded')
        <div class="cancellation-message cancellation-approved">
            <i class="fa-solid fa-circle-check"></i>
            Tiền cọc đã được hoàn trả.

            <div>
                Số tiền đã hoàn:
                <strong>
                    {{ number_format($reservation->deposit_amount ?? 0, 0, ',', '.') }}đ
                </strong>
            </div>

            <div>
                Thời gian hoàn:
                <strong>
                    {{ $reservation->refunded_at?->format('H:i - d/m/Y') ?? 'Chưa cập nhật' }}
                </strong>
            </div>
        </div>
    @endif
                    @elseif($reservation->cancellation_status === 'rejected')
                        <div class="cancellation-message cancellation-rejected">
                            <i class="fa-solid fa-circle-xmark"></i>
                            Yêu cầu hủy đã bị từ chối.
                        </div>
                    @endif

                    {{-- KẾT QUẢ HỦY: HOÀN / MẤT CỌC --}}
                    @if($reservation->status === 'cancelled' && $reservation->cancel_type)
                        @if($reservation->refund_status === 'refunded')
                            <div class="cancellation-message cancellation-approved">
                                <i class="fa-solid fa-circle-check"></i>
                                Đã hủy đặt bàn. Tiền cọc <strong>{{ number_format($reservation->deposit_amount ?? 0, 0, ',', '.') }}đ</strong> đã được hoàn 100%.
                                @if($reservation->refunded_at)
                                    <div>Thời gian: <strong>{{ $reservation->refunded_at->timezone(config('booking.timezone'))->format('H:i - d/m/Y') }}</strong></div>
                                @endif
                            </div>
                        @elseif($reservation->refund_status === 'forfeited')
                            <div class="cancellation-message cancellation-rejected">
                                <i class="fa-solid fa-circle-xmark"></i>
                                @if($reservation->cancel_type === 'no_show')
                                    Bạn không đến nhận bàn trong thời gian giữ bàn nên tiền cọc <strong>{{ number_format($reservation->deposit_amount ?? 0, 0, ',', '.') }}đ</strong> không được hoàn lại.
                                @else
                                    Hủy sau thời hạn hủy miễn phí nên tiền cọc <strong>{{ number_format($reservation->deposit_amount ?? 0, 0, ',', '.') }}đ</strong> không được hoàn lại.
                                @endif
                            </div>
                        @elseif($reservation->refund_status === 'pending' && $reservation->cancel_type === 'free')
                            <div class="cancellation-message cancellation-pending">
                                <i class="fa-solid fa-clock"></i>
                                Đã hủy đặt bàn. Tiền cọc <strong>{{ number_format($reservation->deposit_amount ?? 0, 0, ',', '.') }}đ</strong> đang chờ nhà hàng chuyển khoản hoàn lại.
                            </div>
                        @elseif($reservation->refund_status === 'pending')
                            <div class="cancellation-message cancellation-pending">
                                <i class="fa-solid fa-clock"></i>
                                Đơn đã hủy. Nhà hàng sẽ đối soát khoản chuyển khoản của bạn và liên hệ nếu cần hoàn tiền.
                            </div>
                        @endif
                    @endif

                    @if($canCancel && $reservationDateTime)
                        <form class="cancel-form js-cancel-reservation"
                              action="{{ route('reservations.cancel', $reservation->id) }}"
                              method="POST"
                              data-deposit-held="{{ $depositHeld ? 1 : 0 }}"
                              data-booking-ts="{{ $bookingAtTs }}"
                              data-free-seconds="{{ \App\Models\Reservation::freeCancelMinutes() * 60 }}"
                              data-server-now="{{ now()->getTimestamp() }}"
                              data-late-msg="{{ \App\Models\Reservation::lateCancelWarning() }}"
                              data-free-msg="Bạn chắc chắn muốn hủy đặt bàn? Tiền cọc {{ number_format($reservation->deposit_amount ?? 0, 0, ',', '.') }}đ sẽ được hoàn 100%."
                              data-unpaid-msg="Bạn chắc chắn muốn hủy đặt bàn này?">
                            @csrf
                            <input type="hidden" name="confirm_late" value="0">

                            <label for="cancel-reason-{{ $reservation->id }}">
                                Lý do hủy (không bắt buộc)
                            </label>

                            <textarea
                                id="cancel-reason-{{ $reservation->id }}"
                                name="cancellation_reason"
                                rows="2"
                                maxlength="1000"
                                placeholder="Nhập lý do nếu có..."
                            ></textarea>

                            <button type="submit" class="btn-request-cancel">
                                <i class="fa-solid fa-ban"></i>
                                Hủy đặt bàn
                            </button>

                            @if($depositHeld)
                                <p class="cancel-note">
                                    Hủy trước giờ hẹn tối thiểu {{ \App\Models\Reservation::freeCancelMinutes() }} phút: hoàn 100% tiền cọc.
                                    Hủy muộn hơn: mất toàn bộ tiền cọc.
                                    Không đến trong {{ \App\Models\Reservation::noShowGraceMinutes() }} phút sau giờ hẹn: bàn được mở lại và mất cọc.
                                </p>
                            @endif
                        </form>
                    @endif

                                     {{-- THÔNG BÁO TRẠNG THÁI CỌC --}}
                    @if($reservation->status === 'pending_deposit' && $reservation->payment_status === 'deposit_submitted')
                        <div class="cancellation-message cancellation-pending">
                            <i class="fa-solid fa-clock"></i>
                            @if($reservation->deposit_check_status === 'not_found')
                                Nhân viên đang đối chiếu giao dịch của bạn. Đơn vẫn được giữ; nhà hàng có thể liên hệ để kiểm tra thêm.
                            @else
                                Đã gửi biên lai. Đơn đặt bàn đang chờ nhân viên xác nhận thanh toán.
                            @endif
                        </div>
                    @elseif($reservation->status === 'pending_deposit' && $reservation->payment_status === 'unpaid')
                        <div class="cancellation-message cancellation-pending">
                            <i class="fa-solid fa-hourglass-half"></i>
                            Vui lòng chuyển khoản tiền cọc và gửi biên lai để nhà hàng xác nhận giữ bàn.
                        </div>
                   @elseif($reservation->payment_status === 'deposit_paid' && $reservation->status !== 'cancelled')
    <div class="cancellation-message cancellation-approved">
        <i class="fa-solid fa-circle-check"></i>

        @if($reservation->status === 'confirmed')
            Nhà hàng đã xác nhận đặt bàn và nhận tiền cọc của bạn.
        @else
            Nhà hàng đã xác nhận nhận tiền cọc của bạn.
        @endif
    </div>
@endif

                    {{-- BIÊN LAI CHUYỂN KHOẢN CỌC (chỉ xem; ảnh được tải lên ở bước đặt cọc) --}}
                    @if($reservation->receipts->isNotEmpty())
                        <div class="receipt-box">
                            <div class="receipt-title">
                                <i class="fa-solid fa-file-invoice-dollar"></i>
                                Biên lai chuyển khoản cọc
                            </div>
                            <div class="receipt-list">
                                @foreach($reservation->receipts as $receipt)
                                    <a href="{{ route('deposit-receipts.show', $receipt->id) }}"
                                       target="_blank" rel="noopener"
                                       class="receipt-thumb" title="Bấm để xem ảnh gốc">
                                        <img src="{{ route('deposit-receipts.show', $receipt->id) }}"
                                             alt="Biên lai {{ $loop->iteration }}">
                                        <span>{{ $receipt->created_at->format('H:i d/m/Y') }}</span>
                                    </a>
                                @endforeach
                            </div>
                        </div>
                    @endif

                 
                </div>

                <div class="order-footer">
                    <span class="total-label">
                        <i class="fa-solid fa-circle-info"></i>
                        {{ number_format($reservation->total_price ?? 0, 0, ',', '.') }}đ ·
                        Cọc {{ number_format($reservation->deposit_amount ?? 0, 0, ',', '.') }}đ
                    </span>
                    <div class="transaction-actions">
                        <button class="btn-detail" type="button"
                                onclick="toggleDetail('reservation-detail-{{ $reservation->id }}')">
                            <i class="fa-solid fa-eye"></i> Xem chi tiết
                        </button>
                        @if($reservation->id === $editableReservationId)
                            <a class="btn-detail"
                               href="{{ route('cart.index', ['reservation_id' => $reservation->id]) }}">
                                <i class="fa-solid fa-credit-card"></i> Tiếp tục thanh toán cọc
                            </a>
                            <a class="btn-detail"
                               href="{{ route('reservation.index', ['reservation_id' => $reservation->id]) }}">
                                <i class="fa-solid fa-pen"></i> Chỉnh sửa
                            </a>
                        @elseif($reservation->status === 'pending_deposit' && $reservation->payment_status === 'deposit_submitted')
                            <span>Đang chờ nhân viên đối soát; không thể chỉnh sửa đơn.</span>
                        @elseif($reservation->status === 'pending_deposit' && $reservation->payment_status === 'unpaid')
                            <span>Chỉ yêu cầu chờ cọc mới nhất được tiếp tục thanh toán hoặc chỉnh sửa.</span>
                        @endif
                    </div>
                </div>

                <div id="reservation-detail-{{ $reservation->id }}" class="detail-box" style="display:none;">
                    <section class="detail-section">
                        <h3 class="detail-section-title">Thông tin khách hàng</h3>
                        <div class="transaction-info">
                            <div class="info-item">
                                <strong><i class="fa-solid fa-user"></i> Họ tên</strong>
                                {{ $reservation->full_name }}
                            </div>
                            <div class="info-item">
                                <strong><i class="fa-solid fa-phone"></i> Số điện thoại</strong>
                                {{ $reservation->phone }}
                            </div>
                            @if($reservation->email)
                                <div class="info-item">
                                    <strong><i class="fa-solid fa-envelope"></i> Email</strong>
                                    {{ $reservation->email }}
                                </div>
                            @endif
                            <div class="info-item">
                                <strong><i class="fa-solid fa-calendar-days"></i> Ngày giờ đặt</strong>
                                {{ $reservationDateTime->format('H:i - d/m/Y') }}
                            </div>
                            <div class="info-item">
                                <strong><i class="fa-solid fa-chair"></i> Bàn</strong>
                                {{ $reservation->table->name ?? ('Bàn ' . $reservation->table_id) }}
                            </div>
                        </div>
                    </section>

                    <section class="detail-section">
                        <h3 class="detail-section-title">Chi tiết đơn hàng</h3>
                        <div class="product-list">
                            @forelse($reservation->reservationItems as $line)
                                @if($line->active_quantity > 0)
                                    <div class="product-row">
                                        <div class="product-detail">
                                            <div class="product-name">{{ $line->menu_name }}</div>
                                            <div class="product-qty">Số lượng: {{ $line->active_quantity }}</div>
                                        </div>
                                        <div class="product-price">
                                            {{ number_format($line->line_total, 0, ',', '.') }}đ
                                        </div>
                                    </div>
                                @endif
                            @empty
                                @foreach($reservation->cart_data ?? [] as $line)
                                    <div class="product-row">
                                        <div class="product-detail">
                                            <div class="product-name">{{ $line['name'] ?? 'Món ăn' }}</div>
                                            <div class="product-qty">Số lượng: {{ $line['quantity'] ?? 0 }}</div>
                                        </div>
                                        <div class="product-price">
                                            {{ number_format(($line['price'] ?? 0) * ($line['quantity'] ?? 0), 0, ',', '.') }}đ
                                        </div>
                                    </div>
                                @endforeach
                            @endforelse
                        </div>
                    </section>

                    <section class="detail-section">
                        <h3 class="detail-section-title">Thông tin hóa đơn</h3>
                        <div class="transaction-info">
                            @if(($reservation->discount_amount ?? 0) > 0)
                                <div class="info-item">
                                    <strong><i class="fa-solid fa-tag"></i> Giảm giá</strong>
                                    {{ number_format($reservation->discount_amount, 0, ',', '.') }}đ
                                </div>
                            @endif
                            <div class="info-item">
                                <strong><i class="fa-solid fa-receipt"></i> Tổng tiền món</strong>
                                {{ number_format($reservation->total_price ?? 0, 0, ',', '.') }}đ
                            </div>
                        </div>
                    </section>

                    <section class="detail-section">
                        <h3 class="detail-section-title">Thông tin thanh toán</h3>
                        <div class="transaction-info">
                            <div class="info-item">
                                <strong><i class="fa-solid fa-wallet"></i> Tiền cọc</strong>
                                {{ number_format($reservation->deposit_amount ?? 0, 0, ',', '.') }}đ
                            </div>
                            <div class="info-item">
                                <strong><i class="fa-solid fa-credit-card"></i> Trạng thái thanh toán cọc</strong>
                                {{ $reservation->depositStateLabel() }}
                            </div>
                            <div class="info-item">
                                <strong><i class="fa-solid fa-circle-info"></i> Trạng thái đặt bàn</strong>
                                {{ $reservationStatusText }}
                            </div>
                        </div>
                    </section>
                </div>
            </div>
        @empty
            {{-- Không hiển thị thông báo riêng tại đây vì danh sách đã được lọc chung. --}}
        @endforelse

        {{-- LỊCH SỬ ĐƠN HÀNG --}}
        @forelse($orders as $order)
            <div class="order-block transaction-item" data-type="order">
                <div class="order-header">
                    <span class="order-id">
                        <i class="fa-solid fa-gem"></i>
                        ĐƠN HÀNG #{{ $order->id }}
                    </span>

                    @php
                        $bgClass = \App\Helpers\StatusHelper::getBgClass($order->status);
                    @endphp

                    <div class="status-badge {{ $bgClass }}">
                        {{ \App\Helpers\StatusHelper::getTextWithEmoji($order->status) }}
                    </div>
                </div>

                <div class="product-list">
                    <h3 class="detail-section-title product-list-title">Chi tiết đơn hàng</h3>
                    @foreach($order->items as $item)
                        @if($item->quantity > 0)
                            @php
                                $imageName = ($item->menu && $item->menu->image)
                                    ? $item->menu->image
                                    : 'default.jpg';

                                $imageUrl = str_contains($imageName, 'images/')
                                    ? asset($imageName)
                                    : asset('images/' . $imageName);
                            @endphp

                            <div class="product-row">
                                <img
                                    src="{{ $imageUrl }}"
                                    class="product-img"
                                    alt="{{ $item->product_name ?? 'Món ăn' }}"
                                    onerror="this.onerror=null;this.src='{{ asset('images/default.jpg') }}'">

                                <div class="product-detail">
                                    <div class="product-name">
                                        {{ $item->product_name ?? 'Món ăn' }}
                                    </div>

                                    <div class="product-qty">
                                        Số lượng: {{ $item->quantity }}
                                    </div>

                                    @if($item->is_extra)
                                        <span style="display:inline-block;margin-top:6px;padding:3px 8px;border-radius:10px;background:#FFF4D6;color:#B7791F;font-size:11px;font-weight:600;">
                                            Gọi thêm tại bàn · {{ $item->created_at?->format('H:i') }}
                                        </span>
                                    @endif
                                </div>

                                <div class="product-price">
                                    {{ number_format($item->price * $item->quantity, 0, ',', '.') }}đ
                                </div>
                            </div>
                        @endif
                    @endforeach
                </div>

                <div class="order-footer">
                    <div>
                        <span class="total-label">Tổng hóa đơn</span>
                        <span class="total-amount">
                            {{ number_format($order->total_price, 0, ',', '.') }}đ
                        </span>
                    </div>

                    <div class="transaction-actions">
                        @if($order->status === 'pending')
                            <button class="btn-cancel"
                                    onclick="cancelOrder({{ $order->id }}, this)">
                                <i class="fa-solid fa-ban"></i>
                                Hủy đơn
                            </button>
                        @endif

                        <button class="btn-detail"
                                onclick="toggleDetail('detail-{{ $order->id }}')">
                            <i class="fa-solid fa-eye"></i>
                            Xem chi tiết
                        </button>
                    </div>
                </div>

                <div id="detail-{{ $order->id }}" class="detail-box">
                    <section class="detail-section">
                        <h3 class="detail-section-title">Thông tin khách hàng</h3>
                        <div class="transaction-info">
                            <div class="info-item">
                                <strong><i class="fa-solid fa-user-tie"></i> Khách hàng</strong>
                                {{ $order->name }}
                            </div>
                            <div class="info-item">
                                <strong><i class="fa-solid fa-phone"></i> Số điện thoại</strong>
                                {{ $order->phone ?? 'Chưa cập nhật' }}
                            </div>
                            <div class="info-item">
                                <strong><i class="fa-solid fa-chair"></i> Vị trí</strong>
                                {{ $order->table->name ?? 'Chưa có bàn' }}
                                - {{ $order->table->capacity ?? 0 }} ghế
                            </div>
                            <div class="info-item">
                                <strong><i class="fa-solid fa-clock"></i> Giờ đặt</strong>
                                {{ $order->created_at?->format('H:i d/m/Y') ?? 'N/A' }}
                            </div>
                        </div>
                    </section>

                    <section class="detail-section">
                        <h3 class="detail-section-title">Thông tin hóa đơn</h3>
                        <div class="transaction-info">
                            <div class="info-item">
                                <strong><i class="fa-solid fa-receipt"></i> Tổng hóa đơn</strong>
                                {{ number_format($order->total_price, 0, ',', '.') }}đ
                            </div>
                            @if($order->notes)
                                <div class="info-item">
                                    <strong><i class="fa-solid fa-note-sticky"></i> Ghi chú</strong>
                                    {{ $order->notes }}
                                </div>
                            @endif
                        </div>
                    </section>

                    <section class="detail-section">
                        <h3 class="detail-section-title">Thông tin thanh toán</h3>
                        <div class="transaction-info">
                            <div class="info-item">
                                <strong><i class="fa-solid fa-credit-card"></i> Phương thức thanh toán</strong>
                                @if(strtolower($order->payment_method ?? '') === 'cash')
                                    Tiền mặt
                                @elseif(strtolower($order->payment_method ?? '') === 'transfer')
                                    Chuyển khoản
                                @else
                                    {{ $order->payment_method ?? 'Chưa cập nhật' }}
                                @endif
                            </div>
                            <div class="info-item">
                                <strong><i class="fa-solid fa-circle-info"></i> Trạng thái đơn hàng</strong>
                                {{ \App\Helpers\StatusHelper::getTextWithEmoji($order->status) }}
                            </div>
                        </div>
                    </section>
                </div>
            </div>
        @empty
            {{-- Không hiển thị thông báo riêng tại đây vì danh sách đã được lọc chung. --}}
        @endforelse
    </div>

    {{-- THÔNG BÁO KHI KHÔNG CÓ GIAO DỊCH PHÙ HỢP --}}
    <div id="no-transactions" class="empty-state" style="display:none;" role="status" aria-live="polite">
        <i class="fa-solid fa-receipt"></i>
        <p>Không tìm thấy giao dịch nào.</p>
    </div>
</div>

<script>
    function filterTransactions(type, element) {
        document.querySelectorAll('.tab-item').forEach(tab => {
            tab.classList.remove('active');
        });

        element.classList.add('active');

        const items = document.querySelectorAll('.transaction-item');
        let visibleCount = 0;

        items.forEach(item => {
            const show = type === 'all' || item.dataset.type === type;

            item.style.display = show ? '' : 'none';

            if (show) {
                visibleCount++;
            }
        });

        const emptyMessage = document.getElementById('no-transactions');

        if (emptyMessage) {
            emptyMessage.style.display = visibleCount === 0 ? 'block' : 'none';

            const message = type === 'reservation'
                ? 'Bạn chưa có lịch sử đặt bàn.'
                : type === 'order'
                    ? 'Bạn chưa có đơn hàng nào.'
                    : 'Bạn chưa có giao dịch nào.';

            emptyMessage.querySelector('p').textContent = message;
        }
    }

    function toggleDetail(id) {
        const box = document.getElementById(id);

        if (box) {
            box.style.display =
                box.style.display === 'none' ? 'block' : 'none';
        }
    }

    function cancelOrder(orderId, btnElement) {
        if (!confirm('Bạn có chắc muốn hủy đơn hàng này? Hành động này không thể hoàn tác.')) {
            return;
        }

        btnElement.disabled = true;
        btnElement.innerHTML =
            '<i class="fa-solid fa-spinner fa-spin"></i> Đang xử lý...';

        fetch(`/order/${orderId}/cancel`, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN':
                    document.querySelector('meta[name="csrf-token"]')?.content || ''
            }
        })
        .then(async response => {
            const data = await response.json();

            if (!response.ok) {
                throw new Error(data.message || 'Không thể hủy đơn hàng.');
            }

            return data;
        })
        .then(data => {
            if (data.success) {
                alert('Đơn hàng đã bị hủy thành công!');
                window.location.reload();
            } else {
                alert('Lỗi: ' + (data.message || 'Không thể hủy đơn hàng'));

                btnElement.disabled = false;
                btnElement.innerHTML =
                    '<i class="fa-solid fa-ban"></i> Hủy đơn';
            }
        })
        .catch(error => {
            console.error('Lỗi khi hủy đơn:', error);
            alert('Không thể hủy đơn hàng: ' + error.message);

            btnElement.disabled = false;
            btnElement.innerHTML =
                '<i class="fa-solid fa-ban"></i> Hủy đơn';
        });
    }

    // CẬP NHẬT TRẠNG THÁI ĐƠN HÀNG REALTIME
    document.addEventListener('DOMContentLoaded', function () {
        if (typeof Echo !== 'undefined') {
            @foreach($orders as $order)
                Echo.channel('orders.{{ $order->id }}')
                    .listen('.status.updated', function () {
                        window.location.reload();
                    });
            @endforeach
        }

        // Hiển thị tab Đơn hàng khi vừa mở trang.
        const activeTab = document.querySelector('.tab-item.active');

        if (activeTab) {
            filterTransactions('order', activeTab);
        }
    });
</script>
@include('partials.cancel-reservation-js')
@endsection
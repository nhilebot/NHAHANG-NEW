{{--
    Nút Hủy đặt bàn / Khách không đến + kết quả hoàn/mất cọc cho trang Quản lý (Staff & Admin).
    Biến cần có: $res (Reservation), $role ('staff' | 'admin').
    Đặt NGOÀI form updateStatus (không lồng form trong form).
--}}
@php
    $depositText = number_format((int) ($res->deposit_amount ?? 0), 0, ',', '.') . 'đ';
    $freeMin     = \App\Models\Reservation::freeCancelMinutes();
    $bookingAt   = $res->bookingAt();
@endphp

{{-- Đơn đã gửi biên lai nhưng chưa được xác nhận: cho phép nhân viên ghi nhận kết quả đối chiếu ngay tại danh sách đặt bàn. --}}
@if($res->status === 'pending_deposit' && ($res->payment_status ?? null) === 'deposit_submitted' && method_exists($res, 'isDepositNotFound') && !$res->isDepositNotFound())
    <div class="cancellation-review-box" style="margin-top:8px">
        <div class="cancellation-review-title">
            <i class="fas fa-search-dollar"></i> Đã kiểm tra giao dịch ngân hàng?
        </div>
        <div class="reservation-muted">Nếu chưa tìm thấy khoản tiền trong tài khoản nhà hàng, ghi nhận kết quả đối chiếu tại đây. Đơn vẫn được giữ cho đến khi nhân viên quyết định xử lý tiếp.</div>
        <form action="{{ route($role . '.reservations.markDepositNotFound', $res->id) }}"
              method="POST"
              style="margin-top:6px;display:flex;flex-wrap:wrap;gap:6px;align-items:center"
              onsubmit="return confirm('Xác nhận bạn đã kiểm tra tài khoản ngân hàng và hiện chưa tìm thấy giao dịch cho đơn #{{ $res->id }}?')">
            @csrf
            <input type="text" name="note" required minlength="3" maxlength="500"
                   placeholder="Ghi chú đối chiếu (bắt buộc)"
                   style="flex:1;min-width:180px;padding:8px 10px;border:1px solid #d7dce3;border-radius:7px">
            <button type="submit" class="btn btn-warning text-dark">
                <i class="fas fa-magnifying-glass"></i> Ghi nhận chưa thấy giao dịch
            </button>
        </form>
    </div>
@endif

{{-- Hủy đơn đã gửi biên lai nhưng nhân viên đối chiếu chưa thấy giao dịch. --}}
@if(method_exists($res, 'isDepositNotFound') && $res->isDepositNotFound())
    <div class="cancellation-review-box" style="margin-top:8px">
        <div class="cancellation-review-title">
            <i class="fas fa-triangle-exclamation"></i> Chưa ghi nhận giao dịch tiền cọc
        </div>
        <div class="reservation-muted">Nhân viên đã ghi nhận kết quả đối chiếu chưa tìm thấy giao dịch. Nếu đã kiểm tra đúng tài khoản nhận tiền, có thể hủy đơn mà không hoàn tiền hoặc ghi nhận mất cọc.</div>
        <form action="{{ route($role . '.reservations.cancelUnreceivedDeposit', $res->id) }}"
              method="POST"
              style="margin-top:6px"
              onsubmit="return confirm('Xác nhận nhà hàng chưa nhận được tiền cọc cho đơn #{{ $res->id }}? Đơn sẽ bị hủy và bàn được giải phóng. Không phát sinh hoàn tiền hoặc mất cọc.')">
            @csrf
            <button type="submit" class="btn btn-danger">
                <i class="fas fa-times-circle"></i> Hủy vì chưa nhận tiền
            </button>
        </form>
    </div>
@endif

@if($res->isCancellable() && $bookingAt)
    <form action="{{ route($role . '.reservations.cancel', $res->id) }}"
          method="POST"
          class="js-cancel-reservation"
          style="margin-top:6px"
          data-deposit-held="{{ $res->hasDepositHeld() ? 1 : 0 }}"
          data-booking-ts="{{ $bookingAt->getTimestamp() }}"
          data-free-seconds="{{ $freeMin * 60 }}"
          data-server-now="{{ now()->getTimestamp() }}"
          data-late-msg="{{ \App\Models\Reservation::lateCancelWarning() }}"
          data-free-msg="Hủy đặt bàn này? Tiền cọc {{ $depositText }} sẽ được hoàn 100% cho khách."
          data-unpaid-msg="Hủy đặt bàn này? Đơn chưa xác nhận cọc nên không phát sinh giao dịch tiền.">
        @csrf
        <input type="hidden" name="confirm_late" value="0">
        <button type="submit" class="btn btn-cancel-soft">
            <i class="fas fa-times-circle"></i>
            Hủy đặt bàn
        </button>
    </form>
@endif

@if($res->canMarkNoShow())
    <form action="{{ route($role . '.reservations.noShow', $res->id) }}"
          method="POST"
          style="margin-top:6px"
          onsubmit="return confirm('Khách không đến sau {{ \App\Models\Reservation::noShowGraceMinutes() }} phút giữ bàn?\nĐơn sẽ bị hủy, bàn được mở lại và nhà hàng GIỮ 100% tiền cọc ({{ $depositText }}).')">
        @csrf
        <button type="submit" class="btn btn-danger">
            <i class="fas fa-user-slash"></i>
            Khách không đến (mất cọc)
        </button>
    </form>
@endif

@if($res->status === 'cancelled' && $res->cancel_type)
    <div class="cancellation-result {{ $res->refund_status === 'refunded' ? 'approved' : ($res->isAwaitingRefund() ? 'pending-refund' : 'rejected') }}">
        @switch($res->cancel_type)
            @case('free')
                @if($res->refund_status === 'refunded')
                    <i class="fas fa-check-circle"></i> Đã hoàn cọc {{ $depositText }}
                @else
                    <i class="fas fa-hourglass-half"></i> Chờ hoàn cọc
                    <div class="reservation-muted">Số tiền cần hoàn: <strong>{{ $depositText }}</strong></div>
                @endif
                @break
            @case('late')
                <i class="fas fa-ban"></i> Hủy muộn - mất cọc {{ $depositText }}
                @break
            @case('no_show')
                <i class="fas fa-user-slash"></i> Khách không đến - mất cọc {{ $depositText }}
                @break
            @default
                <i class="fas fa-times-circle"></i> Đã hủy (chưa cọc)
        @endswitch
        @if($res->cancelled_at)
            <div class="reservation-muted">{{ $res->cancelled_at->timezone(config('booking.timezone'))->format('d/m/Y H:i') }}</div>
        @endif
        @if($res->cancel_type === 'free' && $res->refund_status === 'refunded')
            <div class="reservation-muted">
                Xác nhận hoàn: {{ $res->refunded_at?->timezone(config('booking.timezone'))->format('d/m/Y H:i') ?? '—' }}
                @if($res->refunder) · {{ $res->refunder->name }} @endif
            </div>
        @endif
        @if(filled($res->cancellation_reason))
            <div class="cancel-reason-note" title="{{ $res->cancellation_reason }}">
                Lý do: {{ $res->cancellation_reason }}
            </div>
        @endif
    </div>
@endif

{{-- Nhân viên xác nhận ĐÃ chuyển khoản hoàn cọc (chỉ hiện khi Chờ hoàn cọc; ẩn sau khi xác nhận) --}}
@if($res->isAwaitingRefund())
    <form action="{{ route($role . '.reservations.confirmRefund', $res->id) }}"
          method="POST"
          style="margin-top:6px"
          onsubmit="return confirm('Bạn đã chuyển khoản hoàn {{ $depositText }} cho khách thành công chưa?\nChỉ bấm OK khi đã chuyển khoản. Thao tác này không thể hoàn tác.')">
        @csrf
        <button type="submit" class="btn btn-success">
            <i class="fas fa-check-circle"></i>
            Xác nhận đã hoàn cọc
        </button>
    </form>
@endif

@include('partials.cancel-reservation-js')
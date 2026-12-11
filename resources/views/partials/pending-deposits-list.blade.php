{{--
    Danh sách "ĐƠN CHỜ XÁC NHẬN CỌC".
    Biến: $pendingDeposits (đã được database sắp xếp: gửi biên lai sớm nhất đứng đầu), $role ('staff' | 'admin').
    Dùng cho cả lần hiển thị đầu tiên và phản hồi AJAX của ReservationController@pendingDeposits.
    Số phút chờ ở đây chỉ là giá trị khởi tạo; JavaScript tính lại liên tục từ data-submitted-ts.
--}}
@php
    $pdvRole = $role ?? 'staff';
    $pdvNowTs = now()->timestamp;

    $pdvLevelOf = fn (int $m) => $m >= 15 ? 'urgent' : ($m >= 10 ? 'action' : ($m >= 5 ? 'notice' : 'normal'));
    $pdvLevelText = [
        'normal' => 'Bình thường',
        'notice' => 'Cần lưu ý',
        'action' => 'Cần xử lý',
        'urgent' => 'Ưu tiên xử lý',
    ];
    $pdvFormatWait = fn (int $m) => $m < 60 ? $m . ' phút' : intdiv($m, 60) . ' giờ ' . ($m % 60) . ' phút';
@endphp

@if($pendingDeposits->isEmpty())
    <div class="pdv-empty">
        <i class="fas fa-circle-check"></i>
        <div><strong>Không có đơn nào đang chờ xác nhận cọc.</strong></div>
        <div class="pdv-muted">Khi khách gửi biên lai, đơn sẽ xuất hiện tại đây (đơn gửi sớm nhất ở trên cùng).</div>
    </div>
@else
    <div class="pdv-table-wrap">
        <table class="pdv-table">
            <thead>
                <tr>
                    <th>Mã đơn</th>
                    <th>Khách hàng</th>
                    <th>Gửi biên lai lúc</th>
                    <th>Đã chờ</th>
                    <th>Tiền cọc</th>
                    <th>Trạng thái</th>
                    <th class="pdv-col-actions">Thao tác</th>
                </tr>
            </thead>
            <tbody>
                @foreach($pendingDeposits as $res)
                    @php
                        $submitted    = $res->depositSubmittedTime();
                        $submittedTs  = $submitted ? $submitted->timestamp : $pdvNowTs;
                        $waitMin      = intdiv(max(0, $pdvNowTs - $submittedTs), 60);
                        $level        = $pdvLevelOf($waitMin);
                        $receipt      = $res->latestReceipt;
                        $transferNote = 'Dat coc ' . ($res->code ?? $res->id);
                        $depositText  = number_format($res->deposit_amount ?? 0, 0, ',', '.') . 'đ';
                        $receiptUrl   = $receipt ? route('deposit-receipts.show', $receipt->id) : '';
                        $statusUrl    = route($pdvRole . '.reservations.updateStatus', $res->id);
                        $notFoundUrl  = route($pdvRole . '.reservations.markDepositNotFound', $res->id);
                        $cancelNotReceivedUrl = route($pdvRole . '.reservations.cancelUnreceivedDeposit', $res->id);
                        $notFound     = $res->isDepositNotFound();
                        $timeText     = $res->reservation_time ? substr((string) $res->reservation_time, 0, 5) : '—';
                        $dateText     = $res->reservation_date ? $res->reservation_date->format('d/m/Y') : '—';
                        $items        = $res->reservationItems->filter(fn ($i) => (int) $i->active_quantity > 0);
                    @endphp

                    <tr class="pdv-row pdv-level-{{ $level }}"
                        id="pdv-row-{{ $res->id }}"
                        data-id="{{ $res->id }}"
                        data-submitted-ts="{{ $submittedTs }}">

                        <td data-label="Mã đơn">
                            <strong class="pdv-code">#{{ $res->id }}</strong>
                            <div class="pdv-muted">{{ $dateText }} · {{ $timeText }}</div>
                        </td>

                        <td data-label="Khách hàng">
                            <div class="pdv-name">{{ $res->full_name }}</div>
                            <div class="pdv-muted"><i class="fas fa-phone"></i> {{ $res->phone }}</div>
                        </td>

                        <td data-label="Gửi biên lai lúc">
                            @if($submitted)
                                <div>{{ $submitted->format('H:i') }}</div>
                                <div class="pdv-muted">{{ $submitted->format('d/m/Y') }}</div>
                            @else
                                —
                            @endif
                        </td>

                        <td data-label="Đã chờ">
                            <strong class="pdv-wait">{{ $pdvFormatWait($waitMin) }}</strong>
                        </td>

                        <td data-label="Tiền cọc">
                            <strong>{{ $depositText }}</strong>
                        </td>

                        <td data-label="Trạng thái">
                            <span class="pdv-badge pdv-badge-{{ $level }}">{{ $pdvLevelText[$level] }}</span>
                            @include('partials.pending-overdue-badge', ['res' => $res])
                            <div class="pdv-status-line">
                                @if($notFound)
                                    <i class="fas fa-magnifying-glass text-warning"></i> Đang đối chiếu - chưa thấy giao dịch
                                @else
                                    <i class="fas fa-clock"></i> Chờ xác nhận cọc
                                @endif
                            </div>
                            @if($notFound)
                                <div class="pdv-note" title="{{ $res->deposit_check_note }}">
                                    “{{ \Illuminate\Support\Str::limit($res->deposit_check_note, 80) }}”
                                    <span class="pdv-muted">
                                        — {{ $res->depositChecker->name ?? 'Nhân viên' }},
                                        {{ $res->deposit_checked_at?->format('H:i d/m') }}
                                    </span>
                                </div>
                            @endif
                        </td>

                        <td data-label="Thao tác" class="pdv-col-actions">
                            <div class="pdv-actions">
                                @if($receiptUrl)
                                    <button type="button" class="pdv-btn pdv-btn-ghost pdv-act-receipt"
                                            data-src="{{ $receiptUrl }}"
                                            data-customer="{{ $res->full_name }}"
                                            data-amount="{{ $depositText }}"
                                            data-note="{{ $transferNote }}"
                                            data-time="{{ $receipt->created_at->format('H:i d/m/Y') }}">
                                        <i class="fas fa-image"></i> Xem biên lai
                                    </button>
                                @else
                                    <span class="pdv-muted"><i class="fas fa-triangle-exclamation text-warning"></i> Chưa có ảnh biên lai</span>
                                @endif

                                <button type="button" class="pdv-btn pdv-btn-ghost pdv-act-detail"
                                        data-detail="pdv-detail-{{ $res->id }}"
                                        data-title="Đơn đặt bàn #{{ $res->id }}">
                                    <i class="fas fa-file-lines"></i> Chi tiết
                                </button>

                                <button type="button" class="pdv-btn pdv-btn-warn pdv-act-notfound"
                                        data-url="{{ $notFoundUrl }}"
                                        data-id="{{ $res->id }}"
                                        data-customer="{{ $res->full_name }}"
                                        data-note="{{ $res->deposit_check_note }}">
                                    <i class="fas fa-magnifying-glass"></i> Chưa thấy giao dịch
                                </button>

                                <button type="button" class="pdv-btn pdv-btn-primary pdv-act-confirm"
                                        data-url="{{ $statusUrl }}"
                                        data-id="{{ $res->id }}"
                                        data-customer="{{ $res->full_name }}"
                                        data-amount="{{ $depositText }}"
                                        data-transfer="{{ $transferNote }}">
                                    <i class="fas fa-check"></i> Xác nhận đã nhận cọc
                                </button>

                                @if($notFound)
                                    <form action="{{ $cancelNotReceivedUrl }}" method="POST"
                                          onsubmit="return confirm('Bạn đã kiểm tra tài khoản ngân hàng và xác nhận chưa nhận được tiền cho đơn #{{ $res->id }}? Đơn sẽ bị hủy, bàn được giải phóng và không phát sinh hoàn tiền hoặc mất cọc.')">
                                        @csrf
                                        <button type="submit" class="pdv-btn pdv-btn-danger-soft">
                                            <i class="fas fa-times-circle"></i> Hủy vì chưa nhận tiền
                                        </button>
                                    </form>
                                @endif
                            </div>

                            {{-- Nội dung chi tiết đơn (được sao chép vào hộp thoại khi bấm "Chi tiết") --}}
                            <div id="pdv-detail-{{ $res->id }}" hidden>
                                <dl class="pdv-dl">
                                    <dt>Khách hàng</dt>
                                    <dd>{{ $res->full_name }}</dd>
                                    <dt>Điện thoại</dt>
                                    <dd>{{ $res->phone }}</dd>
                                    @if($res->email)
                                        <dt>Email</dt>
                                        <dd>{{ $res->email }}</dd>
                                    @endif
                                    <dt>Bàn</dt>
                                    <dd>{{ $res->table->name ?? 'Chưa xếp bàn' }}@if($res->table) ({{ $res->table->capacity }} ghế)@endif</dd>
                                    <dt>Ngày giờ đặt</dt>
                                    <dd>{{ $timeText }} - {{ $dateText }}</dd>
                                    <dt>Tiền cọc</dt>
                                    <dd><strong>{{ $depositText }}</strong></dd>
                                    <dt>Tổng tiền món</dt>
                                    <dd>{{ number_format($res->total_price ?? 0, 0, ',', '.') }}đ</dd>
                                    <dt>Nội dung chuyển khoản</dt>
                                    <dd>{{ $transferNote }}</dd>
                                    <dt>Tạo đơn lúc</dt>
                                    <dd>{{ $res->created_at?->format('H:i d/m/Y') }}
                                    </dd>
                                    <dt>Gửi biên lai lúc</dt>
                                    <dd>{{ $submitted?->format('H:i d/m/Y') ?? '—' }}</dd>
                                    @if(trim((string) $res->notes) !== '')
                                        <dt>Ghi chú của khách</dt>
                                        <dd>{{ $res->notes }}</dd>
                                    @endif
                                    @if($notFound)
                                        <dt>Đối chiếu gần nhất</dt>
                                        <dd>Chưa thấy giao dịch — {{ $res->deposit_check_note }}</dd>
                                    @endif
                                </dl>

                                @if($items->isNotEmpty())
                                    <div class="pdv-items-title">Món đặt trước</div>
                                    <ul class="pdv-items">
                                        @foreach($items as $item)
                                            <li>{{ $item->menu_name }} × {{ $item->active_quantity }}</li>
                                        @endforeach
                                    </ul>
                                @endif

                                @if(!$notFound)
                                    <div class="pdv-muted">
                                        Muốn hủy đơn này, trước tiên hãy kiểm tra tài khoản ngân hàng và ghi nhận kết quả đối chiếu.
                                    </div>
                                @endif
                            </div>
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
@endif

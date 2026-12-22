@extends('layouts.admin')

@section('admin_content')
@push('styles')
<link rel="stylesheet" href="{{ asset('css/shared/reservations-create.css') }}?v=1">
<style>
    /* ===== Thẻ món trong modal ===== */
    .food-card-admin {
        background: #fff;
        border-radius: 12px;
        border: 1px solid #edf2f7;
        overflow: hidden;
        text-align: center;
        transition: box-shadow .2s, border-color .2s;
    }
    .food-card-admin.is-selected {
        border-color: #D4AF37;
        box-shadow: 0 4px 14px rgba(212, 175, 55, .25);
    }
    .food-card-admin img { width: 100%; height: 130px; object-fit: cover; }
    .food-card-admin .food-info { padding: 12px 10px 15px; }
    .food-card-admin .food-name { font-weight: 700; font-size: 14px; color: #1A2228; margin-bottom: 5px; }
    .food-card-admin .food-price { color: #D4AF37; font-weight: 700; margin-bottom: 12px; }

    .btn-add-item {
        background: #1A2228; color: #fff; border: none;
        padding: 7px 20px; border-radius: 20px; cursor: pointer;
        transition: background .2s;
    }
    .btn-add-item:hover { background: #2d3a44; }

    /* ===== Bộ đếm - / + ===== */
    .qty-stepper {
        display: inline-flex; align-items: center; gap: 4px;
        background: #F5F1E6; border: 1px solid #D4AF37;
        border-radius: 24px; padding: 3px;
    }
    .qty-stepper .qty-btn {
        width: 30px; height: 30px; border-radius: 50%;
        border: none; background: #1A2228; color: #D4AF37;
        font-size: 18px; font-weight: 700; line-height: 1;
        cursor: pointer; display: flex; align-items: center; justify-content: center;
        transition: transform .1s, background .2s;
    }
    .qty-stepper .qty-btn:hover { background: #D4AF37; color: #1A2228; }
    .qty-stepper .qty-btn:active { transform: scale(.9); }
    .qty-stepper .qty-value {
        min-width: 32px; text-align: center;
        font-weight: 700; font-size: 15px; color: #1A2228;
    }

    /* ===== Giỏ món đã chọn ===== */
    .cart-row {
        display: flex; justify-content: space-between; align-items: center;
        gap: 12px; padding: 10px 0; border-bottom: 1px solid #F0F0F0;
    }
    .cart-row:last-child { border-bottom: none; }
    .cart-row .cart-name { flex: 1; font-weight: 600; color: #1A2228; }
    .cart-row .cart-remove {
        background: none; border: none; color: #e74c3c;
        font-size: 16px; font-weight: 700; cursor: pointer; padding: 4px 8px;
    }
    .cart-total { margin-top: 12px; text-align: right; font-weight: 700; color: #1A2228; }
</style>
@endpush

<div class="admin-booking-container">
    <div class="form-container-custom">
        <h2 class="form-title">Phục Vụ Tại Quầy (Walk-in)</h2>

        @if($errors->any())
            <div role="alert" style="margin-bottom: 20px; padding: 12px 16px; color: #b91c1c; background: #fef2f2; border: 1px solid #fecaca; border-radius: 8px;">
                <ul style="margin: 0; padding-left: 20px;">
                    @foreach($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        <form action="{{ auth()->user()->isAdmin()
            ? route('admin.reservations.store')
            : route('staff.reservations.store') }}" method="POST">
            @csrf

            <!-- Flag ẩn để Backend biết đây là khách đến trực tiếp -->
            <input type="hidden" name="is_walk_in" value="1">

            <div class="input-grid-system">
                <div class="input-group-custom">
                    <span class="section-label">Họ và Tên (Không bắt buộc)</span>
                    <input type="text" name="full_name" class="input-custom" placeholder="Khách vãng lai">
                </div>
                <div class="input-group-custom">
                    <span class="section-label">Số điện thoại (Không bắt buộc)</span>
                    <input type="tel" name="phone" class="input-custom" placeholder="Để trống nếu không có">
                </div>
                <div class="input-group-custom">
                    <span class="section-label">Ngày đến</span>
                    <input type="date" id="auto_date" name="reservation_date" class="input-custom" required readonly style="background-color: #f1f5f9;">
                </div>
                <div class="input-group-custom">
                    <span class="section-label">Giờ đến</span>
                    <input type="time" id="auto_time" name="reservation_time" class="input-custom" required readonly style="background-color: #f1f5f9;">
                </div>
            </div>

            <div style="text-align: center; margin-top: 30px;">
                <span class="section-label">Lựa Chọn Vị Trí Bàn (Bắt buộc)</span>
                <div class="table-selection-grid">
                    @foreach($tables as $table)
                    @php $isUnavailable = in_array($table->id, $bookedTableIds ?? []); @endphp
                    <div class="table-item">
                        <input type="radio" name="table_id" value="{{ $table->id }}" id="table{{ $table->id }}"
                               {{ $isUnavailable ? 'disabled' : '' }} required>
                        <label for="table{{ $table->id }}" id="label-{{ $table->id }}">
                            <strong>{{ $table->name }}</strong>
                            <div id="status-text-{{ $table->id }}">
                                @if($table->status === 'empty' && !$isUnavailable)
                                    <small style="color: #D4AF37;">(Sẵn sàng)</small>
                                @elseif($table->status === 'cleaning')
                                    @php
                                        // Ép kiểu chắc chắn để tránh lỗi null
                                        $cleanupTime = $table->cleanup_started_at ? \Carbon\Carbon::parse($table->cleanup_started_at) : now();
                                        $secondsPassed = $cleanupTime->diffInSeconds(now());
                                        $secondsLeft = 60 - $secondsPassed;
                                        $secondsLeft = $secondsLeft > 0 ? $secondsLeft : 0;
                                    @endphp
                                    <small style="color: #e74c3c;" class="cleaning-wrapper" data-id="{{ $table->id }}" data-left="{{ $secondsLeft }}">
                                        🧹 Dọn dẹp (<span id="timer-{{ $table->id }}">{{ $secondsLeft }}</span>s)
                                    </small>
                                @elseif($isUnavailable)
                                    <small style="color: #999;">(Đã đặt)</small>
                                @else
                                    <small style="color: #999;">(Đã đặt)</small>
                                @endif
                            </div>
                        </label>
                    </div>
                    @endforeach
                </div>
            </div>

            <button type="button" class="btn-food-trigger" onclick="document.getElementById('foodMenuModal').style.display='block'">
                🍴 GỌI MÓN CHO KHÁCH (TÙY CHỌN)
            </button>

            <div id="admin-cart-display" style="display:none; margin-top: 20px; padding: 25px; background: #FDFBF7; border-radius: 12px; border: 1px solid #EAEAEA;">
                <h6 style="font-weight: 700; color: #1A2228; margin-bottom: 15px;">Thực đơn đã chọn:</h6>
                <div id="cart-items-list"></div>
                <div class="cart-total">Tổng: <span id="cart-total-qty">0</span> món</div>
                <div id="hidden-food-inputs"></div>
            </div>

            <button type="submit" class="btn-reserve-final">Mở Bàn Ngay</button>
        </form>
    </div>
</div>

<div class="modal" id="foodMenuModal" style="display: none; background: rgba(0,0,0,0.5); position: fixed; top: 0; left: 0; width: 100%; height: 100%; z-index: 9999;">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <div class="modal-content" style="border-radius: 15px; border: none; overflow: hidden; box-shadow: 0 25px 60px rgba(0,0,0,0.3);">
            <div class="modal-luxury-header" style="background: #1A2228; color: #D4AF37; padding: 18px 25px; display: flex; justify-content: space-between; align-items: center;">
                <h5 style="font-family: 'Playfair Display', serif; font-size: 22px; margin: 0;">Gọi Món Nhanh</h5>
                <button type="button" style="background:none; border:none; color:#fff; font-size:25px; cursor:pointer;" onclick="document.getElementById('foodMenuModal').style.display='none'">&times;</button>
            </div>
            <div class="modal-body" style="background: #FAFAFA; max-height: 60vh; overflow-y: auto; padding: 20px;">
                <div class="menu-grid-admin" style="display: grid; grid-template-columns: repeat(3, 1fr); gap: 20px;">
                    @foreach($menus as $menu)
                    @php
                        $available = (int) ($menu->available_quantity ?? $menu->stock ?? 0);
                        $isOutOfStock = $available <= 0;
                    @endphp
                    <div class="food-card-admin {{ $isOutOfStock ? 'is-sold-out' : '' }}"
                         data-id="{{ $menu->id }}"
                         data-name="{{ $menu->name }}"
                         data-max="{{ $available }}">
                        <div class="food-img-wrap">
                            @if($isOutOfStock)
                                <div class="sold-out-badge">TẠM HẾT MÓN</div>
                            @endif
                            <img src="{{ asset($menu->image) }}" alt="{{ $menu->name }}"
                                 onerror="this.src='https://via.placeholder.com/200x130'">
                        </div>
                        <div class="food-info">
                            <div class="food-name">{{ $menu->name }}</div>
                            <div class="food-price">{{ number_format($menu->price) }}đ</div>

                            @if($isOutOfStock)
                                <div class="food-stock-note" style="color:#e74c3c;">Hết nguyên liệu / tồn kho</div>
                                <button type="button" class="btn-add-item" disabled>TẠM HẾT MÓN</button>
                            @else
                                <div class="food-stock-note">Còn tối đa {{ $available }} phần</div>
                                <button type="button" class="btn-add-item" data-action="inc">+ Thêm món</button>

                                <div class="qty-stepper" style="display: none;">
                                    <button type="button" class="qty-btn" data-action="dec">−</button>
                                    <span class="qty-value">0</span>
                                    <button type="button" class="qty-btn" data-action="inc">+</button>
                                </div>
                            @endif
                        </div>
                    </div>
                    @endforeach
                </div>
            </div>
            <div class="modal-footer" style="background: #FFF; border-top: 1px solid #eee; padding: 15px 25px; text-align: right;">
                <button type="button" style="background: #D4AF37; color: #fff; border: none; padding: 10px 40px; border-radius: 8px; font-weight: 700; cursor: pointer;" onclick="document.getElementById('foodMenuModal').style.display='none'">XONG</button>
            </div>
        </div>
    </div>
</div>

<div id="toast-msg"></div>

<script>
    // --- Tự động điền Ngày & Giờ hiện tại cho khách tại quầy ---
    document.addEventListener("DOMContentLoaded", function() {
        const now = new Date();

        // Format YYYY-MM-DD
        const year = now.getFullYear();
        const month = String(now.getMonth() + 1).padStart(2, '0');
        const day = String(now.getDate()).padStart(2, '0');
        document.getElementById('auto_date').value = `${year}-${month}-${day}`;

        // Format HH:MM
        const hours = String(now.getHours()).padStart(2, '0');
        const minutes = String(now.getMinutes()).padStart(2, '0');
        document.getElementById('auto_time').value = `${hours}:${minutes}`;
    });

    // --- Quản lý giỏ hàng ---
    var adminCart = {}; // { id: {name, qty} }

    function escapeHtml(str) {
        var div = document.createElement('div');
        div.textContent = str;
        return div.innerHTML;
    }
function changeQty(id, name, delta, maxQty) {
        var item = adminCart[id];
        var limit = Number(maxQty ?? (item ? item.max : 0));
        var newQty = (item ? item.qty : 0) + delta;

        if (delta > 0 && newQty > limit) {
            showToast(limit <= 0
                ? '⚠️ Món ' + name + ' đã tạm hết!'
                : '⚠️ ' + name + ' chỉ còn tối đa ' + limit + ' phần.');
            return;
        }

        if (newQty <= 0) {
            delete adminCart[id];
        } else {
            adminCart[id] = { name: name, qty: newQty, max: limit };
        }

        syncModalCards();
        renderAdminCart();

        if (delta > 0) showToast('✔️ ' + name + ' (x' + newQty + ')');
    }
function renderAdminCart() {
        var display = document.getElementById('admin-cart-display');
        var list = document.getElementById('cart-items-list');
        var hidden = document.getElementById('hidden-food-inputs');
        var totalEl = document.getElementById('cart-total-qty');
        if (!display || !list || !hidden) return;

        var ids = Object.keys(adminCart);
        if (ids.length === 0) {
            display.style.display = 'none';
            list.innerHTML = '';
            hidden.innerHTML = '';
            return;
        }

        display.style.display = 'block';
        var total = 0;

        list.innerHTML = ids.map(function (id) {
            var f = adminCart[id];
            total += f.qty;
            return '<div class="cart-row" data-id="' + id + '" data-name="' + escapeHtml(f.name) + '" data-max="' + f.max + '">' +
                       '<span class="cart-name">' + escapeHtml(f.name) + '</span>' +
                       '<div class="qty-stepper">' +
                           '<button type="button" class="qty-btn" data-action="dec">−</button>' +
                           '<span class="qty-value">' + f.qty + '</span>' +
                           '<button type="button" class="qty-btn" data-action="inc">+</button>' +
                       '</div>' +
                       '<button type="button" class="cart-remove" data-action="remove" title="Xóa món">✕</button>' +
                   '</div>';
        }).join('');

        hidden.innerHTML = ids.map(function (id) {
            return '<input type="hidden" name="foods[' + id + '][quantity]" value="' + adminCart[id].qty + '">';
        }).join('');

        totalEl.textContent = total;
    }

    document.addEventListener('click', function (e) {
        var btn = e.target.closest('[data-action]');
        if (!btn || btn.disabled) return;

        var holder = btn.closest('.food-card-admin, .cart-row');
        if (!holder) return;

        var id = holder.dataset.id;
        var name = holder.dataset.name;
        var max = holder.dataset.max;
        var action = btn.dataset.action;

        if (action === 'inc') changeQty(id, name, 1, max);
        else if (action === 'dec') changeQty(id, name, -1, max);
        else if (action === 'remove') changeQty(id, name, -(adminCart[id] ? adminCart[id].qty : 0), max);
    });
function showToast(msg) {
        var toast = document.getElementById('toast-msg');
        if (!toast) return;
        toast.innerText = msg;
        toast.style.display = 'block';
        clearTimeout(window._toastTimer);
        window._toastTimer = setTimeout(function () { toast.style.display = 'none'; }, 1000);
    }

    function syncModalCards() {
        document.querySelectorAll('.food-card-admin').forEach(function (card) {
            var id = card.dataset.id;
            var item = adminCart[id];
            var addBtn = card.querySelector('.btn-add-item');
            var stepper = card.querySelector('.qty-stepper');
            var qtyEl = card.querySelector('.qty-value');
            if (!addBtn || !stepper || !qtyEl) return;

            if (item) {
                addBtn.style.display = 'none';
                stepper.style.display = 'inline-flex';
                qtyEl.textContent = item.qty;
                card.classList.add('is-selected');
            } else {
                addBtn.style.display = '';
                stepper.style.display = 'none';
                card.classList.remove('is-selected');
            }
        });
    }


    

    // --- Đếm ngược bàn đang dọn ---
    document.querySelectorAll('.cleaning-wrapper').forEach(function (wrapper) {
        var id = wrapper.dataset.id;
        var endAt = Date.now() + Number(wrapper.dataset.left) * 1000;

        function tick() {
            var left = Math.ceil((endAt - Date.now()) / 1000);
            if (left > 0) {
                document.getElementById('timer-' + id).textContent = left;
                return;
            }
            clearInterval(interval);
            document.getElementById('status-text-' + id).innerHTML = '<small style="color:#D4AF37;">(Sẵn sàng)</small>';
            var input = document.getElementById('table' + id);
            if (input) input.disabled = false;
            var label = document.getElementById('label-' + id);
            if (label) { label.style.cursor = 'pointer'; label.style.opacity = '1'; }
        }
        var interval = setInterval(tick, 1000);
        tick();
    });
</script>
@endsection
@extends('layouts.admin')

@section('page_title', 'Phục vụ tại quầy')
@section('topbar_title', 'Phục vụ tại quầy (Walk-in)')

@section('admin_content')
@push('styles')
<link rel="stylesheet" href="{{ asset('css/shared/reservations-create.css') }}?v=2">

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
                    @php
                        $isUnavailable = in_array($table->id, $bookedTableIds ?? []);
                        $isCleaning = $table->status === 'cleaning';
                    @endphp
                    <div class="table-item">
                        <input type="radio" name="table_id" value="{{ $table->id }}" id="table{{ $table->id }}"
                               {{ ($isUnavailable || $isCleaning) ? 'disabled' : '' }} required>
                        <label for="table{{ $table->id }}" id="label-{{ $table->id }}">
                            <strong>{{ $table->name }}</strong>
                            <div id="status-text-{{ $table->id }}">
                                @if($table->status === 'empty' && !$isUnavailable)
                                    <small style="color: #198754;">(Sẵn sàng)</small>
                                @elseif($isCleaning)
                                    @php
                                        $cleanupTime = $table->cleanup_started_at ? \Carbon\Carbon::parse($table->cleanup_started_at) : now();
                                        $secondsPassed = $cleanupTime->diffInSeconds(now());
                                        $secondsLeft = max(0, 60 - $secondsPassed);
                                    @endphp
                                    <small style="color: #e74c3c;" class="cleaning-wrapper" data-id="{{ $table->id }}" data-left="{{ $secondsLeft }}">
                                        🧹 Dọn dẹp (<span id="timer-{{ $table->id }}">{{ $secondsLeft }}</span>s)
                                    </small>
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
                <div class="cart-total">
                    Tổng: <span id="cart-total-qty">0</span> món &nbsp;|&nbsp;
                    Tạm tính: <span id="cart-total-price" style="color:#D4AF37;">0đ</span>
                </div>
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
                <div class="menu-search-bar">
                    <input type="text"
                           id="menu-search"
                           placeholder="Nhập tên món cần tìm..."
                           autocomplete="off">
                    <button type="button" id="btn-menu-search" class="btn-search-go">Tìm</button>
                    <button type="button" id="btn-menu-reset" class="btn-search-clear" style="display:none;">Xóa</button>
                </div>

                <div class="menu-grid-admin" style="display: grid; grid-template-columns: repeat(3, 1fr); gap: 20px;">
                    @foreach($menus as $menu)
                    @php
                        $available = (int) ($menu->available_quantity ?? $menu->stock ?? 0);
                        $isOutOfStock = $available <= 0;
                    @endphp
                    <div class="food-card-admin {{ $isOutOfStock ? 'is-sold-out' : '' }}"
                         data-id="{{ $menu->id }}"
                         data-name="{{ $menu->name }}"
                         data-price="{{ (int) $menu->price }}"
                         data-max="{{ $available }}"
                         data-search="{{ mb_strtolower($menu->name, 'UTF-8') }}">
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
    // --- Tự động điền Ngày & Giờ hiện tại + Xử lý tìm kiếm món ---
    document.addEventListener("DOMContentLoaded", function() {
        const now = new Date();
        const year = now.getFullYear();
        const month = String(now.getMonth() + 1).padStart(2, '0');
        const day = String(now.getDate()).padStart(2, '0');
        document.getElementById('auto_date').value = `${year}-${month}-${day}`;

        const hours = String(now.getHours()).padStart(2, '0');
        const minutes = String(now.getMinutes()).padStart(2, '0');
        document.getElementById('auto_time').value = `${hours}:${minutes}`;

        // --- Tìm nhanh món (gõ trực tiếp hoặc bấm nút Tìm) ---
        const searchInput = document.getElementById('menu-search');
        const searchBtn = document.getElementById('btn-menu-search');
        const resetBtn = document.getElementById('btn-menu-reset');

        function filterMenu() {
            const kw = (searchInput?.value || '').trim().toLowerCase();
            document.querySelectorAll('.food-card-admin').forEach(function (card) {
                card.style.display = (!kw || (card.dataset.search || '').includes(kw)) ? '' : 'none';
            });
            if (resetBtn) resetBtn.style.display = kw ? '' : 'none';
        }

        searchInput?.addEventListener('input', filterMenu);
        searchInput?.addEventListener('keydown', function (e) {
            if (e.key === 'Enter') {
                e.preventDefault(); // Không submit nhầm form mở bàn
                filterMenu();
            }
        });
        searchBtn?.addEventListener('click', filterMenu);
        resetBtn?.addEventListener('click', function () {
            if (searchInput) searchInput.value = '';
            filterMenu();
            searchInput?.focus();
        });
    });

    // --- Quản lý giỏ hàng ---
    var adminCart = {}; // { id: { name, price, qty, max } }

    function formatMoney(n) {
        return Number(n || 0).toLocaleString('vi-VN') + 'đ';
    }

    function escapeHtml(str) {
        var div = document.createElement('div');
        div.textContent = str;
        return div.innerHTML;
    }

    function changeQty(id, name, delta, maxQty, price) {
        var item = adminCart[id];
        var limit = Number(maxQty ?? (item ? item.max : 0));
        var unitPrice = Number(price ?? (item ? item.price : 0));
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
            adminCart[id] = { name: name, price: unitPrice, qty: newQty, max: limit };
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
        var priceEl = document.getElementById('cart-total-price');
        if (!display || !list || !hidden) return;

        var ids = Object.keys(adminCart);
        if (ids.length === 0) {
            display.style.display = 'none';
            list.innerHTML = '';
            hidden.innerHTML = '';
            totalEl.textContent = '0';
            if (priceEl) priceEl.textContent = '0đ';
            return;
        }

        display.style.display = 'block';
        var total = 0;
        var totalPrice = 0;

        list.innerHTML = ids.map(function (id) {
            var f = adminCart[id];
            var lineTotal = f.qty * f.price;
            total += f.qty;
            totalPrice += lineTotal;
            return '<div class="cart-row" data-id="' + id + '" data-name="' + escapeHtml(f.name) + '" data-price="' + f.price + '" data-max="' + f.max + '">' +
                       '<span class="cart-name">' + escapeHtml(f.name) + ' <small style="color:#D4AF37;font-weight:700;">(' + formatMoney(lineTotal) + ')</small></span>' +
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
        if (priceEl) priceEl.textContent = formatMoney(totalPrice);
    }

    document.addEventListener('click', function (e) {
        var btn = e.target.closest('[data-action]');
        if (!btn || btn.disabled) return;

        var holder = btn.closest('.food-card-admin, .cart-row');
        if (!holder) return;

        var id = holder.dataset.id;
        var name = holder.dataset.name;
        var max = holder.dataset.max;
        var price = holder.dataset.price;
        var action = btn.dataset.action;

        if (action === 'inc') changeQty(id, name, 1, max, price);
        else if (action === 'dec') changeQty(id, name, -1, max, price);
        else if (action === 'remove') changeQty(id, name, -(adminCart[id] ? adminCart[id].qty : 0), max, price);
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
                var timerEl = document.getElementById('timer-' + id);
                if (timerEl) timerEl.textContent = left;
                return;
            }
            clearInterval(interval);
            document.getElementById('status-text-' + id).innerHTML = '<small style="color:#198754;">(Sẵn sàng)</small>';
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
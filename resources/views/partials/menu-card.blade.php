@php
    $available = (int) ($menu->available_quantity ?? 0);
    $isSoldOut = $available <= 0;
    $imageUrl = str_contains($menu->image, 'images/')
        ? asset($menu->image)
        : asset('images/' . $menu->image);
@endphp

<div class="menu-card" style="{{ $isSoldOut ? 'opacity: 0.7; position: relative;' : '' }}">
    @if($isSoldOut)
        <div style="position: absolute; top: 50%; left: 50%; transform: translate(-50%, -50%); z-index: 10; background: rgba(231, 76, 60, 0.9); color: white; padding: 5px 15px; border-radius: 4px; font-weight: bold; width: 80%; text-align: center;">
            TẠM HẾT MÓN
        </div>
    @endif

    <div class="img-container">
        <a href="{{ route('menu.detail', $menu->id) }}">
            <img src="{{ $imageUrl }}"
                 alt="{{ $menu->name }}"
                 class="product-img"
                 style="{{ $isSoldOut ? 'filter: grayscale(100%);' : '' }}"
                 onerror="this.src='{{ asset('images/default.jpg') }}'">
        </a>
    </div>

    <h3 class="product-name">{{ $menu->name }}</h3>

    <div class="price-text">
        {{ number_format($menu->price, 0, ',', '.') }} VNĐ
    </div>

    @if(!$isSoldOut)
        <div style="font-size: 13px; color: #198754; margin: 5px 0;">
            Có thể đặt tối đa {{ $available }} phần
        </div>
    @endif

    <div class="card-buttons">
        <a href="{{ route('menu.detail', $menu->id) }}" class="btn-action btn-detail-red">
            Chi Tiết
        </a>

        @if($isSoldOut)
            <button class="btn-action" disabled style="background-color: #ccc; cursor: not-allowed; color: #666;">
                Tạm hết món
            </button>
        @else
            <button class="btn-action btn-add-green add-to-cart-btn" data-food-id="{{ $menu->id }}">
                <i class="fa fa-shopping-cart"></i> Thêm
            </button>
        @endif
    </div>
</div>
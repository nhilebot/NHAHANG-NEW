@extends('shared')

@section('title', 'Thực đơn Salad - Restaurant')

@section('head')
<link rel="stylesheet" href="{{ asset('css/pages/salad.css') }}?v=1">
<link rel="stylesheet" href="{{ asset('css/pages/menu-mobile.css') }}?v=1">
@endsection
@section('content')
<div class="container">
    <div class="menu-banner"> <img src="{{ asset('images/bannersl.jpg') }}" alt="Banner Hải Sản" class="banner-img"> 
        <div class="banner-overlay">
            <h1 class="section-title">Thực đơn Salad</h1>
            <p class="section-subtitle">
                Góp phần không thể thiếu trong bữa tiệc đầy ắp mỹ vị, những dĩa salad tươi mát giúp thực khách cân bằng lại vị giác và bổ sung nguồn năng lượng xanh lành mạnh.
            </p>
        </div>
    </div>
<div class="container">
    
    <div class="category-nav">
        <a href="{{ url('/menu') }}" class="btn-category">Tất cả</a>
        <a href="{{ url('/seafood') }}" class="btn-category">Hải sản</a>
        <a href="{{ url('/special') }}" class="btn-category">Món đặc biệt</a>
        <a href="{{ url('/salad') }}" class="btn-category active">Salad</a>
        <a href="{{ url('/vietnamese') }}" class="btn-category">Món Việt</a>
        <a href="{{ url('/desserts') }}" class="btn-category">Tráng miệng</a>
        <a href="{{ url('/drinks') }}" class="btn-category">Đồ uống</a>
    </div>

    <div class="menu-grid">
        @foreach($menus as $menu)
        <div class="menu-card">
            
            <div class="img-container">
                <a href="{{ route('menu.detail', $menu->id) }}">
                    <img src="{{ asset($menu->image) }}" class="product-img" alt="{{ $menu->name }}">
                </a>
            </div>

            <h4 class="product-name">{{ $menu->name }}</h4>
            <p class="price-text">{{ number_format($menu->price, 0, ',', '.') }} VNĐ</p>
            
            <div class="card-buttons">
                <a href="{{ route('menu.detail', $menu->id) }}" class="btn-action btn-detail-red">Chi Tiết</a>
                <button class="btn-action btn-add-green add-to-cart-btn" data-food-id="{{ $menu->id }}">
                    <i class="fa fa-shopping-cart"></i> Thêm
                </button>
            </div>
        </div>
        @endforeach
    </div>
</div>
</div>

<script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>

<script>
$(document).ready(function() {
    $('.add-to-cart-btn').on('click', function(e) {
        e.preventDefault();
        var foodId = $(this).data('food-id');
        var button = $(this);
        
        button.prop('disabled', true).html('<i class="fa fa-spinner fa-spin"></i>');
        
        $.ajax({
            url: '{{ route("cart.add") }}',
            method: 'POST',
            headers: { 'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content') },
            data: { menu_id: foodId, quantity: 1 },
            success: function(response) {
                if (response.success) {
                    // Cùng thông báo với trang Chi tiết món ăn
                    Swal.fire({
                        icon: 'success',
                        title: 'Đã thêm vào thực đơn!',
                        showConfirmButton: false,
                        timer: 1500,
                        iconColor: '#e74c3c'
                    });
                    if (response.count !== undefined) {
                        $('.navbar .badge, #cart-count').text(response.count);
                    }
                } else {
                    Swal.fire({
                        icon: 'error',
                        title: 'Lỗi',
                        text: response.message ? response.message : 'Không thể thêm món!',
                        confirmButtonColor: '#e74c3c'
                    });
                }
                button.prop('disabled', false).html('<i class="fa fa-shopping-cart"></i> Thêm');
            },
            error: function(xhr) {
                var serverMsg = xhr.responseJSON && xhr.responseJSON.message ? xhr.responseJSON.message : '';
                Swal.fire({
                    icon: 'error',
                    title: 'Thông báo',
                    text: xhr.status === 401 || !serverMsg
                        ? 'Vui lòng đăng nhập để thực hiện đặt món!'
                        : serverMsg,
                    confirmButtonColor: '#e74c3c'
                });
                button.prop('disabled', false).html('<i class="fa fa-shopping-cart"></i> Thêm');
            }
        });
    });
});
</script>
@endsection
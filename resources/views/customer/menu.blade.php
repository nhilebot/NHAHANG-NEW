@extends('layouts.customer')

@section('title', 'Khám phá thực đơn - Restaurant')

@section('head')
<link rel="stylesheet" href="{{ asset('css/customer/menu.css') }}?v=1">
<link rel="stylesheet" href="{{ asset('css/customer/menu-mobile.css') }}?v=1">
<link rel="stylesheet" href="{{ asset('css/customer/best-sellers.css') }}?v=1">
<link rel="stylesheet" href="{{ asset('css/customer/menu-pagination.css') }}?v=1">
@endsection

@section('content')
<div class="container">
    <div class="menu-banner"> <img src="{{ asset('images/monhan.jpg') }}" alt="Banner Hải Sản" class="banner-img"> 
        <div class="banner-overlay">
            <h1 class="section-title">Khám phá thực đơn</h1>
        </div>
    </div>
<div class="container">
    <div class="row">
        <div class="col-md-6 col-md-offset-3">
            <form action="{{ url('/menu') }}" method="GET">
                <div class="input-group search-box">
                    <input type="text" name="search" class="form-control" placeholder="Hôm nay bạn muốn ăn gì..." value="{{ request('search') }}">
                    <span class="input-group-btn">
                        <button class="btn btn-search" type="submit">
                            <i class="fa fa-search"></i> Tìm ngay
                        </button>
                    </span>
                </div>
            </form>
        </div>
    </div>
    
    <div class="category-nav">
    <a href="{{ url('/menu') }}" class="btn-category {{ !request('category_id') ? 'active' : '' }}">Tất cả</a>
    
    <a href="{{ route('menu.seafood') }}" class="btn-category">Hải sản</a>

    {{-- Các nút khác vẫn giữ vòng lặp hoặc viết tay tùy bạn --}}
    @foreach($categories as $cat)
        @if($cat->id != 1) {{-- Bỏ qua ID 1 nếu 1 là Hải sản để tránh trùng nút --}}
            <a href="{{ url('/menu?category_id=' . $cat->id) }}" class="btn-category">
                {{ $cat->name }}
            </a>
        @endif
    @endforeach
</div>

    {{-- MÓN BÁN CHẠY (chỉ hiện khi có dữ liệu và không đang tìm kiếm / lọc) --}}
    @include('partials.best-sellers')

    <div class="category-container" id="thuc-don">
        {{-- NHÓM MÓN ĂN TỰ ĐỘNG THEO TÊN DANH MỤC TRONG ADMIN --}}
        @php 
            $groupedMenus = $menus->getCollection()->groupBy(function($menu) {
                // Sử dụng relationship mà chúng ta đã làm ở Admin
                return $menu->category_relation ? $menu->category_relation->name : 'Chưa phân loại';
            }); 
        @endphp

        @if($groupedMenus->isEmpty())
            <div class="text-center" style="padding: 50px; color: #777;">
                <h3>Không tìm thấy thực đơn nào phù hợp.</h3>
            </div>
        @else
            @foreach($groupedMenus as $categoryName => $menuGroup)
                {{-- In thẳng tên danh mục từ Database ra đây --}}
                <h2 class="category-section-title">{{ $categoryName }}</h2>
                
                <div class="menu-grid">
        @foreach($menuGroup as $menu)
            @include('partials.menu-card', ['menu' => $menu])
        @endforeach
    </div>
            @endforeach
        @endif
    </div>

    {{-- PHÂN TRANG --}}
    @if($menus->hasPages())
        <div class="menu-pager-wrap">
            <!-- <p class="menu-pager-info">Hiển thị {{ $menus->firstItem() }}–{{ $menus->lastItem() }} trên {{ $menus->total() }} món</p> -->
            {{ $menus->links('partials.menu-pagination') }}
        </div>
    @endif
</div>
</div>

<script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
<script>
$(document).ready(function() {
    $(document).on('click', '.add-to-cart-btn', function(e) {
        e.preventDefault();
        var foodId = $(this).data('food-id');
        var button = $(this);

        button.prop('disabled', true).html('<i class="fa fa-spinner fa-spin"></i>');

        $.ajax({
            url: '{{ route("reservation.addToCart") }}', 
            method: 'POST',
            data: {
                _token: '{{ csrf_token() }}',
                food_id: foodId,
                quantity: 1
            },
            success: function(response) {
                if (response.success) {
                    // Cùng thông báo với trang Chi tiết món ăn
                    Swal.fire({
                        icon: 'success',
                        title: 'Đã thêm vào thực đơn!',
                        text: response.message,
                        showConfirmButton: false,
                        timer: 1500,
                        iconColor: '#e74c3c'
                    });
                    $('.badge').text(response.cartCount);
                } else {
                    Swal.fire({
                        icon: 'error',
                        title: 'Lỗi',
                        text: response.message ? response.message : 'Không thể thêm món!',
                        confirmButtonColor: '#e74c3c'
                    });
                }
            },
            error: function() {
                Swal.fire({
                    icon: 'error',
                    title: 'Thông báo',
                    text: 'Vui lòng đăng nhập để thực hiện đặt món!',
                    confirmButtonColor: '#e74c3c'
                });
            },
            complete: function() {
                button.prop('disabled', false).html('<i class="fa fa-shopping-cart"></i> Thêm');
            }
        });
    });

    function showToast(message, type) {
        $('.toast-notification').remove();
        var toastClass = type === 'error' ? 'toast-notification error' : 'toast-notification';
        var toast = $('<div class="' + toastClass + '">' + message + '</div>');
        $('body').append(toast);
        setTimeout(() => toast.addClass('show'), 100);
        setTimeout(() => {
            toast.removeClass('show');
            setTimeout(() => toast.remove(), 300);
        }, 3000);
    }
});
</script>
@endsection
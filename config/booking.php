<?php

/**
 * Cấu hình nghiệp vụ Hủy đặt bàn & Hoàn/Mất cọc.
 * Sửa số phút ở ĐÂY (hoặc đặt biến trong .env) là toàn bộ hệ thống tự cập nhật:
 * API hủy, quét No-show, nút/popup trên Web khách hàng và trang Quản lý.
 *
 * Ví dụ khi bảo vệ đồ án muốn demo nhanh: BOOKING_FREE_CANCEL_MINUTES=1 trong .env
 * rồi chạy: php artisan config:clear
 */
return [
    // Múi giờ dùng để ghép "ngày + giờ hẹn" thành một thời điểm cụ thể khi so sánh.
    // Dùng chung với lúc khách đặt bàn (ReservationController::store) để không lệch phút.
    'timezone' => env('BOOKING_TIMEZONE', 'Asia/Ho_Chi_Minh'),

    // PENDING_WARN_MINUTES: đơn đang chờ xác nhận cọc (PENDING) mà quá từng này phút kể từ lúc tạo
    // thì giao diện Admin/Staff hiện nhãn cam "Chờ duyệt cọc quá N phút" để nhắc nhân viên kiểm tra.
    // CHỈ CẢNH BÁO - hệ thống KHÔNG tự hủy đơn PENDING; nhân viên tự bấm Xác nhận cọc hoặc Hủy đơn.
    'pending_warn_minutes' => (int) env('BOOKING_PENDING_WARN_MINUTES', 5),

    // FREE_CANCEL_MINUTES: khách được hủy MIỄN PHÍ (hoàn 100% cọc) nếu báo hủy
    // trước giờ hẹn tối thiểu từng này phút. Ít hơn => hủy muộn, mất cọc.
    'free_cancel_minutes' => (int) env('BOOKING_FREE_CANCEL_MINUTES', 5),

    // NO_SHOW_GRACE_MINUTES: thời gian giữ bàn tối đa sau giờ hẹn.
    // Quá mốc này mà chưa check-in => No-show, mất cọc, mở lại bàn.
    // CHỈ áp dụng tự hủy cho đơn ĐÃ XÁC NHẬN CỌC (CONFIRMED).
    'no_show_grace_minutes' => (int) env('BOOKING_NO_SHOW_GRACE_MINUTES', 5),
    'emails_enabled' => env('RESERVATION_EMAILS_ENABLED', false),
];

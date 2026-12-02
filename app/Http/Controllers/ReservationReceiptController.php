<?php

namespace App\Http\Controllers;

use App\Models\ReservationReceipt;
use Illuminate\Support\Facades\Storage;

/**
 * Xem ảnh biên lai chuyển khoản cọc.
 * Ảnh được khách tải lên ở bước đặt cọc (CartController@checkout) và lưu ở kho riêng
 * storage/app/receipts/deposit/ (không public). Chỉ chủ đơn, staff, admin được xem.
 */
class ReservationReceiptController extends Controller
{
    public function show(ReservationReceipt $receipt)
    {
        $user = auth()->user();
        $reservation = $receipt->reservation;

        $allowed = $user->isAdmin()
            || $user->isStaff()
            || ($reservation && (int) $reservation->user_id === (int) $user->id);

        abort_unless($allowed, 403);

        $disk = Storage::disk($receipt->disk);
        abort_unless($disk->exists($receipt->path), 404, 'Không tìm thấy file biên lai.');
        // Xóa ký tự thừa đã lỡ in ra trước đó (nếu có) để ảnh không bị hỏng
        while (ob_get_level() > 0) {
            ob_end_clean();
        }
        return $disk->response($receipt->path, null, [
            'Content-Type'           => $receipt->mime_type,
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control'          => 'private, max-age=0, must-revalidate',
        ]);
    }
}
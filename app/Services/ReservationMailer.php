<?php

namespace App\Services;

use App\Mail\BookingConfirmation;
use App\Models\Reservation;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

class ReservationMailer
{
    public static function sendConfirmedEmail(Reservation $reservation): void
    {
        if (!config('booking.emails_enabled', true)) {
            return;
        }

        if (!$reservation->email) {
            Log::warning('Booking confirmation email skipped: no email address.', [
                'reservation_id' => $reservation->id,
            ]);
            return;
        }

        try {
            Mail::to($reservation->email)
                ->send(new BookingConfirmation($reservation->loadMissing('table')));
        } catch (\Throwable $e) {
            Log::error('Booking confirmation email failed.', [
                'reservation_id' => $reservation->id,
                'exception' => $e,
            ]);
        }
    }
}
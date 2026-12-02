<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ReservationReceipt extends Model
{
    protected $fillable = [
        'reservation_id',
        'uploaded_by',
        'disk',
        'path',
        'original_name',
        'mime_type',
        'size',
    ];

    public function reservation()
    {
        return $this->belongsTo(Reservation::class);
    }

    public function uploader()
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }
}
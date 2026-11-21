<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ReservationItemIngredient extends Model
{
    protected $table = 'reservation_item_ingredients';

    protected $fillable = [
        'reservation_item_id',
        'ingredient_id',
        'quantity_per_portion',
        'portion_quantity',
        'required_quantity',
        'held_quantity',
        'exported_quantity',
        'released_quantity',
        'returned_quantity',
        'wasted_quantity',
        'stock_unit',
    ];

    protected $casts = [
        'quantity_per_portion' => 'decimal:3',
        'portion_quantity' => 'integer',
        'required_quantity' => 'decimal:3',
        'held_quantity' => 'decimal:3',
        'exported_quantity' => 'decimal:3',
        'released_quantity' => 'decimal:3',
        'returned_quantity' => 'decimal:3',
        'wasted_quantity' => 'decimal:3',
    ];

    public function reservationItem()
    {
        return $this->belongsTo(
            ReservationItem::class,
            'reservation_item_id'
        );
    }

    public function ingredient()
    {
        return $this->belongsTo(Ingredient::class);
    }
}

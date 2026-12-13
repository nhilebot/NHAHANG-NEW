<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Menu extends Model
{
    use HasFactory;

    protected $fillable = ['name', 'price', 'image', 'description', 'stock', 'id_category', 'category_id', 'status',];
    
    protected $hidden = ['created_at', 'updated_at'];
    
    public function orderItems()
    {
        return $this->hasMany(OrderItem::class);
    }

    /** Công thức định lượng của món (nếu đã có). */
    public function recipe()
    {
        return $this->hasOne(Recipe::class);
    }
    public function comments()
{
    return $this->hasMany(Comment::class)->where('status', 1)->orderBy('created_at', 'desc');
}

public function getAverageRatingAttribute()
{
    return $this->comments()->avg('rating') ?: 5;
}

public function getCommentsCountAttribute()
{
    return $this->comments()->count();
}
// File: app/Models/Menu.php

public function category_relation() // Đổi tên hàm ở đây
{
    return $this->belongsTo(Category::class, 'category_id');
}

    // category_id => cột chữ `category` mà các trang /seafood, /drinks... đang lọc.
    public const CATEGORY_SLUGS = [
        1 => 'seafood',
        2 => 'special',
        3 => 'salad',
        4 => 'dessert',
        5 => 'drink',
        6 => 'vietnamese',
    ];

    protected static function booted(): void
    {
        static::saving(function (Menu $menu) {
            if ($menu->isDirty('category_id') && !$menu->isDirty('category')) {
                $menu->category = self::CATEGORY_SLUGS[(int) $menu->category_id] ?? null;
            }
        });
    }
}

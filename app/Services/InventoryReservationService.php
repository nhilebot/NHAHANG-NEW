<?php

namespace App\Services;

use App\Models\Ingredient;
use App\Models\ReservationItem;
use App\Models\ReservationItemIngredient;
use App\Models\StockMovement;
use Illuminate\Support\Facades\DB;
use DomainException;
class InventoryReservationService
{
    public function __construct(
        protected StockService $stockService
    ) {}

    /**
     * Giữ nguyên liệu cho một dòng món.
     * Không làm giảm tồn kho thực tế.
     */
    public function holdForItem(
        ReservationItem $item,
        ?int $userId = null
    ): bool {
        return DB::transaction(function () use ($item, $userId) {

            $item = ReservationItem::whereKey($item->id)
                ->lockForUpdate()
                ->firstOrFail();

            // Chỉ xử lý các nguồn đơn hàng được quản lý kho.
            $allowedSources = [
                'customer_preorder',
                'staff_walkin',
                'staff_extra',
            ];

            if (!in_array($item->source, $allowedSources, true)) {
                return false;
            }

            $portionQuantity = (int) $item->active_quantity;

            if ($portionQuantity <= 0) {
                return false;
            }

            // Chống giữ nguyên liệu trùng cho cùng dòng món.
            if ($item->ingredientUsages()->exists()) {
                return false;
            }

            $item->loadMissing('menu.recipe.items.ingredient');

            $recipe = $item->menu?->recipe;

            if (!$recipe) {
                throw new DomainException(
                    "Món \"{$item->menu_name}\" chưa có công thức."
                );
            }

            if ($recipe->is_sample) {
                throw new DomainException(
                    "Công thức món \"{$item->menu_name}\" vẫn là công thức minh họa."
                );
            }

            $recipeItems = $recipe->items
                ->sortBy('ingredient_id')
                ->values();

            if ($recipeItems->isEmpty()) {
                throw new DomainException(
                    "Công thức món \"{$item->menu_name}\" chưa có nguyên liệu."
                );
            }

            // Tính định lượng trước khi giữ kho.
            $requirements = [];

            foreach ($recipeItems as $recipeItem) {
                $ingredient = $recipeItem->ingredient;

                if (!$ingredient || !$ingredient->is_active) {
                    throw new DomainException(
                        "Có nguyên liệu không còn hoạt động trong công thức món \"{$item->menu_name}\"."
                    );
                }

                $perPortion = $recipeItem->quantityInStockUnit();

                if ($perPortion <= 0) {
                    throw new DomainException(
                        "Định lượng nguyên liệu không hợp lệ."
                    );
                }

                $required = round(
                    $perPortion * $portionQuantity,
                    3
                );

                $requirements[] = [
                    'ingredient_id' => $ingredient->id,
                    'per_portion' => $perPortion,
                    'required' => $required,
                    'stock_unit' => $ingredient->unit,
                ];
            }

            // Kiểm tra tất cả nguyên liệu trước khi tạo bản ghi giữ kho.
            foreach ($requirements as $requirement) {
                $ingredient = Ingredient::whereKey(
                    $requirement['ingredient_id']
                )->lockForUpdate()->firstOrFail();

                $heldByOthers = (float) ReservationItemIngredient::where(
                    'ingredient_id',
                    $ingredient->id
                )->sum('held_quantity');

                $available = round(
                    (float) $ingredient->current_stock - $heldByOthers,
                    3
                );

                if ($available < $requirement['required']) {
                    throw new DomainException(
                        "Không đủ nguyên liệu \"{$ingredient->name}\". "
                        . "Có thể giữ: {$available} {$ingredient->unit}; "
                        . "cần: {$requirement['required']} {$ingredient->unit}."
                    );
                }
            }

            // Chỉ tạo bản ghi sau khi tất cả nguyên liệu đều đủ.
            foreach ($requirements as $requirement) {
                ReservationItemIngredient::create([
                    'reservation_item_id' => $item->id,
                    'ingredient_id' => $requirement['ingredient_id'],
                    'quantity_per_portion' => $requirement['per_portion'],
                    'portion_quantity' => $portionQuantity,
                    'required_quantity' => $requirement['required'],
                    'held_quantity' => $requirement['required'],
                    'exported_quantity' => 0,
                    'released_quantity' => 0,
                    'returned_quantity' => 0,
                    'wasted_quantity' => 0,
                    'stock_unit' => $requirement['stock_unit'],
                ]);
            }

            return true;
        });
    }

    /**
     * Giữ thêm nguyên liệu khi tăng số phần của một dòng đã giữ kho.
     * Dùng định lượng đã chụp trên dòng để khớp với lúc hủy/giảm.
     */
    public function holdExtraPortions(
        ReservationItem $item,
        int $extraPortions
    ): void {
        if ($extraPortions <= 0) {
            return;
        }

        DB::transaction(function () use ($item, $extraPortions) {
            $usages = ReservationItemIngredient::where(
                'reservation_item_id',
                $item->id
            )
                ->orderBy('ingredient_id')
                ->lockForUpdate()
                ->get();

            foreach ($usages as $usage) {
                $ingredient = Ingredient::whereKey($usage->ingredient_id)
                    ->lockForUpdate()
                    ->firstOrFail();

                $required = round(
                    (float) $usage->quantity_per_portion * $extraPortions,
                    3
                );

                $available = round(
                    (float) $ingredient->current_stock
                    - (float) ReservationItemIngredient::where(
                        'ingredient_id',
                        $ingredient->id
                    )->sum('held_quantity'),
                    3
                );

                if (!$ingredient->is_active || $available < $required) {
                    throw new DomainException(
                        "Không đủ nguyên liệu \"{$ingredient->name}\". "
                        . "Có thể giữ: {$available} {$ingredient->unit}; "
                        . "cần: {$required} {$ingredient->unit}."
                    );
                }

                $usage->portion_quantity = (int) $usage->portion_quantity + $extraPortions;
                $usage->required_quantity = round((float) $usage->required_quantity + $required, 3);
                $usage->held_quantity = round((float) $usage->held_quantity + $required, 3);
                $usage->save();
            }
        });
    }

    /**
     * Xuất kho lượng nguyên liệu đã giữ khi gửi món xuống bếp.
     * Gọi lại lần nữa sẽ không xuất trùng vì held_quantity đã bằng 0.
     */
    public function exportHeldForItem(
        ReservationItem $item,
        ?int $userId = null
    ): float {
        return DB::transaction(function () use ($item, $userId) {

            $item = ReservationItem::whereKey($item->id)
                ->lockForUpdate()
                ->firstOrFail();

            $usages = ReservationItemIngredient::where(
                'reservation_item_id',
                $item->id
            )->orderBy('ingredient_id')
                ->lockForUpdate()
                ->get();

            $totalExported = 0;

            foreach ($usages as $usage) {
                $quantity = (float) $usage->held_quantity;

                if ($quantity <= 0) {
                    continue;
                }

                $ingredient = Ingredient::findOrFail(
                    $usage->ingredient_id
                );

                $this->stockService->move(
                    ingredientId: $ingredient->id,
                    type: StockMovement::TYPE_OUT,
                    signedQty: -$quantity,
                    reference: $item,
                    note: "Xuất nguyên liệu cho món: {$item->menu_name}",
                    userId: $userId,
                );

                $usage->held_quantity = 0;

                $usage->exported_quantity = round(
                    (float) $usage->exported_quantity + $quantity,
                    3
                );

                $usage->save();

                $totalExported += $quantity;
            }

            return round($totalExported, 3);
        });
    }

    /**
     * Giải phóng hoặc hoàn nguyên liệu khi hủy/giảm số phần món.
     *
     * $wasCooked = false:
     * - Nguyên liệu đang giữ: giải phóng.
     * - Nguyên liệu đã xuất: hoàn kho.
     *
     * $wasCooked = true:
     * - Nguyên liệu đã xuất: ghi nhận hao hụt, không hoàn kho.
     */
    public function cancelPortions(
        ReservationItem $item,
        int $cancelledPortions,
        bool $wasCooked,
        ?int $userId = null
    ): void {
        if ($cancelledPortions <= 0) {
            return;
        }

        DB::transaction(function () use (
            $item,
            $cancelledPortions,
            $wasCooked,
            $userId
        ) {
            $item = ReservationItem::whereKey($item->id)
                ->lockForUpdate()
                ->firstOrFail();

            $usages = ReservationItemIngredient::where(
                'reservation_item_id',
                $item->id
            )
                ->orderBy('ingredient_id')
                ->lockForUpdate()
                ->get();

            if ($usages->isEmpty()) {
                return;
            }

            foreach ($usages as $usage) {
                $portionQuantity = (int) $usage->portion_quantity;

                if ($cancelledPortions > $portionQuantity) {
                    throw new DomainException(
                        'Số phần hủy vượt quá số phần đang được theo dõi nguyên liệu.'
                    );
                }

                $quantityToProcess = round(
                    (float) $usage->quantity_per_portion * $cancelledPortions,
                    3
                );

                // Ưu tiên giải phóng lượng chưa xuất kho.
                $held = min(
                    (float) $usage->held_quantity,
                    $quantityToProcess
                );

                if ($held > 0) {
                    $usage->held_quantity = round(
                        (float) $usage->held_quantity - $held,
                        3
                    );

                    $usage->released_quantity = round(
                        (float) $usage->released_quantity + $held,
                        3
                    );
                }

                // Phần còn lại đã được xuất kho trước đó.
                $remaining = round($quantityToProcess - $held, 3);

                $availableExported = max(
                    0,
                    (float) $usage->exported_quantity
                    - (float) $usage->returned_quantity
                    - (float) $usage->wasted_quantity
                );

                if ($remaining > $availableExported) {
                    throw new DomainException(
                        'Số lượng nguyên liệu cần xử lý vượt quá lượng đã xuất kho.'
                    );
                }

                if ($remaining > 0) {
                    if ($wasCooked) {
                        // Đã chế biến: ghi nhận hao hụt, không hoàn kho.
                        $usage->wasted_quantity = round(
                            (float) $usage->wasted_quantity + $remaining,
                            3
                        );
                    } else {
                        // Chưa chế biến: hoàn nguyên liệu về kho.
                        $this->stockService->move(
                            ingredientId: $usage->ingredient_id,
                            type: StockMovement::TYPE_RETURN,
                            signedQty: $remaining,
                            reference: $item,
                            note: "Nhập hoàn do hủy đơn đặt bàn #{$item->reservation_id}: {$item->menu_name}",
                            userId: $userId,
                        );

                        $usage->returned_quantity = round(
                            (float) $usage->returned_quantity + $remaining,
                            3
                        );
                    }
                }

                $usage->portion_quantity = max(
                    0,
                    $portionQuantity - $cancelledPortions
                );

                $usage->required_quantity = max(
                    0,
                    round(
                        (float) $usage->required_quantity - $quantityToProcess,
                        3
                    )
                );

                $usage->save();
            }
        });
    }

    /**
     * Giải phóng toàn bộ nguyên liệu đang giữ khi đơn bị hủy
     * trước khi gửi xuống bếp.
     */
    public function releaseHeldForItem(
        ReservationItem $item
    ): void {
        DB::transaction(function () use ($item) {
            $usages = ReservationItemIngredient::where(
                'reservation_item_id',
                $item->id
            )
                ->lockForUpdate()
                ->get();

            foreach ($usages as $usage) {
                $held = (float) $usage->held_quantity;

                if ($held <= 0) {
                    continue;
                }

                $usage->held_quantity = 0;

                $usage->released_quantity = round(
                    (float) $usage->released_quantity + $held,
                    3
                );

                $usage->save();
            }
        });
    }

}

<?php

namespace App\Services;

use App\Models\Menu;
use App\Models\ReservationItemIngredient;
use Illuminate\Support\Collection;

class MenuAvailabilityService
{
    /**
     * Gắn available_quantity và is_sold_out cho một danh sách món (Collection).
     */
    public function attachAvailability(Collection $menus): Collection
    {
        $heldByIngredient = $this->getHeldByIngredient($menus);

        return $menus->each(function (Menu $menu) use ($heldByIngredient) {
            $menu->available_quantity = $this->calculateAvailableQuantity($menu, $heldByIngredient);
            $menu->is_sold_out = $menu->available_quantity <= 0;
        });
    }

    /**
     * Tính số phần còn lại có thể bán cho 1 món duy nhất.
     */
    public function getAvailableQuantity(Menu $menu): int
    {
        $menu->loadMissing('recipe.items.ingredient');
        $heldByIngredient = $this->getHeldByIngredient(collect([$menu]));

        return $this->calculateAvailableQuantity($menu, $heldByIngredient);
    }

    private function getHeldByIngredient(Collection $menus): Collection
    {
        $ingredientIds = $menus
            ->flatMap(fn (Menu $menu) => $menu->recipe?->items->pluck('ingredient_id') ?? collect())
            ->unique()
            ->values();

        if ($ingredientIds->isEmpty()) {
            return collect();
        }

        return ReservationItemIngredient::query()
            ->selectRaw('ingredient_id, SUM(held_quantity) as total_held')
            ->whereIn('ingredient_id', $ingredientIds)
            ->groupBy('ingredient_id')
            ->pluck('total_held', 'ingredient_id');
    }

    private function calculateAvailableQuantity(Menu $menu, Collection $heldByIngredient): int
    {
        if ((int) $menu->stock <= 0) {
            return 0;
        }

        $recipe = $menu->recipe;
        if (!$recipe || $recipe->is_sample) {
            return 0;
        }

        $recipeItems = $recipe->items;
        if ($recipeItems->isEmpty()) {
            return 0;
        }

        $possiblePortions = [];

        foreach ($recipeItems as $recipeItem) {
            $ingredient = $recipeItem->ingredient;
            if (!$ingredient || !$ingredient->is_active) {
                return 0;
            }

            $perPortion = $recipeItem->quantityInStockUnit();
            if ($perPortion <= 0) {
                return 0;
            }

            $held = (float) ($heldByIngredient[$ingredient->id] ?? 0);
            $available = max(0, (float) $ingredient->current_stock - $held);

            $possiblePortions[] = (int) floor($available / $perPortion);
        }

        return min((int) $menu->stock, min($possiblePortions));
    }
}
<?php

namespace App\Http\Controllers;

use App\Models\Menu;
use Illuminate\Http\Request;
use App\Models\ReservationItemIngredient;
class MenuchitietController extends Controller
{
    public function index(Request $request)
{
    // Lấy tất cả danh mục
    $categories = \App\Models\Category::all();

    // Khởi tạo query
    $menus = \App\Models\Menu::with('category_relation')
                ->where('status', 1);

    // Tìm kiếm theo tên món
    if ($request->filled('search')) {
        $menus->where(function($query) use ($request) {
            $query->where('name', 'LIKE', '%' . $request->search . '%')
                  ->orWhere('description', 'LIKE', '%' . $request->search . '%');
        });
    }

    // Lọc theo danh mục
    if ($request->filled('category_id')) {
        $menus->where('category_id', $request->category_id);
    }

    // Lấy dữ liệu: PHÂN TRANG 12 món/trang (chia đều cho lưới 2, 3, 4 cột).
    // Xếp theo danh mục rồi theo id để các món cùng nhóm đứng cạnh nhau.
    // withQueryString(): giữ ?search= / ?category_id= khi chuyển trang.
    // fragment('thuc-don'): đổi trang xong tự cuộn tới danh sách món, không phải kéo từ banner xuống.
    $menus = $menus->with('recipe.items.ingredient')
               ->orderBy('category_id')
               ->orderBy('id')
               ->paginate(12)
               ->onEachSide(1)
               ->withQueryString()
               ->fragment('thuc-don');

// Lấy danh sách nguyên liệu có trong công thức các món.
$ingredientIds = $menus->getCollection()
    ->flatMap(fn ($menu) => $menu->recipe?->items
        ->pluck('ingredient_id') ?? collect())
    ->unique()
    ->values();

// Tổng lượng nguyên liệu đang được giữ cho các đơn.
$heldByIngredient = ReservationItemIngredient::query()
    ->selectRaw('ingredient_id, SUM(held_quantity) as total_held')
    ->whereIn('ingredient_id', $ingredientIds)
    ->groupBy('ingredient_id')
    ->pluck('total_held', 'ingredient_id');

// Tính số phần thực tế có thể bán cho từng món.
$menus->getCollection()->transform(function ($menu) use ($heldByIngredient) {
    $menu->available_quantity = $this->calculateAvailableQuantity(
        $menu,
        $heldByIngredient
    );

    $menu->is_sold_out = $menu->available_quantity <= 0;

    return $menu;
});

    // Món bán chạy: chỉ hiện ở trang "Tất cả", trang số 1 (không tìm kiếm, không lọc, không ở trang 2+)
    $bestSellers = ($request->filled('search') || $request->filled('category_id') || (int) $request->query('page', 1) > 1)
        ? collect()
        : \App\Support\BestSellers::top(4);

    return view('menu', compact('menus', 'categories', 'bestSellers'));
}

    public function special()
    {
         $menus = Menu::where('category', 'special')->where('status', 1)->get();
        return view('special', compact('menus'));
    }

    public function salad()
    {
        $menus = Menu::where('category', 'salad')->where('status', 1)->get();
        return view('salad', compact('menus'));
    }

    public function desserts()
    {
        // Nếu trong DB category là 'dessert'
        // Thay get() bằng paginate(số_món_1_trang)
        $menus = Menu::where('category', 'dessert')->where('status', 1)->get();
        return view('desserts', compact('menus'));
    }

    public function drinks()
    {
        $menus = Menu::where('category', 'drink')->where('status', 1)->get();
        return view('drinks', compact('menus'));
    }

    public function seafood()
    {
        $menus = Menu::where('category', 'seafood')->where('status', 1)->get();
        return view('seafood', compact('menus'));
    }

    public function vietnamese()
    {
        $menus = Menu::where('category', 'vietnamese')->where('status', 1)->get();
        return view('vietnamese', compact('menus'));
    }

    public function showDetail($id)
    {
        // 1. Lấy thông tin món đang xem
        $menu = Menu::with(['comments.user'])
                    ->where('status', 1)
                    ->findOrFail($id);
                    
        // 2. Lấy 4 món liên quan (Ưu tiên cùng danh mục)
        $relatedMenus = Menu::where('category_id', $menu->category_id)
                    ->where('id', '!=', $id) // Bỏ qua món đang xem
                    ->where('status', 1)
                    ->inRandomOrder()
                    ->limit(4)
                    ->get();

        // 3. Trả về đúng view 'detail' và nhét cả 2 biến vào
        return view('detail', compact('menu', 'relatedMenus'));
    }
    /**
 * Tính số phần món có thể bán dựa trên tồn kho
 * thực tế và nguyên liệu đã được giữ.
 */
private function calculateAvailableQuantity($menu, $heldByIngredient): int
{
    // Không còn số lượng món được phép bán.
    if ((int) $menu->stock <= 0) {
        return 0;
    }

    $recipe = $menu->recipe;

    // Không có công thức hợp lệ thì không cho bán.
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

        $held = (float) (
            $heldByIngredient[$ingredient->id] ?? 0
        );

        $available = max(
            0,
            (float) $ingredient->current_stock - $held
        );

        $possiblePortions[] = (int) floor(
            $available / $perPortion
        );
    }

    return min(
        (int) $menu->stock,
        min($possiblePortions)
    );
}
}
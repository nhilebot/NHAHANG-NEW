<?php

namespace App\Http\Controllers;

use App\Models\Menu;
use Illuminate\Http\Request;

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

app(\App\Services\MenuAvailabilityService::class)->attachAvailability($menus->getCollection());
    // Món bán chạy: chỉ hiện ở trang "Tất cả", trang số 1 (không tìm kiếm, không lọc, không ở trang 2+)
    $bestSellers = ($request->filled('search') || $request->filled('category_id') || (int) $request->query('page', 1) > 1)
        ? collect()
        : \App\Support\BestSellers::top(4);

    return view('customer.menu', compact('menus', 'categories', 'bestSellers'));
}

    public function special()
    {
        $menus = $this->getMenusByCategory('special');
        return view('customer.special', compact('menus'));
    }

    public function salad()
    {
        $menus = $this->getMenusByCategory('salad');
        return view('customer.salad', compact('menus'));
    }

    public function desserts()
    {
        $menus = $this->getMenusByCategory('dessert');
        return view('customer.desserts', compact('menus'));
    }

    public function drinks()
    {
        $menus = $this->getMenusByCategory('drink');
        return view('customer.drinks', compact('menus'));
    }

    public function seafood()
    {
        $menus = $this->getMenusByCategory('seafood');
        return view('customer.seafood', compact('menus'));
    }

    public function vietnamese()
    {
        $menus = $this->getMenusByCategory('vietnamese');
        return view('customer.vietnamese', compact('menus'));
    }

    private function getMenusByCategory(string $category)
    {
        $menus = Menu::with('recipe.items.ingredient')
            ->where('category', $category)
            ->where('status', 1)
            ->get();

        app(\App\Services\MenuAvailabilityService::class)->attachAvailability($menus);

        return $menus;
    }
    public function showDetail($id)
    {
        // 1. Lấy thông tin món đang xem (kèm công thức/nguyên liệu để tính tồn kho thực tế)
        $menu = Menu::with(['comments.user', 'recipe.items.ingredient'])
                    ->where('status', 1)
                    ->findOrFail($id);

        // 2. Lấy 4 món liên quan (Ưu tiên cùng danh mục)
        $relatedMenus = Menu::with('recipe.items.ingredient')
                    ->where('category_id', $menu->category_id)
                    ->where('id', '!=', $id)
                    ->where('status', 1)
                    ->inRandomOrder()
                    ->limit(4)
                    ->get();

        // 3. Gắn số lượng khả dụng (available_quantity) giống hệt trang /menu
        $availability = app(\App\Services\MenuAvailabilityService::class);
        $availability->attachAvailability(collect([$menu])->merge($relatedMenus));

        // 4. Trả về view 'detail'
        return view('customer.detail', compact('menu', 'relatedMenus'));
    }
    /**
 * Tính số phần món có thể bán dựa trên tồn kho
 * thực tế và nguyên liệu đã được giữ.
 */
}
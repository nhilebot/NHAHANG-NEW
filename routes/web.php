<?php
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\{
    MenuchitietController, ContactController, ReservationController,
    BeerController, FeaturedController, BreadController, PricingController,
    OrderController, TableController, AdminController, AuthController,
    CartController, OtpPasswordController, ProfileController, CommentController,
    AdminCategoryController, AdminMenuController, AdminTableController,
    AdminUserController, BookingController, StaffOrderController, ChatbotController, AdminBillController, 
    NewsController, AdminPromotionController, ReservationPromotionController, PaymentWebhookController
};

// =========================================================
// 1. TRANG CHỦ & CÔNG KHAI
// =========================================================
Route::get('/', function () { return view('customer.home-page'); });
Route::get('/contact', [ContactController::class, 'index']);
Route::get('/beer', [BeerController::class, 'index']);
Route::get('/featured', [FeaturedController::class, 'index']);
Route::get('/bread', [BreadController::class, 'index']);
Route::get('/pricing', [PricingController::class, 'index']);
Route::get('/tables', fn () => redirect('/reservation'));

// Đặt bàn qua form trang chủ (không cần đăng nhập)
Route::post('/book-table', [BookingController::class, 'store'])->name('booking.store');

// QUẢN LÝ THỰC ĐƠN (Khách xem)
Route::controller(MenuchitietController::class)->name('menu.')->group(function () {
    Route::get('/menu', 'index')->name('index');
    Route::get('/seafood', 'seafood')->name('seafood');
    Route::get('/special', 'special')->name('special');
    Route::get('/salad', 'salad')->name('salad');
    Route::get('/desserts', 'desserts')->name('desserts');
    Route::get('/drinks', 'drinks')->name('drinks');
    Route::get('/vietnamese', 'vietnamese')->name('vietnamese');
    Route::get('/chi-tiet-mon-an/{id}', 'showDetail')->name('detail');
});

// =========================================================
// 2. AUTHENTICATION (Guest only)
// =========================================================
Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
    Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:10,1')->name('login.post');
    Route::get('/register', [AuthController::class, 'showRegister'])->name('register');
    Route::post('/register', [AuthController::class, 'register'])->middleware('throttle:10,1')->name('register.post');

    Route::get('/forgot-password', [OtpPasswordController::class, 'showForgotForm'])->name('password.request');
    Route::post('/forgot-password', [OtpPasswordController::class, 'sendOtp'])->middleware('throttle:5,1')->name('password.email');
    Route::get('/verify-otp', [OtpPasswordController::class, 'showVerifyForm'])->name('password.verify');
    Route::post('/verify-otp', [OtpPasswordController::class, 'verifyOtp'])->middleware('throttle:10,1')->name('password.update');
});

Route::post('/logout', [AuthController::class, 'logout'])->name('logout')->middleware('auth');

// =========================================================
// 3. ROUTE YÊU CẦU ĐĂNG NHẬP (dùng chung cho mọi role)
// =========================================================
Route::middleware('auth')->group(function () {

    // Hồ sơ cá nhân
    Route::get('/profile', [ProfileController::class, 'index']);
    Route::put('/profile/update', [ProfileController::class, 'update'])->name('profile.update');
    // Route xem lịch sử đơn hàng của khách
Route::get('/order-history', [App\Http\Controllers\OrderController::class, 'history'])->name('orders.history');
    // Giỏ hàng & Đặt hàng (Khách thường)
    Route::controller(CartController::class)->name('cart.')->group(function () {
        Route::get('/cart', 'index')->name('index');
        Route::post('/cart/add', 'addToCart')->name('add');
        Route::get('/cart/get', 'getCart')->name('get');
        Route::get('/clear-cart', 'clear')->name('clear');
        Route::post('/cart/checkout', 'checkout')->name('checkout');
        Route::get('/history', 'history')->name('history');
        Route::post('/cart/remove/{id}', 'remove')->name('remove'); // Đã chuyển vào trong auth
        Route::post('/cart/update', 'update')->name('update');
        Route::get('/cart/deposit-status/{id}', 'depositStatus')->name('depositStatus');
        Route::post('/cart/simulate-deposit/{id}', 'simulateDeposit')->name('simulateDeposit');
    });

    // Khuyến mãi: khách gắn/gỡ mã ở giỏ hàng
    Route::post('/cart/promotion', [ReservationPromotionController::class, 'customerApply'])->name('cart.promotion.apply');
    Route::delete('/cart/promotion', [ReservationPromotionController::class, 'customerRemove'])->name('cart.promotion.remove');

    // Đặt bàn (Khách đã đăng nhập)
    Route::controller(ReservationController::class)->name('reservation.')->group(function () {
        Route::get('/reservation', 'index')->name('index');
        Route::post('/reservation/store', 'store')->name('store');
        Route::post('/reservation/add-to-cart', 'addToCartAjax')->name('addToCart');
        Route::post('/reservation/save-note-ajax', 'saveNoteAjax')->name('saveNoteAjax');
        Route::post('/reservation/auto-save', 'autoSave')->name('autoSave');
    });

    Route::post('/order/store', [OrderController::class, 'store'])->name('order.store');
    Route::post('/order/{id}/cancel', [OrderController::class, 'cancel'])
    ->name('order.cancel');
    // Khách hủy đặt bàn trực tiếp (hoàn/mất cọc theo config/booking.php)
Route::post('/reservations/{id}/cancel', [ReservationController::class, 'cancel'])
    ->name('reservations.cancel');

    // Biên lai chuyển khoản cọc: khách tải lên; chủ đơn / staff / admin được xem (phân quyền trong controller)
    Route::get('/deposit-receipts/{receipt}', [\App\Http\Controllers\ReservationReceiptController::class, 'show'])
        ->name('deposit-receipts.show');
    Route::put('/comment/{id}', [CommentController::class, 'update'])
    ->name('comment.update');
    Route::post('/menu/{menuId}/comment', [CommentController::class, 'store'])->name('comment.store');
    Route::delete('/comment/{id}', [CommentController::class, 'destroy'])->name('comment.destroy');

    // A. HỆ THỐNG ADMIN — role_id = 2
    Route::middleware('role:admin')->prefix('admin')->name('admin.')->group(function () {
        Route::get('/reservations/{id}/payment-status', [ReservationController::class, 'paymentStatus'])
    ->name('reservations.paymentStatus');
Route::post('/reservations/{id}/simulate-transfer', [ReservationController::class, 'simulateTransfer'])
    ->name('reservations.simulateTransfer');
        // Quản lý hóa đơn
Route::get('/bills', [App\Http\Controllers\AdminBillController::class, 'index'])
    ->name('bills.index');

Route::get('/bills/{id}', [App\Http\Controllers\AdminBillController::class, 'show'])
    ->name('bills.show');
        Route::get('/', [AdminController::class, 'index'])->name('index');
    // Route::get('/employees', [AdminUserController::class, 'index'])->name('employees.index');
    // Quản lý Nhân viên (Employees) - Đổi tên cho khớp với Blade
    Route::prefix('employees')->name('employees.')->group(function () {
    // Route chính để hiện giao diện Quản lý nhân viên
    Route::get('/', [AdminUserController::class, 'employeeIndex'])->name('index'); 
    
    Route::post('/store', [AdminUserController::class, 'employeeStore'])->name('store');
    Route::delete('/{id}', [AdminUserController::class, 'employeeDestroy'])->name('destroy');
    Route::post('/shift', [AdminUserController::class, 'updateShift'])->name('shift');
});
        // Quản lý danh mục, người dùng, bàn
        Route::resource('categories', AdminCategoryController::class);
        Route::resource('users', AdminUserController::class)->except('show');
        Route::resource('tables', AdminTableController::class);
        // Quản lý khuyến mãi (mã giảm giá)
        Route::patch('promotions/{promotion}/toggle', [AdminPromotionController::class, 'toggle'])->name('promotions.toggle');
        Route::get('promotions/{promotion}/usages', [AdminPromotionController::class, 'usages'])->name('promotions.usages');
        Route::resource('promotions', AdminPromotionController::class)->except(['show']);
        // Hiển thị form tạo đơn đặt bàn mới
Route::get('/reservations/create', [ReservationController::class, 'create'])->name('reservations.create');

// Xử lý lưu dữ liệu khi submit form
Route::post('/reservations/store', [ReservationController::class, 'staffStore'])->name('reservations.store');
        // Quản lý thực đơn
        Route::prefix('menus')->name('menus.')->group(function () {
            Route::get('/', [AdminMenuController::class, 'index'])->name('index');
            Route::get('/create', [AdminMenuController::class, 'create'])->name('create');
            Route::post('/store', [AdminMenuController::class, 'store'])->name('store');
            Route::get('/{id}/edit', [AdminMenuController::class, 'edit'])->name('edit');
            Route::post('/{id}/update', [AdminMenuController::class, 'update'])->name('update');
            Route::delete('/{id}', [AdminMenuController::class, 'destroy'])->name('destroy');
        });
// Quản lý đơn hàng (Admin)
        // QUẢN LÝ KHO NGUYÊN LIỆU (chỉ Admin)
        Route::prefix('inventory')->name('inventory.')->group(function () {
            Route::resource('issues', \App\Http\Controllers\Admin\Inventory\StockIssueController::class)
    ->only(['index', 'create', 'store', 'show']);
            Route::get('/', fn () => redirect()->route('admin.inventory.ingredients.index'))->name('index');

            Route::resource('categories', \App\Http\Controllers\Admin\Inventory\IngredientCategoryController::class)
                ->except('show');
            Route::resource('suppliers', \App\Http\Controllers\Admin\Inventory\SupplierController::class);
            Route::resource('ingredients', \App\Http\Controllers\Admin\Inventory\IngredientController::class);
            Route::resource('recipes', \App\Http\Controllers\Admin\Inventory\RecipeController::class);
            Route::resource('receipts', \App\Http\Controllers\Admin\Inventory\StockReceiptController::class)
    ->only(['index', 'create', 'store', 'show']);
Route::get('movements', [\App\Http\Controllers\Admin\Inventory\StockMovementController::class, 'index'])
    ->name('movements.index');
        });
Route::get('/orders', [OrderController::class, 'adminIndex'])->name('orders.index');
Route::get('/orders/{id}/edit', [OrderController::class, 'edit'])->name('orders.edit');
Route::put('/orders/{id}', [OrderController::class, 'update'])->name('orders.update');
Route::delete('/orders/{id}', [OrderController::class, 'destroy'])->name('orders.destroy');
        // Quản lý đặt bàn & đơn hàng
        Route::get('/reservations', [ReservationController::class, 'adminIndex'])->name('reservations.index');
        // Khu vực "ĐƠN CHỜ XÁC NHẬN CỌC": làm mới danh sách + ghi nhận "chưa tìm thấy giao dịch"
        Route::get('/reservations/pending-deposits', [ReservationController::class, 'pendingDeposits'])->name('reservations.pendingDeposits');
        Route::post('/reservations/{id}/deposit-not-found', [ReservationController::class, 'markDepositNotFound'])->name('reservations.markDepositNotFound');
        Route::post('/reservations/{id}/cancel-unreceived-deposit', [ReservationController::class, 'cancelUnreceivedDeposit'])->name('reservations.cancelUnreceivedDeposit');
        Route::post('/reservations/{id}/update-status', [ReservationController::class, 'updateStatus'])->name('reservations.updateStatus');
        Route::post('/reservations/{id}/cancel', [ReservationController::class, 'staffCancel'])->name('reservations.cancel');
        Route::post('/reservations/{id}/no-show', [ReservationController::class, 'markNoShow'])->name('reservations.noShow');
        Route::post('/reservations/{id}/review-cancellation', [ReservationController::class, 'reviewCancellation',])->name('reservations.reviewCancellation');
Route::post(
    '/reservations/{id}/confirm-refund',
    [ReservationController::class, 'confirmRefund']
)->name('reservations.confirmRefund');
        Route::post('/reservations/{id}/pay', [ReservationController::class, 'pay'])->name('reservations.pay');
        Route::post('/reservations/{id}/promotion', [ReservationPromotionController::class, 'staffApply'])->name('reservations.promotion.apply');
        Route::delete('/reservations/{id}/promotion', [ReservationPromotionController::class, 'staffRemove'])->name('reservations.promotion.remove');
        Route::get('/orders/{id}', [OrderController::class, 'show'])->name('orders.show');
    });

    // =========================================================
    // B. HỆ THỐNG STAFF — role_id = 3
    //    Admin cũng được vào nhờ logic trong CheckRole
    // =========================================================
   Route::middleware('role:staff')->prefix('staff')->name('staff.')->group(function () {
    Route::get('/reservations/{id}/payment-status', [ReservationController::class, 'paymentStatus'])
    ->name('reservations.paymentStatus');
Route::post('/reservations/{id}/simulate-transfer', [ReservationController::class, 'simulateTransfer'])
    ->name('reservations.simulateTransfer');
Route::post(
    '/reservations/{id}/review-cancellation',
    [ReservationController::class, 'reviewCancellation']
)->name('reservations.reviewCancellation');
    // 🟢 Tuyến đường xem lịch (Không bị chặn)
    Route::get('/schedule', [\App\Http\Controllers\StaffDashboardController::class, 'schedule'])->name('schedule');

    // 🔴 Nhóm nghiệp vụ vận hành bàn ăn, order, hóa đơn (Bị ràng buộc bởi check.shift)
    Route::middleware('check.shift')->group(function () {

        Route::get('/dashboard', [\App\Http\Controllers\StaffDashboardController::class, 'index'])->name('dashboard');

        // Bàn ăn
        Route::get('/tables', [TableController::class, 'index'])->name('tables.index');
        Route::post('/tables', [AdminTableController::class, 'store'])->name('tables.store');
        Route::get('/tables/create', [AdminTableController::class, 'create'])->name('tables.create');
        Route::get('/tables/{table}/edit', [TableController::class, 'edit'])->name('tables.edit');
        Route::put('/tables/{table}', [TableController::class, 'update'])->name('tables.update');

        // Đặt bàn & Order
        Route::get('/reservations', [ReservationController::class, 'adminIndex'])->name('reservations.index');
        // Khu vực "ĐƠN CHỜ XÁC NHẬN CỌC": làm mới danh sách + ghi nhận "chưa tìm thấy giao dịch"
        Route::get('/reservations/pending-deposits', [ReservationController::class, 'pendingDeposits'])->name('reservations.pendingDeposits');
        Route::post('/reservations/{id}/deposit-not-found', [ReservationController::class, 'markDepositNotFound'])->name('reservations.markDepositNotFound');
        Route::post('/reservations/{id}/cancel-unreceived-deposit', [ReservationController::class, 'cancelUnreceivedDeposit'])->name('reservations.cancelUnreceivedDeposit');
        Route::get('/reservations/create', [ReservationController::class, 'create'])->name('reservations.create');
        Route::post('/reservations/store', [ReservationController::class, 'staffStore'])->name('reservations.store');
        Route::post('/reservations/{id}/update-status', [ReservationController::class, 'updateStatus'])->name('reservations.updateStatus');
        Route::post('/reservations/{id}/cancel', [ReservationController::class, 'staffCancel'])->name('reservations.cancel');
        Route::post('/reservations/{id}/no-show', [ReservationController::class, 'markNoShow'])->name('reservations.noShow');
        Route::post('/reservations/{id}/confirm-refund', [ReservationController::class, 'confirmRefund'])->name('reservations.confirmRefund');
        Route::post('/reservations/{id}/pay', [ReservationController::class, 'pay'])->name('reservations.pay');
        Route::post('/reservations/{id}/promotion', [ReservationPromotionController::class, 'staffApply'])->name('reservations.promotion.apply');
        Route::delete('/reservations/{id}/promotion', [ReservationPromotionController::class, 'staffRemove'])->name('reservations.promotion.remove');
        Route::get('/reservations/{id}/checkout', [ReservationController::class, 'checkout'])->name('reservations.checkout');
        Route::get('/reservations/{id}/edit-items', [StaffOrderController::class, 'editItems'])->name('reservations.edit_items');
        Route::post('/reservations/{id}/update-items', [StaffOrderController::class, 'update'])->name('reservations.update_items');

        // Order gửi bếp
        Route::controller(StaffOrderController::class)->name('order.')->group(function () {
            Route::get('/reservations/{id}/order/create', 'create')->name('create');
            Route::post('/reservations/{id}/order/store', 'store')->name('store');
            Route::post('/reservations/{id}/order/send-kitchen', 'sendToKitchen')->name('sendToKitchen');
            Route::post('/reservations/{id}/order/update', 'update')->name('update');
        });

        // Hóa đơn
        Route::get('/bills', [AdminBillController::class, 'index'])->name('bills.index');
        Route::get('/bills/{id}', [AdminBillController::class, 'show'])->name('bills.show');
    });
});

    // =========================================================
    // C. HỆ THỐNG CHEF (Đầu bếp) — role_id = 4
    //    Chỉ xem đơn bếp, cập nhật trạng thái từng món
    // =========================================================
Route::middleware('role:chef')->prefix('chef')->name('chef.')->group(function () {

    // 🟢 Route xem lịch làm việc cá nhân (Không bị bọc check.shift)
    Route::get('/schedule', [\App\Http\Controllers\OrderController::class, 'chefSchedule'])->name('schedule');

    // 🔴 Nhóm thao tác bếp (Bắt buộc đúng ca trực mới được vào)
    Route::middleware('check.shift')->group(function () {
        Route::get('/dashboard', [OrderController::class, 'chefIndex'])->name('index');

        // Bắt đầu / hoàn thành toàn bộ đơn
        Route::post('/order/{id}/start', [OrderController::class, 'startOrder'])->name('order.start');
        Route::post('/order/{id}/finish', [OrderController::class, 'finishOrder'])->name('order.finish');

        // Cập nhật trạng thái từng món
        // Cập nhật trạng thái đúng MỘT lần gọi món (dòng reservation_items).
        // PHẢI đứng TRƯỚC route theo menu_id bên dưới vì hai đường dẫn cùng dạng ("line" sẽ bị hiểu là reservationId).
        Route::post('/item/line/{item}/status', [OrderController::class, 'updateLineStatus'])->name('item.line_status');

        // Route cũ theo menu_id (giữ để tương thích)
        Route::post('/item/{reservationId}/{menuId}/status', [OrderController::class, 'updateItemStatus'])->name('item.status');
    });

});

});

// Chatbot: công khai nhưng giới hạn tần suất (CSRF vẫn được bật, JS đã gửi X-CSRF-TOKEN)
Route::post('/chatbot/ask', [ChatbotController::class, 'ask'])
    ->middleware('throttle:15,1')
    ->name('chatbot.ask');
     Route::get('/news', [NewsController::class, 'index'])->name('news.index');
   Route::get('/news/{slug}', [NewsController::class, 'show'])->name('news.show');
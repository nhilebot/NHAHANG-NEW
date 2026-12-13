<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    // [bảng, cột, bảng cha, ON DELETE]
    private array $foreignKeys = [
        ['carts', 'menu_id', 'menus', 'CASCADE'],
        ['reservations', 'table_id', 'tables', 'SET NULL'],
        ['reservations', 'cancellation_reviewed_by', 'users', 'SET NULL'],
        ['orders', 'reservation_id', 'reservations', 'SET NULL'],
        ['order_items', 'menu_id', 'menus', 'SET NULL'],
    ];

    public function up(): void
    {
        // 1. Cho phép đặt bàn không cần tài khoản (form trang chủ).
        DB::statement('ALTER TABLE reservations MODIFY user_id BIGINT UNSIGNED NULL');
        // Cùng kiểu với tables.id thì mới tạo được khóa ngoại.
        DB::statement('ALTER TABLE reservations MODIFY table_id BIGINT UNSIGNED NULL');

        // 2. Dọn tham chiếu mồ côi rồi thêm khóa ngoại.
        foreach ($this->foreignKeys as [$table, $column, $parent, $onDelete]) {
            $orphan = "{$column} IS NOT NULL AND {$column} NOT IN (SELECT id FROM `{$parent}`)";

            DB::statement($onDelete === 'CASCADE'
                ? "DELETE FROM `{$table}` WHERE {$orphan}"
                : "UPDATE `{$table}` SET {$column} = NULL WHERE {$orphan}");

            if (! $this->hasForeignKey($table, $column)) {
                DB::statement("ALTER TABLE `{$table}` ADD CONSTRAINT `{$table}_{$column}_foreign`
                    FOREIGN KEY (`{$column}`) REFERENCES `{$parent}` (`id`) ON DELETE {$onDelete}");
            }
        }

        // 3. Đồng bộ dữ liệu cũ.
        DB::statement('UPDATE users u JOIN roles r ON r.id = u.role_id SET u.role = r.name');
        DB::statement("UPDATE menus SET category = CASE category_id
            WHEN 1 THEN 'seafood' WHEN 2 THEN 'special' WHEN 3 THEN 'salad'
            WHEN 4 THEN 'dessert' WHEN 5 THEN 'drink' WHEN 6 THEN 'vietnamese' END
            WHERE category IS NULL OR category = ''");
    }

    public function down(): void
    {
        // Chỉ gỡ khóa ngoại; giữ user_id nullable để không mất đơn của khách vãng lai.
        foreach ($this->foreignKeys as [$table, $column]) {
            if ($this->hasForeignKey($table, $column)) {
                DB::statement("ALTER TABLE `{$table}` DROP FOREIGN KEY `{$table}_{$column}_foreign`");
            }
        }
    }

    private function hasForeignKey(string $table, string $column): bool
    {
        return (bool) DB::selectOne(
            'SELECT 1 AS x FROM information_schema.KEY_COLUMN_USAGE
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?
               AND REFERENCED_TABLE_NAME IS NOT NULL',
            [$table, $column]
        );
    }
};

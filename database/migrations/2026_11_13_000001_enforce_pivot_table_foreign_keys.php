<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() !== 'mysql') {
            return;
        }

        // MyISAM trước đây cho phép tồn tại dòng phân công/cảnh báo mà bản ghi
        // cha đã bị xóa. Những dòng này không còn đại diện cho nghiệp vụ hợp lệ.
        DB::statement(<<<'SQL'
            DELETE n
            FROM `nhan_vien_vung_trong` AS n
            LEFT JOIN `tai_khoan_he_thong` AS t
                ON t.`tai_khoan_id` = n.`tai_khoan_id`
            LEFT JOIN `vung_trong` AS v
                ON v.`vung_trong_id` = n.`vung_trong_id`
            WHERE t.`tai_khoan_id` IS NULL OR v.`vung_trong_id` IS NULL
        SQL);

        DB::statement(<<<'SQL'
            DELETE c
            FROM `canh_bao_sscc` AS c
            LEFT JOIN `canh_bao_chuoi_lanh` AS a
                ON a.`canh_bao_id` = c.`canh_bao_id`
            LEFT JOIN `don_vi_dong_goi_sscc` AS s
                ON s.`sscc_id` = c.`sscc_id`
            WHERE a.`canh_bao_id` IS NULL OR s.`sscc_id` IS NULL
        SQL);

        $this->assertNoOrphans(
            'nhan_vien_vung_trong',
            'tai_khoan_id',
            'tai_khoan_he_thong',
            'tai_khoan_id'
        );
        $this->assertNoOrphans(
            'nhan_vien_vung_trong',
            'vung_trong_id',
            'vung_trong',
            'vung_trong_id'
        );
        $this->assertNoOrphans(
            'canh_bao_sscc',
            'canh_bao_id',
            'canh_bao_chuoi_lanh',
            'canh_bao_id'
        );
        $this->assertNoOrphans(
            'canh_bao_sscc',
            'sscc_id',
            'don_vi_dong_goi_sscc',
            'sscc_id'
        );

        // MyISAM chỉ lưu chỉ mục, không thực thi khóa ngoại.
        DB::statement('ALTER TABLE `nhan_vien_vung_trong` ENGINE = InnoDB');
        DB::statement('ALTER TABLE `canh_bao_sscc` ENGINE = InnoDB');

        $this->addForeignKeyIfMissing(
            'nhan_vien_vung_trong',
            'nhan_vien_vung_trong_tai_khoan_id_foreign',
            'tai_khoan_id',
            'tai_khoan_he_thong',
            'tai_khoan_id',
            'CASCADE'
        );
        $this->addForeignKeyIfMissing(
            'nhan_vien_vung_trong',
            'nhan_vien_vung_trong_vung_trong_id_foreign',
            'vung_trong_id',
            'vung_trong',
            'vung_trong_id',
            'CASCADE'
        );
        $this->addForeignKeyIfMissing(
            'canh_bao_sscc',
            'canh_bao_sscc_canh_bao_id_foreign',
            'canh_bao_id',
            'canh_bao_chuoi_lanh',
            'canh_bao_id',
            'CASCADE'
        );
        $this->addForeignKeyIfMissing(
            'canh_bao_sscc',
            'canh_bao_sscc_sscc_id_foreign',
            'sscc_id',
            'don_vi_dong_goi_sscc',
            'sscc_id',
            'RESTRICT'
        );
    }

    public function down(): void
    {
        if (DB::getDriverName() !== 'mysql') {
            return;
        }

        $this->dropForeignKeyIfPresent('canh_bao_sscc', 'canh_bao_sscc_sscc_id_foreign');
        $this->dropForeignKeyIfPresent('canh_bao_sscc', 'canh_bao_sscc_canh_bao_id_foreign');
        $this->dropForeignKeyIfPresent('nhan_vien_vung_trong', 'nhan_vien_vung_trong_vung_trong_id_foreign');
        $this->dropForeignKeyIfPresent('nhan_vien_vung_trong', 'nhan_vien_vung_trong_tai_khoan_id_foreign');
    }

    private function assertNoOrphans(
        string $childTable,
        string $childColumn,
        string $parentTable,
        string $parentColumn
    ): void {
        if (!Schema::hasTable($childTable) || !Schema::hasTable($parentTable)) {
            throw new \RuntimeException("Không tìm thấy bảng {$childTable} hoặc {$parentTable}.");
        }

        $orphanCount = DB::table("{$childTable} as c")
            ->leftJoin("{$parentTable} as p", "c.{$childColumn}", '=', "p.{$parentColumn}")
            ->whereNotNull("c.{$childColumn}")
            ->whereNull("p.{$parentColumn}")
            ->count();

        if ($orphanCount > 0) {
            throw new \RuntimeException(
                "Không thể tạo FK {$childTable}.{$childColumn}: có {$orphanCount} bản ghi không tìm thấy bảng cha."
            );
        }
    }

    private function addForeignKeyIfMissing(
        string $table,
        string $constraint,
        string $column,
        string $parentTable,
        string $parentColumn,
        string $onDelete
    ): void {
        if ($this->foreignKeyExists($table, $constraint)) {
            return;
        }

        DB::statement(
            "ALTER TABLE `{$table}` ADD CONSTRAINT `{$constraint}` " .
            "FOREIGN KEY (`{$column}`) REFERENCES `{$parentTable}` (`{$parentColumn}`) " .
            "ON DELETE {$onDelete}"
        );
    }

    private function dropForeignKeyIfPresent(string $table, string $constraint): void
    {
        if ($this->foreignKeyExists($table, $constraint)) {
            DB::statement("ALTER TABLE `{$table}` DROP FOREIGN KEY `{$constraint}`");
        }
    }

    private function foreignKeyExists(string $table, string $constraint): bool
    {
        return DB::table('information_schema.TABLE_CONSTRAINTS')
            ->where('CONSTRAINT_SCHEMA', DB::getDatabaseName())
            ->where('TABLE_NAME', $table)
            ->where('CONSTRAINT_NAME', $constraint)
            ->where('CONSTRAINT_TYPE', 'FOREIGN KEY')
            ->exists();
    }
};

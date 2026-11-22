<?php

namespace App\Services;

use App\Models\TaiKhoanHeThong;
use Illuminate\Database\Eloquent\Builder;

class WarehouseAccessService
{
    public static function ids(TaiKhoanHeThong $user): array
    {
        return $user->khoLanh()->pluck('kho_lanh.kho_lanh_id')->map(fn ($id) => (int) $id)->all();
    }

    public static function checkFilter(mixed $id, array $ids): void
    {
        if ($id !== null && $id !== '') {
            abort_unless(ctype_digit((string) $id) && in_array((int) $id, $ids, true), 403, 'Kho lạnh không thuộc phạm vi phụ trách của bạn.');
        }
    }

    public static function alerts(Builder $query, array $ids): Builder
    {
        return $query->where(function (Builder $scope) use ($ids) {
            $scope->whereHas('thietBi', fn (Builder $sensor) => $sensor->whereIn('kho_lanh_id', $ids))
                ->orWhere(function (Builder $vehicle) use ($ids) {
                    $vehicle->whereHas('thietBi', fn (Builder $sensor) => $sensor->whereNotNull('phuong_tien_id'))
                        ->whereExists(function ($movement) use ($ids) {
                            $movement->selectRaw('1')->from('bien_dong_kho as b')
                                ->join('phieu_giao_hang as p', 'p.phieu_giao_hang_id', '=', 'b.phieu_giao_hang_id')
                                ->whereColumn('p.chuyen_id', 'canh_bao_chuoi_lanh.chuyen_id')
                                ->whereIn('b.kho_lanh_id', $ids);
                        });
                });
        });
    }
}

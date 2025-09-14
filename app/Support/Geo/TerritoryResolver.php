<?php

namespace App\Support\Geo;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Cache;

class TerritoryResolver
{
    /**
     * رجّع state_id و country_id بناءً على city_id.
     * بيرجع null لو المدينة مش موجودة.
     */
    public static function byCityId(int $cityId): ?array
    {
        return Cache::remember("geo:city:$cityId:territory", now()->addHour(), function () use ($cityId) {
            $row = DB::table('cities as c')
                ->leftJoin('states as s', 's.id', '=', 'c.state_id')
                ->selectRaw('c.state_id, COALESCE(c.country_id, s.country_id) AS country_id')
                ->where('c.id', $cityId)
                ->first();

            if (!$row) {
                return null;
            }

            return [
                'state_id'   => $row->state_id,   // ممكن تكون null لو المدينة مش مربوطة بمحافظة
                'country_id' => $row->country_id, // لازم تكون قيمة صحيحة لو البيانات مظبوطة
            ];
        });
    }

    /**
     * نفس السابقة لكن ترمي 422 لو المدينة غير موجودة.
     */
    public static function byCityIdOrFail(int $cityId): array
    {
        $territory = self::byCityId($cityId);

        if (!$territory) {
            abort(422, __('organizations.validation.city_not_found'));
        }

        return $territory;
    }

    /**
     * هيلبر سريع لتهيئة حقول الفرع:
     * يدخل payload فيه city_id (وممكن is_active.. الخ)
     * ويضيف state_id و country_id تلقائياً.
     */
    public static function hydrateBranch(array $payload): array
    {
        if (empty($payload['city_id'])) {
            return $payload;
        }

        $t = self::byCityIdOrFail((int)$payload['city_id']);

        $payload['state_id']   = $t['state_id'] ?? null;
        $payload['country_id'] = $t['country_id'] ?? null;

        return $payload;
    }
}

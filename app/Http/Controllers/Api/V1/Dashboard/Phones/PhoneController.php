<?php

namespace App\Http\Controllers\Api\V1\Dashboard\Phones;

use App\Http\Controllers\Controller;
use App\Http\Requests\V1\Phone\StorePhoneRequest;
use App\Models\Branch;
use App\Models\Phone;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Database\Eloquent\Model;
use App\Services\V1\Contracts\PhoneServiceInterface;

class PhoneController extends Controller
{
    public function __construct(
        protected PhoneServiceInterface $phones
    ) {}

    public function index(string $type, int $owner): JsonResponse
    {
        $model = $this->resolveOwner($type, $owner);
        return response()->json([
            'data' => $model->phones()->latest()->get()
        ]);
    }

    /**
     * إضافة رقم/أرقام لمالك محدد (branch/customer/employee ...)
     * يدعم:
     *  - is_array=false + حقول مسطحة (number, country_code, ...)
     *  - is_array=true  + phones[] من عناصر متعددة
     */
    public function store(StorePhoneRequest $request, string $type, int $id): JsonResponse
    {
        $owner = $this->resolveOwner($type, $id);

        $created = [];
        foreach ($request->validatedPhones() as $row) {
            $created[] = $this->phones->add($owner, $row);
        }

        return response()->json([
            'message' => 'created',
            'data'    => collect($created)->map->fresh(),
        ], 201);
    }

    /**
     * تحديث رقم معيّن لنفس المالك
     * يمكنك إرسال أي subset من الحقول: number, country_code, type, is_primary
     */
    public function update(Request $request, string $type, int $id, Phone $phone): JsonResponse
    {
        $owner = $this->resolveOwner($type, $id);
        abort_unless(
            $phone->phoneable_type === $owner::class && (int) $phone->phoneable_id === (int) $owner->id,
            403
        );

        $data = $request->validate([
            'number'       => ['sometimes','string','max:32'],
            'country_code' => ['sometimes','nullable','string','max:5'],
            'type'         => ['sometimes','nullable','in:mobile,landline,whatsapp,fax,other'],
            'is_primary'   => ['sometimes','boolean'],
        ]);

        $updated = $this->phones->update($phone, $data);

        return response()->json([
            'message' => 'updated',
            'data'    => $updated,
        ]);
    }

    /**
     * تعيين رقم كأساسي لنفس المالك
     */
    public function setPrimary(Request $request, string $type, int $id, Phone $phone): JsonResponse
    {
        $owner = $this->resolveOwner($type, $id);
        abort_unless(
            $phone->phoneable_type === $owner::class && (int) $phone->phoneable_id === (int) $owner->id,
            403
        );

        $updated = $this->phones->setPrimary($phone);

        return response()->json([
            'message' => 'primary set',
            'data'    => $updated,
        ]);
    }

    /**
     * حذف رقم لنفس المالك
     */
    public function destroy(string $type, int $id, Phone $phone): JsonResponse
    {
        $owner = $this->resolveOwner($type, $id);
        abort_unless(
            $phone->phoneable_type === $owner::class && (int) $phone->phoneable_id === (int) $owner->id,
            403
        );

        $this->phones->delete($phone);

        return response()->json(['message' => 'deleted']);
    }

    /**
     * Helper: تحديد المالك من النوع والمعرّف
     * عدّل الماب هنا لو عندك موديلات إضافية (customers, employees, suppliers...)
     */
    private function resolveOwner(string $type, int $id): Model
    {
        $map = config('phones.owners');

        abort_unless(isset($map[$type]), 404, 'Unsupported owner type.');
        /** @var Model $owner */
        $owner = $map[$type]::findOrFail($id);

        return $owner;
    }
}

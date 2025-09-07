<?php

// app/Services/PhoneService.php
namespace App\Services\V1\Phone;

use App\Models\Phone;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use App\Services\V1\Contracts\PhoneServiceInterface;

class PhoneService implements PhoneServiceInterface
{
    public function __construct(
        protected ?PhoneNormalizer $normalizer = null, // اختياري لو عامل Normalizer
    ) {}

    public function add(Model $phoneable, array $data): Phone
    {
        $payload = $this->prepare($data);

        return DB::transaction(function () use ($phoneable, $payload) {
            if (!empty($payload['is_primary'])) {
                $phoneable->phones()->update(['is_primary' => false]);
            }
            /** @var Phone $phone */
            $phone = $phoneable->phones()->create($payload);

            // لو ده أول رقم ومافيش is_primary متبعتتش، خلّيه أساسي
            if (!$payload['is_primary'] && !$phoneable->phones()->where('is_primary', true)->exists()) {
                $phone->update(['is_primary' => true]);
            }

            return $phone->fresh();
        });
    }

    public function update(Phone $phone, array $data): Phone
    {
        $payload = $this->prepare($data, false);

        return DB::transaction(function () use ($phone, $payload) {
            if (array_key_exists('is_primary', $payload) && $payload['is_primary']) {
                $phone->phoneable->phones()->where('id', '!=', $phone->id)->update(['is_primary' => false]);
            }
            $phone->update($payload);
            return $phone->fresh();
        });
    }

    public function delete(Phone $phone): void
    {
        DB::transaction(function () use ($phone) {
            $owner = $phone->phoneable;
            $wasPrimary = (bool) $phone->is_primary;
            $phone->delete();

            // لو مسحت الأساسي، عيّن أقرب رقم آخر كأساسي (لو موجود)
            if ($wasPrimary) {
                $owner?->phones()->first()?->update(['is_primary' => true]);
            }
        });
    }

    public function setPrimary(Phone $phone): Phone
    {
        return DB::transaction(function () use ($phone) {
            $owner = $phone->phoneable;
            $owner->phones()->update(['is_primary' => false]);
            $phone->update(['is_primary' => true]);
            return $phone->fresh();
        });
    }

    public function addMany(Model $phoneable, array $phones): void
    {
        DB::transaction(function () use ($phoneable, $phones) {
            $hasPrimary = false;
            foreach ($phones as $data) {
                $payload = $this->prepare($data);
                if ($payload['is_primary'] ?? false) {
                    $hasPrimary = true;
                }
                $phoneable->phones()->create($payload);
            }
            // لو ولا واحد كان أساسي، خليه أول واحد
            if (!$hasPrimary) {
                $phoneable->phones()->orderBy('id')->first()?->update(['is_primary' => true]);
            }
        });
    }

    /** تجهيز البيانات + التطبيع إلى E.164 إن أمكن */
    protected function prepare(array $data, bool $isCreate = true): array
    {
        $payload = [
            'number'       => $data['number']       ?? null,
            'country_code' => $data['country_code'] ?? null,
            'type'         => in_array($data['type'] ?? 'mobile', config('phones.types'))
                ? $data['type']
                : 'mobile',
            'is_primary'   => (bool)($data['is_primary'] ?? false),
        ];

        $payload['e164'] = !empty($payload['number']) && $this->normalizer
            ? $this->normalizer->toE164($payload['number'], $payload['country_code'])
            : ($data['e164'] ?? null);

        return $payload;
    }
}

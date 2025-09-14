<?php

namespace App\Services\V1\Customers;

use App\Events\Api\Customer\CustomerCreate;
use App\Http\Requests\V1\Phone\StorePhoneRequest;
use App\Models\Customer;
use App\Services\V1\Contracts\CustomerServiceInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

class CustomerService implements CustomerServiceInterface
{
    public function add(array $data): Customer
    {
        $password = Str::random(8);
        $payload = $this->prepare($data,bcrypt($password));

        return DB::transaction(function () use ( $payload,$password,) {
            $customer = Customer::query()->create($payload);
            // --- الهواتف: نسمح بـ phone (واحد) أو phones[] (متعدد) أو حقول مسطّحة ---
            $phonesPayload = $this->extractPhonesPayload($request);

            if (!empty($phonesPayload)) {
                // استخدم قواعد StorePhoneRequest (ديناميكيًا) ثم PhoneService
                // لو payload مصفوفة عناصر: هنلف عليها ونضيفها واحدة واحدة
                foreach ($phonesPayload as $row) {
                    // validate عنصر واحد بقواعد StorePhoneRequest
                    $rules = (new StorePhoneRequest)->rules();
                    // هنستخدم نفس القواعد لكن على مستوى عنصر فردي
                    $singleRules = [
                        'number'       => $rules['number'],
                        'country_code' => $rules['country_code'],
                        'type'         => $rules['type'],
                        'is_primary'   => $rules['is_primary'],
                    ];
                    $validated = Validator::make($row, $singleRules)->validate();

                    // PhoneService سيطبّع e164 ويضبط is_primary ويستعمل config('phones.types') / default_country
                    $phones->add($branch, $validated);
                }
            } else {
                // لو مفيش أرقام مبعوتة، ولا حاجة
            }
            try {
                event(new CustomerCreate($customer,$password));
            }catch (\Throwable $e){
                report($e);
                Log::error('can\'t fire event CustomerCreated',['error' => $e]);
            }
        });
    }

    public function update(Customer $customer, array $data): Customer
    {

    }

    public function delete(Customer $customer): void
    {

    }

    protected function prepare(array $data, $password = null ,bool $IsActive = true): array
    {
        $payload = [
            'name'              => $data['name'] ?? null,
            'organization_id'   => $data['organization_id'] ?? null,
            'email'             => $data['email'] ?? null,
            'password'          => $password,
            'type'              => $data['type'] ?? null,
            'is_active'         => $IsActive,
        ];

        return $payload;
    }
}
<?php

namespace App\Services\V1\Contracts;

use Illuminate\Database\Eloquent\Model;
use App\Models\Phone;
interface PhoneServiceInterface
{
    public function add(Model $phoneable, array $data): Phone;

    public function update(Phone $phone, array $data): Phone;

    public function delete(Phone $phone): void;

    public function setPrimary(Phone $phone): Phone;

    public function addMany(Model $phoneable, array $phones): void;
}
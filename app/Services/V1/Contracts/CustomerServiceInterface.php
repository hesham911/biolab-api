<?php

namespace App\Services\V1\Contracts;

use Illuminate\Database\Eloquent\Model;
use App\Models\Customer;
interface CustomerServiceInterface
{
    public function add(array $data): Customer;

    public function update(Customer $customer, array $data): Customer;

    public function delete(Customer $customer): void;
}
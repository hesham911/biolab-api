<?php

namespace App\Services\LegacyImport\Writers;

use App\Models\Customer;
use App\Models\Employee;
use App\Models\Branch;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class AccountWriter
{
    /**
     * Create customer accounts (owner + employees) from legacy customer row
     * 
     * @param array $legacyRow - row from legacy customers table
     * @param int $organizationId - new organization ID
     * @param int $headBranchId - head branch ID to attach customers to
     * @param array|null $areaMap - optional area mapping for phone metadata
     * @return array ['credentials' => [...], 'customer_ids' => [...]]
     */
    public function createCustomerAccounts(array $legacyRow, int $organizationId, int $headBranchId, ?array $areaMap = null): array
    {
        $credentials = [];
        $customerIds = [];

        // 1. Create owner account
        $ownerData = $this->buildOwnerData($legacyRow, $organizationId);
        $ownerCustomer = Customer::create([
            'organization_id' => $organizationId,
            'is_active' => true,
            'legacy_cstm_id' => (int)$legacyRow['cstm_id'], // Save legacy customer ID
        ]);
        $customerIds[] = $ownerCustomer->id;

        // Create employee auth record for owner
        $ownerEmployee = Employee::create([
            'name' => $ownerData['name'],
            'email' => $ownerData['email'],
            'username' => $ownerData['username'] ?? $ownerData['email'],
            'password' => Hash::make($ownerData['password']),
            'employable_type' => Customer::class,
            'employable_id' => $ownerCustomer->id,
            'type' => 'customer',
            'is_active' => true,
        ]);

        // Attach phones to owner customer
        $this->attachPhones($ownerCustomer, $ownerData['phones']);

        // Link to branch
        $ownerCustomer->branches()->attach($headBranchId);

        $credentials[] = [
            'legacy_cstm_id' => $legacyRow['cstm_id'],
            'new_customer_id' => $ownerCustomer->id,
            'employee_id' => $ownerEmployee->id,
            'email' => $ownerData['email'],
            'password' => $ownerData['password'],
            'role' => 'owner',
            'name' => $ownerData['name'],
        ];

        // 2. Create employee accounts for Person1, Person2, Person3
        for ($i = 1; $i <= 3; $i++) {
            $personData = $this->buildPersonData($legacyRow, $i, $organizationId);
            if (!$personData) {
                continue; // Skip if person data is empty
            }

            $personCustomer = Customer::create([
                'organization_id' => $organizationId,
                'is_active' => true,
                'legacy_cstm_id' => (int)$legacyRow['cstm_id'], // Save legacy customer ID
            ]);
            $customerIds[] = $personCustomer->id;

            $personEmployee = Employee::create([
                'name' => $personData['name'],
                'email' => $personData['email'],
                'username' => $personData['username'] ?? $personData['email'],
                'password' => Hash::make($personData['password']),
                'employable_type' => Customer::class,
                'employable_id' => $personCustomer->id,
                'type' => 'customer',
                'is_active' => true,
            ]);

            $this->attachPhones($personCustomer, $personData['phones']);
            $personCustomer->branches()->attach($headBranchId);

            $credentials[] = [
                'legacy_cstm_id' => $legacyRow['cstm_id'],
                'new_customer_id' => $personCustomer->id,
                'employee_id' => $personEmployee->id,
                'email' => $personData['email'],
                'password' => $personData['password'],
                'role' => "person{$i}",
                'name' => $personData['name'],
            ];
        }

        return [
            'credentials' => $credentials,
            'customer_ids' => $customerIds,
        ];
    }

    /**
     * Build owner account data from legacy row
     */
    protected function buildOwnerData(array $row, int $orgId): array
    {
        $domain = config('legacy_import.email_domain', 'biolab.local');
        $passwordLength = config('legacy_import.password_length', 12);
        
        $name = trim($row['cstm_manager'] ?? '') ?: trim($row['cstm_name'] ?? 'Owner');
        $email = "legacy+owner-{$row['cstm_id']}@{$domain}";
        $password = $this->generatePassword($passwordLength);

        $phones = $this->extractPhones([
            $row['cstm_phone'] ?? null,
            $row['cstm_phone2'] ?? null,
            $row['cstm_phone3'] ?? null,
            $row['cstm_telephone'] ?? null,
        ]);

        return [
            'name' => $name,
            'email' => $email,
            'username' => $email,
            'password' => $password,
            'phones' => $phones,
        ];
    }

    /**
     * Build person (employee) data from legacy row
     */
    protected function buildPersonData(array $row, int $personNum, int $orgId): ?array
    {
        $nameKey = "cstmPerson{$personNum}";
        $phone1Key = "cstmPhone1Person{$personNum}";
        $phone2Key = "cstmPhone2Person{$personNum}";

        $name = trim($row[$nameKey] ?? '');
        if (empty($name)) {
            return null; // Skip if no name
        }

        $domain = config('legacy_import.email_domain', 'biolab.local');
        $passwordLength = config('legacy_import.password_length', 12);

        $email = "legacy+p{$personNum}-{$row['cstm_id']}@{$domain}";
        $password = $this->generatePassword($passwordLength);

        $phones = $this->extractPhones([
            $row[$phone1Key] ?? null,
            $row[$phone2Key] ?? null,
        ]);

        return [
            'name' => $name,
            'email' => $email,
            'username' => $email,
            'password' => $password,
            'phones' => $phones,
        ];
    }

    /**
     * Extract and clean phone numbers
     */
    protected function extractPhones(array $rawPhones): array
    {
        $phones = [];
        $countryCode = config('legacy_import.default_country_code', '+20');

        foreach ($rawPhones as $phone) {
            $cleaned = $this->cleanPhone($phone);
            if ($cleaned) {
                $phones[] = [
                    'number' => $cleaned,
                    'country_code' => $countryCode,
                    'type' => 'mobile',
                ];
            }
        }

        return $phones;
    }

    /**
     * Clean phone number
     */
    protected function cleanPhone(?string $phone): ?string
    {
        if (empty($phone)) {
            return null;
        }

        // Remove whitespace and common separators
        $cleaned = preg_replace('/[\s\-\(\)\.]+/', '', $phone);
        
        // Remove leading zeros or + signs
        $cleaned = ltrim($cleaned, '+0');

        return strlen($cleaned) >= 9 ? $cleaned : null;
    }

    /**
     * Attach phones to a customer using HasPhones trait
     */
    protected function attachPhones(Customer $customer, array $phones): void
    {
        foreach ($phones as $idx => $phoneData) {
            $phone = $customer->phones()->create([
                'number' => $phoneData['number'],
                'country_code' => $phoneData['country_code'],
                'type' => $phoneData['type'],
                'is_primary' => $idx === 0, // First phone is primary
            ]);
        }
    }

    /**
     * Generate a random secure password
     */
    protected function generatePassword(int $length = 12): string
    {
        return Str::random($length);
    }
}


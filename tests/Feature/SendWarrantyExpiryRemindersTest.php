<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Employee;
use App\Models\Organization;
use App\Models\OrganizationType;
use App\Models\Product;
use App\Models\ProductSerial;
use App\Notifications\V1\Serials\WarrantyExpiryReminderNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class SendWarrantyExpiryRemindersTest extends TestCase
{
    use RefreshDatabase;

    private function createOrganization(): Organization
    {
        $type = OrganizationType::create([
            'name_en' => 'Client',
            'name_ar' => 'عميل',
            'code' => 'client',
            'is_active' => true,
        ]);

        return Organization::create([
            'name_en' => 'Test Org',
            'name_ar' => 'منظمة اختبار',
            'type_id' => $type->id,
            'role' => 'client',
            'is_active' => true,
        ]);
    }

    private function createProduct(): Product
    {
        return Product::create([
            'name_en' => 'Test Device',
            'name_ar' => 'جهاز اختبار',
            'description_en' => 'desc',
            'description_ar' => 'وصف',
            'price' => 1000,
            'is_active' => true,
        ]);
    }

    private function createCustomerWithEmail(Organization $organization, string $email): Customer
    {
        $customer = Customer::create(['organization_id' => $organization->id, 'is_active' => true]);
        Employee::create([
            'name' => 'Test Customer',
            'username' => fake()->unique()->userName(),
            'email' => $email,
            'password' => bcrypt('password'),
            'employable_type' => Customer::class,
            'employable_id' => $customer->id,
            'is_active' => true,
        ]);

        return $customer;
    }

    public function test_sends_reminder_to_customer_when_warranty_expires_in_30_days(): void
    {
        Notification::fake();

        $organization = $this->createOrganization();
        $customer = $this->createCustomerWithEmail($organization, 'customer@example.com');
        $product = $this->createProduct();

        ProductSerial::create([
            'product_id' => $product->id,
            'organization_id' => $organization->id,
            'serial_number' => 'SN-30D-001',
            'warranty_start_at' => now()->subYear(),
            'warranty_end_at' => now()->addDays(30),
        ]);

        $this->artisan('serials:send-warranty-reminders')->assertSuccessful();

        Notification::assertSentTo($customer, WarrantyExpiryReminderNotification::class, function ($notification) {
            return $notification->daysRemaining === 30;
        });
    }

    public function test_sends_reminder_to_customer_when_warranty_expires_in_1_day(): void
    {
        Notification::fake();

        $organization = $this->createOrganization();
        $customer = $this->createCustomerWithEmail($organization, 'customer@example.com');
        $product = $this->createProduct();

        ProductSerial::create([
            'product_id' => $product->id,
            'organization_id' => $organization->id,
            'serial_number' => 'SN-1D-001',
            'warranty_start_at' => now()->subYear(),
            'warranty_end_at' => now()->addDay(),
        ]);

        $this->artisan('serials:send-warranty-reminders')->assertSuccessful();

        Notification::assertSentTo($customer, WarrantyExpiryReminderNotification::class, function ($notification) {
            return $notification->daysRemaining === 1;
        });
    }

    public function test_does_not_send_reminder_for_already_expired_warranty(): void
    {
        Notification::fake();

        $organization = $this->createOrganization();
        $this->createCustomerWithEmail($organization, 'customer@example.com');
        $product = $this->createProduct();

        ProductSerial::create([
            'product_id' => $product->id,
            'organization_id' => $organization->id,
            'serial_number' => 'SN-EXP-001',
            'warranty_start_at' => now()->subYears(2),
            'warranty_end_at' => now()->subDay(),
        ]);

        $this->artisan('serials:send-warranty-reminders')->assertSuccessful();

        Notification::assertNothingSent();
    }

    public function test_does_not_send_reminder_to_customer_without_email(): void
    {
        Notification::fake();

        $organization = $this->createOrganization();
        Customer::create(['organization_id' => $organization->id, 'is_active' => true]);
        // No employee (no email) attached to this customer
        $product = $this->createProduct();

        ProductSerial::create([
            'product_id' => $product->id,
            'organization_id' => $organization->id,
            'serial_number' => 'SN-NOEMAIL-001',
            'warranty_start_at' => now()->subYear(),
            'warranty_end_at' => now()->addDays(30),
        ]);

        $this->artisan('serials:send-warranty-reminders')->assertSuccessful();

        Notification::assertNothingSent();
    }
}

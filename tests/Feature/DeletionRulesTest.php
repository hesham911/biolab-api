<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Customer;
use App\Models\OrganizationType;
use App\Models\ProductSerial;
use App\Models\ReceivedByOption;
use App\Models\SalesOrder;
use App\Models\Ticket;
use App\Models\TicketReportForm;
use App\Models\TicketVisit;
use App\Models\User;
use App\Services\V1\Delete\BranchDeletionService;
use App\Services\V1\Delete\CustomerDeletionService;
use App\Services\V1\Delete\OrganizationTypeDeletionService;
use App\Services\V1\Delete\ProductSerialDeletionService;
use App\Services\V1\Delete\ReceivedByOptionDeletionService;
use App\Services\V1\Delete\SalesOrderDeletionService;
use App\Services\V1\Delete\TicketDeletionService;
use App\Services\V1\Delete\UserDeletionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DeletionRulesTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_can_be_deleted_when_no_references(): void
    {
        $service = new UserDeletionService;
        $user = User::factory()->create();

        $this->assertTrue($service->canDelete($user));
    }

    public function test_user_cannot_be_deleted_when_has_references(): void
    {
        $service = new UserDeletionService;
        $user = User::factory()->create();
        $ticket = Ticket::factory()->create(['created_by_id' => $user->id]);

        $this->assertFalse($service->canDelete($user));
        $errors = $service->getDeletionErrors($user);
        $this->assertNotEmpty($errors);
    }

    public function test_customer_can_be_deleted_when_no_references(): void
    {
        $service = new CustomerDeletionService;
        $customer = Customer::factory()->create();

        $this->assertTrue($service->canDelete($customer));
    }

    public function test_customer_cannot_be_deleted_when_has_equipment(): void
    {
        $service = new CustomerDeletionService;
        $customer = Customer::factory()->create();
        ProductSerial::factory()->create(['organization_id' => $customer->organization_id]);

        $this->assertFalse($service->canDelete($customer));
    }

    public function test_product_serial_can_be_deleted_when_no_references(): void
    {
        $service = new ProductSerialDeletionService;
        $productSerial = ProductSerial::factory()->create(['organization_id' => null]);

        $this->assertTrue($service->canDelete($productSerial));
    }

    public function test_product_serial_cannot_be_deleted_when_linked_to_customer(): void
    {
        $service = new ProductSerialDeletionService;
        $customer = Customer::factory()->create();
        $productSerial = ProductSerial::factory()->create(['organization_id' => $customer->organization_id]);

        $this->assertFalse($service->canDelete($productSerial));
    }

    public function test_branch_can_be_deleted_when_no_references(): void
    {
        $service = new BranchDeletionService;
        $branch = Branch::factory()->create();

        $this->assertTrue($service->canDelete($branch));
    }

    public function test_ticket_can_be_deleted_when_no_report_and_no_engineer(): void
    {
        $service = new TicketDeletionService;
        $ticket = Ticket::factory()->create(['assigned_engineer_id' => null]);

        $this->assertTrue($service->canDelete($ticket));
    }

    public function test_ticket_cannot_be_deleted_when_has_report(): void
    {
        $service = new TicketDeletionService;
        $ticket = Ticket::factory()->create(['assigned_engineer_id' => null]);
        $visit = TicketVisit::factory()->create(['ticket_id' => $ticket->id]);
        TicketReportForm::factory()->create(['ticket_visit_id' => $visit->id]);

        $this->assertFalse($service->canDelete($ticket));
    }

    public function test_ticket_cannot_be_deleted_when_assigned_to_engineer(): void
    {
        $service = new TicketDeletionService;
        $engineer = \App\Models\Engineer::factory()->create();
        $ticket = Ticket::factory()->create(['assigned_engineer_id' => $engineer->id]);

        $this->assertFalse($service->canDelete($ticket));
    }

    public function test_sales_order_can_be_deleted(): void
    {
        $service = new SalesOrderDeletionService;
        $salesOrder = SalesOrder::factory()->create();

        $this->assertTrue($service->canDelete($salesOrder));
    }

    public function test_received_by_option_can_be_deleted_when_not_used(): void
    {
        $service = new ReceivedByOptionDeletionService;
        $option = ReceivedByOption::factory()->create();

        $this->assertTrue($service->canDelete($option));
    }

    public function test_received_by_option_cannot_be_deleted_when_used_in_report(): void
    {
        $service = new ReceivedByOptionDeletionService;
        $option = ReceivedByOption::factory()->create();
        $ticket = Ticket::factory()->create();
        $visit = TicketVisit::factory()->create(['ticket_id' => $ticket->id]);
        TicketReportForm::factory()->create([
            'ticket_visit_id' => $visit->id,
            'received_by' => [$option->id],
        ]);

        $this->assertFalse($service->canDelete($option));
    }

    public function test_organization_type_can_be_deleted_when_no_organizations(): void
    {
        $service = new OrganizationTypeDeletionService;
        $type = OrganizationType::factory()->create();

        $this->assertTrue($service->canDelete($type));
    }

    public function test_organization_type_cannot_be_deleted_when_has_organizations(): void
    {
        $service = new OrganizationTypeDeletionService;
        $type = OrganizationType::factory()->create();
        \App\Models\Organization::factory()->create(['type_id' => $type->id]);

        $this->assertFalse($service->canDelete($type));
    }
}

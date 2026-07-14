<?php

namespace Tests\Feature\Reports;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

/**
 * Old reports (visit-tickets, sales-orders) must treat the "customer" filter
 * as the client organization ID (the dashboard Customers page is
 * /dashboard/organizations) and display the organization name.
 */
class OldReportsCustomerFilterTest extends TestCase
{
    use BuildsReportGraph, RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        foreach (['report-show', 'report-show-sales', 'download-report'] as $permission) {
            Permission::create([
                'name' => $permission,
                'slug_en' => $permission,
                'slug_ar' => $permission,
                'guard_name' => 'api',
            ]);
        }

        $this->user = User::factory()->create(['is_active' => true]);
        $this->user->givePermissionTo(['report-show', 'report-show-sales', 'download-report']);

        $this->seedCategoryOptions();
    }

    public function test_old_visit_tickets_filters_and_displays_client_organization(): void
    {
        Sanctum::actingAs($this->user);

        $engineer = \App\Models\Engineer::factory()->create();
        $branch = $this->makeBranch('Aden');

        $farooq = $this->makeCustomer('Farooq Hospital');
        $farooqSerial = $this->makeSerial($farooq, 'SN-FAROOQ');
        $farooqTicket = $this->makeTicket($farooq, $farooqSerial, $branch);
        $this->makeVisit($farooqTicket, $engineer, '2026-07-01 09:00:00', '2026-07-01 10:00:00');

        $another = $this->makeCustomer('Another Hospital');
        $anotherSerial = $this->makeSerial($another, 'SN-ANOTHER');
        $anotherTicket = $this->makeTicket($another, $anotherSerial, $branch);
        $this->makeVisit($anotherTicket, $engineer, '2026-07-02 09:00:00', '2026-07-02 10:00:00');

        $response = $this->getJson(
            '/api/v1/dashboard/reports/old-reports/visit-tickets'
            .'?date_from=2000-01-01&date_to=2026-07-30&per_page=15&page=1'
            .'&customer_id='.$farooq->organization_id
        );
        $response->assertOk();

        $rows = collect($response->json('data.data'));
        $this->assertCount(1, $rows, 'Only Farooq Hospital rows should be returned');
        $this->assertSame('Farooq Hospital', $rows->first()['customer']['organization']);
        $this->assertSame('Farooq Hospital', $rows->first()['customer']['name']);
    }

    public function test_old_sales_orders_filters_by_client_organization(): void
    {
        Sanctum::actingAs($this->user);

        $branch = $this->makeBranch('Aden');

        $farooq = $this->makeCustomer('Farooq Hospital');
        $this->makeSalesOrder($farooq, $branch);

        $another = $this->makeCustomer('Another Hospital');
        $this->makeSalesOrder($another, $branch);

        $response = $this->getJson(
            '/api/v1/dashboard/reports/old-reports/sales-orders'
            .'?date_from=2000-01-01&date_to=2026-07-30&per_page=15&page=1'
            .'&organization_id='.$farooq->organization_id
        );
        $response->assertOk();

        $rows = collect($response->json('data.data'));
        $this->assertCount(1, $rows, 'Only Farooq Hospital sales orders should be returned');
        $this->assertSame('Farooq Hospital', $rows->first()['customer_organization']);
    }
}

<?php

namespace Tests\Feature;

use App\Enum\SalesOrderStatusEnum;
use App\Models\Branch;
use App\Models\Customer;
use App\Models\Delivery;
use App\Models\Exhibition;
use App\Models\SalesOrder;
use App\Models\Seller;
use App\Models\Stocker;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\CreatesSalesOrderData;
use Tests\TestCase;

/**
 * End-to-end coverage of the Sales Ticket workflow and the normalized
 * participant payload returned by every list, detail and action endpoint.
 */
class SalesTicketsFlowTest extends TestCase
{
    use CreatesSalesOrderData, RefreshDatabase;

    /** The keys every Sales Order response must expose. */
    private const NORMALIZED_KEYS = [
        'source',
        'creator',
        'current_stage',
        'current_assignee',
        'participants',
    ];

    private Branch $branch;

    private Seller $seller;

    private Exhibition $exhibition;

    private Stocker $stocker;

    private Delivery $delivery;

    private Customer $customer;

    protected function setUp(): void
    {
        parent::setUp();

        $this->branch = $this->makeBranch();
        $this->seller = $this->makeSeller('Ahmed Seller', $this->branch);
        $this->exhibition = $this->makeExhibition('Main Exhibition', $this->branch);
        $this->stocker = $this->makeStocker('Main Stock', $this->branch);
        $this->delivery = $this->makeDelivery('Mohamed Delivery', $this->branch);
        $this->customer = $this->makeCustomer('Wafa Client');
    }

    // ---------------------------------------------------------------- helpers

    private function actAsSeller(): void
    {
        Sanctum::actingAs($this->employeeOf($this->seller), ['seller']);
    }

    private function actAsExhibition(): void
    {
        Sanctum::actingAs($this->employeeOf($this->exhibition), ['exhibition']);
    }

    private function actAsStocker(): void
    {
        Sanctum::actingAs($this->employeeOf($this->stocker), ['stocker']);
    }

    private function actAsDelivery(): void
    {
        Sanctum::actingAs($this->employeeOf($this->delivery), ['delivery']);
    }

    private function actAsDashboard(?User $user = null): User
    {
        $user ??= $this->makeDashboardUser();
        Sanctum::actingAs($user);

        return $user;
    }

    /** Create a seller order through the real endpoint. */
    private function createSellerOrder(string $type = 'exhibition'): SalesOrder
    {
        $this->actAsSeller();

        $payload = [
            'customer_id' => $this->customer->id,
            'branch_id' => $this->branch->id,
            'type' => $type,
            'items' => [['product_id' => $this->makeProductSerial($this->branch)->product_id]],
        ];

        $payload += $type === 'exhibition'
            ? ['exhibition_id' => $this->exhibition->id]
            : ['stocker_id' => $this->stocker->id];

        $response = $this->postJson('/api/v1/sellers/sales-tickets', $payload);
        $response->assertStatus(201);

        return SalesOrder::query()->findOrFail($response->json('data.id'));
    }

    // ----------------------------------------------------------- 1. dashboard

    public function test_dashboard_created_ticket_records_the_authenticated_creator(): void
    {
        $user = $this->actAsDashboard();
        $serial = $this->makeProductSerial($this->branch);

        $response = $this->postJson('/api/v1/dashboard/sales-tickets', [
            'customer_id' => $this->customer->id,
            'branch_id' => $this->branch->id,
            'stocker_id' => $this->stocker->id,
            'items' => [[
                'product_id' => $serial->product_id,
                'product_serial_id' => $serial->id,
            ]],
        ]);

        $response->assertStatus(201)
            ->assertJsonPath('data.source', 'dashboard')
            ->assertJsonPath('data.creator.type', 'dashboard_user')
            ->assertJsonPath('data.creator.id', $user->id)
            ->assertJsonPath('data.creator.name', $user->name)
            ->assertJsonPath('data.creator.role', 'creator')
            ->assertJsonPath('data.current_stage', SalesOrderStatusEnum::TO_STORE->value)
            ->assertJsonPath('data.current_assignee.type', 'stocker')
            ->assertJsonPath('data.current_assignee.id', $this->stocker->id);

        $this->assertSame($user->id, SalesOrder::query()->latest('id')->first()->created_by_id);
    }

    public function test_dashboard_creator_cannot_be_forged_by_the_client(): void
    {
        $user = $this->actAsDashboard();
        $impersonated = User::factory()->create();
        $serial = $this->makeProductSerial($this->branch);

        $response = $this->postJson('/api/v1/dashboard/sales-tickets', [
            'customer_id' => $this->customer->id,
            'branch_id' => $this->branch->id,
            'stocker_id' => $this->stocker->id,
            'created_by_id' => $impersonated->id,
            'items' => [[
                'product_id' => $serial->product_id,
                'product_serial_id' => $serial->id,
            ]],
        ]);

        $response->assertStatus(201)
            ->assertJsonPath('data.creator.id', $user->id);

        $this->assertSame($user->id, SalesOrder::query()->latest('id')->first()->created_by_id);
    }

    // ------------------------------------------------------------ 2-3. seller

    public function test_seller_created_biolab_ticket_returns_seller_creator_and_stocker_assignee(): void
    {
        $order = $this->createSellerOrder('biolab');

        $this->actAsSeller();
        $this->getJson("/api/v1/sellers/sales-tickets/{$order->id}")
            ->assertOk()
            ->assertJsonPath('data.source', 'seller')
            ->assertJsonPath('data.creator.type', 'seller')
            ->assertJsonPath('data.creator.id', $this->seller->id)
            ->assertJsonPath('data.creator.name', 'Ahmed Seller')
            ->assertJsonPath('data.current_stage', SalesOrderStatusEnum::TO_STORE->value)
            ->assertJsonPath('data.current_assignee.type', 'stocker')
            ->assertJsonPath('data.current_assignee.id', $this->stocker->id);
    }

    public function test_seller_created_exhibition_ticket_returns_exhibition_assignee(): void
    {
        $order = $this->createSellerOrder('exhibition');

        $this->actAsSeller();
        $this->getJson("/api/v1/sellers/sales-tickets/{$order->id}")
            ->assertOk()
            ->assertJsonPath('data.creator.type', 'seller')
            ->assertJsonPath('data.current_stage', SalesOrderStatusEnum::TO_EXHIBITION->value)
            ->assertJsonPath('data.current_assignee.type', 'exhibition')
            ->assertJsonPath('data.current_assignee.id', $this->exhibition->id);
    }

    public function test_seller_create_response_already_contains_participants(): void
    {
        $this->actAsSeller();
        $serial = $this->makeProductSerial($this->branch);

        $this->postJson('/api/v1/sellers/sales-tickets', [
            'customer_id' => $this->customer->id,
            'branch_id' => $this->branch->id,
            'type' => 'exhibition',
            'exhibition_id' => $this->exhibition->id,
            'items' => [['product_id' => $serial->product_id]],
        ])
            ->assertStatus(201)
            ->assertJsonPath('data.creator.type', 'seller')
            ->assertJsonPath('data.current_assignee.type', 'exhibition');
    }

    // ------------------------------------------------------------ 4. exhibition

    public function test_exhibition_forward_returns_refreshed_order_with_all_participants(): void
    {
        $order = $this->createSellerOrder('exhibition');

        $this->actAsExhibition();
        $response = $this->postJson("/api/v1/exhibitions/sales-tickets/{$order->id}/forward-to-store", [
            'stocker_id' => $this->stocker->id,
            'status' => 'to_store',
        ]);

        $response->assertOk()
            ->assertJsonPath('data.current_stage', SalesOrderStatusEnum::TO_STORE->value)
            ->assertJsonPath('data.current_assignee.type', 'stocker')
            ->assertJsonPath('data.current_assignee.id', $this->stocker->id);

        $types = collect($response->json('data.participants'))->pluck('type')->all();
        $this->assertContains('seller', $types);
        $this->assertContains('exhibition', $types);
        $this->assertContains('stocker', $types);
    }

    public function test_forward_to_store_cannot_leave_the_order_without_a_stocker(): void
    {
        $order = $this->createSellerOrder('exhibition');

        $this->actAsExhibition();
        $this->postJson("/api/v1/exhibitions/sales-tickets/{$order->id}/forward-to-store", [
            'status' => 'to_store',
        ])->assertStatus(400);

        $this->assertNotSame(
            SalesOrderStatusEnum::TO_STORE,
            $order->fresh()->status,
            'An order must never enter to_store without an assignee.'
        );
    }

    public function test_holding_an_order_preserves_an_existing_stocker_assignment(): void
    {
        $order = $this->createSellerOrder('biolab');
        $this->assertSame($this->stocker->id, $order->stocker_id);

        // The exhibition must be linked to the order to act on it.
        $order->update(['exhibition_id' => $this->exhibition->id]);

        $this->actAsExhibition();
        $this->postJson("/api/v1/exhibitions/sales-tickets/{$order->id}/forward-to-store", [
            'status' => 'on_hold',
        ])->assertOk();

        $this->assertSame(
            $this->stocker->id,
            $order->fresh()->stocker_id,
            'Omitting stocker_id must mean "unchanged", never "unassign".'
        );
    }

    // ------------------------------------------------------ 5-7. stock/delivery

    public function test_stocker_forward_to_delivery_moves_assignee_to_delivery(): void
    {
        $order = $this->createSellerOrder('biolab');

        $this->actAsStocker();
        $this->postJson("/api/v1/stock/sales-tickets/{$order->id}/forward-to-delivery", [
            'delivery_id' => $this->delivery->id,
        ])
            ->assertOk()
            ->assertJsonPath('data.current_stage', SalesOrderStatusEnum::TO_DELIVERY->value)
            ->assertJsonPath('data.current_assignee.type', 'delivery')
            ->assertJsonPath('data.current_assignee.id', $this->delivery->id);
    }

    public function test_delivery_start_and_complete_transition_the_assignee(): void
    {
        $order = $this->createSellerOrder('biolab');

        $this->actAsStocker();
        $this->postJson("/api/v1/stock/sales-tickets/{$order->id}/forward-to-delivery", [
            'delivery_id' => $this->delivery->id,
        ])->assertOk();

        $this->actAsDelivery();
        $this->postJson("/api/v1/deliveries/sales-tickets/{$order->id}/start")
            ->assertOk()
            ->assertJsonPath('data.current_stage', SalesOrderStatusEnum::OUT_FOR_DELIVERY->value)
            ->assertJsonPath('data.current_assignee.type', 'delivery')
            ->assertJsonPath('data.current_assignee.id', $this->delivery->id);

        $this->postJson("/api/v1/deliveries/sales-tickets/{$order->id}/complete")
            ->assertOk()
            ->assertJsonPath('data.current_stage', SalesOrderStatusEnum::DELIVERED->value)
            ->assertJsonPath('data.current_assignee.type', 'customer')
            ->assertJsonPath('data.current_assignee.role', 'final_receiver')
            ->assertJsonPath('data.current_assignee.id', $this->customer->id);
    }

    public function test_stocker_assign_serials_response_contains_participants(): void
    {
        $order = $this->createSellerOrder('biolab');
        $serial = $this->makeProductSerial($this->branch);

        $this->actAsStocker();
        $this->postJson("/api/v1/stock/sales-tickets/{$order->id}/assign-serials", [
            'items' => [[
                'id' => $order->items()->first()->id,
                'product_serial_id' => $serial->id,
            ]],
        ])
            ->assertOk()
            ->assertJsonPath('data.current_assignee.type', 'stocker')
            ->assertJsonStructure(['data' => self::NORMALIZED_KEYS]);
    }

    // -------------------------------------------------------- 8-9. edge cases

    public function test_held_order_returns_null_assignee_when_it_cannot_be_proven(): void
    {
        $order = SalesOrder::query()->create([
            'code' => 'BLO-HOLD',
            'source' => 'seller',
            'customer_id' => $this->customer->id,
            'branch_id' => $this->branch->id,
            'seller_id' => $this->seller->id,
            'status' => SalesOrderStatusEnum::ON_HOLD,
            'requested_at' => now(),
        ]);

        // Legacy-shaped event: no actor recorded, so the holder is unprovable.
        $order->events()->create([
            'from_status' => 'new',
            'to_status' => 'on_hold',
            'actor_type' => 'seller',
            'actor_id' => null,
            'occurred_at' => now(),
        ]);

        $this->actAsSeller();
        $this->getJson("/api/v1/sellers/sales-tickets/{$order->id}")
            ->assertOk()
            ->assertJsonPath('data.current_stage', SalesOrderStatusEnum::ON_HOLD->value)
            ->assertJsonPath('data.current_assignee', null);
    }

    public function test_held_order_resolves_the_assignee_when_the_event_proves_it(): void
    {
        $order = $this->createSellerOrder('exhibition');

        $this->actAsExhibition();
        $this->postJson("/api/v1/exhibitions/sales-tickets/{$order->id}/forward-to-store", [
            'status' => 'on_hold',
        ])
            ->assertOk()
            ->assertJsonPath('data.current_stage', SalesOrderStatusEnum::ON_HOLD->value)
            ->assertJsonPath('data.current_assignee.type', 'exhibition')
            ->assertJsonPath('data.current_assignee.id', $this->exhibition->id);
    }

    public function test_legacy_dashboard_order_returns_null_creator_without_seller_fallback(): void
    {
        $order = SalesOrder::query()->create([
            'code' => 'Bio-10001',
            'source' => 'dashboard',
            'customer_id' => $this->customer->id,
            'branch_id' => $this->branch->id,
            // A seller is linked, but must never be presented as the creator
            // of a dashboard-source order.
            'seller_id' => $this->seller->id,
            'status' => SalesOrderStatusEnum::TO_STORE,
            'stocker_id' => $this->stocker->id,
            'requested_at' => now(),
        ]);

        $this->actAsDashboard();
        $response = $this->getJson("/api/v1/dashboard/sales-tickets/{$order->id}")->assertOk();

        $this->assertNull($response->json('data.creator'));
        $this->assertNull($order->fresh()->created_by_id);

        // The seller still appears as a participant - just not as the creator.
        $seller = collect($response->json('data.participants'))->firstWhere('type', 'seller');
        $this->assertSame('participant', $seller['role']);
    }

    public function test_missing_relationships_return_null_rather_than_omitted_keys(): void
    {
        $order = SalesOrder::query()->create([
            'code' => 'BLO-BARE',
            'source' => 'dashboard',
            'customer_id' => $this->customer->id,
            'branch_id' => $this->branch->id,
            'status' => SalesOrderStatusEnum::TO_EXHIBITION,
            'requested_at' => now(),
        ]);

        $this->actAsDashboard();
        $data = $this->getJson("/api/v1/dashboard/sales-tickets/{$order->id}")->assertOk()->json('data');

        foreach (self::NORMALIZED_KEYS as $key) {
            $this->assertArrayHasKey($key, $data, "`{$key}` must never be silently omitted.");
        }

        $this->assertNull($data['creator']);
        $this->assertNull($data['current_assignee']);
        // Only the customer is linked on this bare order.
        $this->assertSame(['customer'], collect($data['participants'])->pluck('type')->all());
    }

    // -------------------------------------------------- 11. list endpoint shape

    #[DataProvider('listEndpointProvider')]
    public function test_every_list_endpoint_returns_normalized_participant_fields(string $endpoint, string $actor): void
    {
        $this->createSellerOrder('exhibition');
        $order = $this->createSellerOrder('biolab');
        $order->update(['delivery_id' => $this->delivery->id]);

        $this->{$actor}();

        $response = $this->getJson($endpoint)->assertOk();

        $this->assertNotEmpty($response->json('data'), "{$endpoint} returned no rows to assert on.");
        $response->assertJsonStructure([
            'data' => ['*' => self::NORMALIZED_KEYS],
        ]);

        // Collections must not carry the full timeline.
        $this->assertArrayNotHasKey('timeline', $response->json('data.0'));
    }

    public static function listEndpointProvider(): array
    {
        return [
            'dashboard' => ['/api/v1/dashboard/sales-tickets', 'actAsDashboard'],
            'seller' => ['/api/v1/sellers/sales-tickets', 'actAsSeller'],
            'exhibition' => ['/api/v1/exhibitions/sales-tickets', 'actAsExhibition'],
            'stocker' => ['/api/v1/stock/sales-tickets', 'actAsStocker'],
            'delivery' => ['/api/v1/deliveries/sales-tickets', 'actAsDelivery'],
        ];
    }

    public function test_detail_endpoints_expose_the_timeline(): void
    {
        $order = $this->createSellerOrder('biolab');

        $this->actAsDashboard();
        $this->getJson("/api/v1/dashboard/sales-tickets/{$order->id}")
            ->assertOk()
            ->assertJsonStructure(['data' => array_merge(self::NORMALIZED_KEYS, ['timeline', 'events'])]);

        $this->actAsSeller();
        $this->getJson("/api/v1/sellers/sales-tickets/{$order->id}")
            ->assertOk()
            ->assertJsonStructure(['data' => ['timeline']]);
    }

    public function test_timeline_does_not_fabricate_unrecorded_ownership(): void
    {
        $order = $this->createSellerOrder('biolab');

        $this->actAsDashboard();
        $entry = $this->getJson("/api/v1/dashboard/sales-tickets/{$order->id}")
            ->assertOk()
            ->json('data.timeline.0');

        $this->assertNull($entry['from'], 'from_assignee is not recorded yet and must stay null.');
        $this->assertNull($entry['to'], 'to_assignee is not recorded yet and must stay null.');
        $this->assertFalse($entry['assignee_data_recorded']);
    }

    // ------------------------------------------------------ 12. dashboard action

    public function test_dashboard_assign_delivery_returns_a_complete_refreshed_order(): void
    {
        $order = $this->createSellerOrder('biolab');

        $this->actAsDashboard();
        $response = $this->postJson("/api/v1/dashboard/sales-tickets/{$order->id}/assign-delivery", [
            'delivery_id' => $this->delivery->id,
        ])->assertOk();

        $response->assertJsonPath('data.current_stage', SalesOrderStatusEnum::TO_DELIVERY->value)
            ->assertJsonPath('data.current_assignee.type', 'delivery')
            ->assertJsonPath('data.current_assignee.id', $this->delivery->id)
            ->assertJsonStructure(['data' => self::NORMALIZED_KEYS]);

        // fresh('delivery') used to drop every other relation from this payload.
        $types = collect($response->json('data.participants'))->pluck('type')->all();
        $this->assertContains('seller', $types);
        $this->assertContains('stocker', $types);
        $this->assertContains('delivery', $types);
    }

    // ---------------------------------------------------------- 13. N+1 guard

    /**
     * The query count must be driven by the fixed relation set, not by the
     * number of rows. Serializing 2 vs 10 orders must cost the same.
     */
    public function test_dashboard_list_does_not_trigger_participant_n_plus_one(): void
    {
        $this->actAsDashboard();

        $seedOrders = function (int $count): void {
            foreach (range(1, $count) as $i) {
                $order = $this->createSellerOrder('biolab');
                $order->update([
                    'exhibition_id' => $this->exhibition->id,
                    'delivery_id' => $this->delivery->id,
                ]);
            }
        };

        $measure = function (): int {
            $user = $this->makeDashboardUser();
            Sanctum::actingAs($user);

            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->getJson('/api/v1/dashboard/sales-tickets')->assertOk();
            $count = count(DB::getQueryLog());
            DB::disableQueryLog();

            return $count;
        };

        $seedOrders(2);
        $baseline = $measure();

        $seedOrders(8);
        $scaled = $measure();

        $this->assertSame(
            $baseline,
            $scaled,
            "Participant eager loading regressed: {$baseline} queries for 2 orders vs {$scaled} for 10."
        );
    }

    // ----------------------------------------------------- 14. participant shape

    public function test_participants_are_deduplicated_but_all_types_present(): void
    {
        $order = $this->createSellerOrder('biolab');
        $order->update([
            'exhibition_id' => $this->exhibition->id,
            'delivery_id' => $this->delivery->id,
        ]);

        $this->actAsDashboard();
        $participants = $this->getJson("/api/v1/dashboard/sales-tickets/{$order->id}")
            ->assertOk()
            ->json('data.participants');

        $keys = collect($participants)->map(fn ($p) => $p['type'].':'.$p['id']);
        $this->assertSame($keys->count(), $keys->unique()->count(), 'Participants must be unique.');

        // The seller is the creator and must not also appear as a plain
        // participant entry.
        $this->assertSame(1, collect($participants)->where('type', 'seller')->count());
        $this->assertSame('creator', collect($participants)->firstWhere('type', 'seller')['role']);
    }

    public function test_every_participant_object_exposes_the_required_shape(): void
    {
        $order = $this->createSellerOrder('biolab');

        $this->actAsDashboard();
        $participants = $this->getJson("/api/v1/dashboard/sales-tickets/{$order->id}")
            ->assertOk()
            ->json('data.participants');

        $this->assertNotEmpty($participants);

        foreach ($participants as $participant) {
            $this->assertSame(
                ['id', 'name', 'type', 'role', 'stage', 'participated_at'],
                array_keys($participant)
            );
            $this->assertNotNull($participant['id']);
            $this->assertNotNull($participant['name']);
        }
    }

    public function test_backward_compatible_fields_are_preserved(): void
    {
        $order = $this->createSellerOrder('biolab');

        $this->actAsDashboard();
        $this->getJson("/api/v1/dashboard/sales-tickets/{$order->id}")
            ->assertOk()
            ->assertJsonStructure([
                'data' => [
                    'status', 'status_label', 'seller', 'stocker', 'customer', 'events', 'items', 'timestamps',
                ],
            ]);
    }
}

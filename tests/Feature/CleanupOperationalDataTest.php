<?php

namespace Tests\Feature;

use App\Models\Engineer;
use App\Models\Product;
use App\Models\ProductSerial;
use App\Models\SalesOrder;
use App\Models\SalesOrderEvent;
use App\Models\SalesOrderItem;
use App\Models\Ticket;
use App\Models\TicketAction;
use App\Models\TicketConversation;
use App\Models\TicketMessage;
use App\Models\TicketReportForm;
use App\Models\TicketReportSignature;
use App\Models\TicketTimeline;
use App\Models\TicketVisit;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Spatie\MediaLibrary\MediaCollections\Models\Media;
use Tests\Support\CreatesSalesOrderData;
use Tests\TestCase;

/**
 * Covers `cleanup:operational-data`. The operational models have no factories,
 * so the fixtures are built directly, reusing the sales-ticket helpers for the
 * master records.
 *
 * Every media collection used here accepts images, so a 1x1 PNG stands in for
 * the real attachments. The collection name is irrelevant to the command: it
 * purges media by `model_type`, not by collection.
 */
class CleanupOperationalDataTest extends TestCase
{
    use CreatesSalesOrderData, RefreshDatabase;

    private const PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8AAAAMBAQAY3Y2wAAAAAElFTkSuQmCC';

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
        Storage::fake('media');

        // Image conversions are irrelevant here and the 1x1 fixtures cannot be
        // resized by GD. Faking the queue keeps the conversion jobs pending so
        // only the original files are written - which is what gets deleted.
        Queue::fake();
    }

    /**
     * @return array{
     *     ticket: Ticket, visit: TicketVisit, signature: TicketReportSignature,
     *     message: TicketMessage, order: SalesOrder, item: SalesOrderItem,
     *     serial: ProductSerial, product: Product, user: User
     * }
     */
    private function seedOperationalData(): array
    {
        $branch = $this->makeBranch();
        $customer = $this->makeCustomer();
        $serial = $this->makeProductSerial($branch);
        $product = $serial->product;
        $user = User::factory()->create();
        $engineer = Engineer::factory()->create(['current_branch_id' => $branch->id]);

        $ticket = Ticket::query()->create([
            'customer_id' => $customer->id,
            'product_serial_id' => $serial->id,
            'type' => 'client_request',
            'status' => 'complete',
            'priority' => 'normal',
            'requested_at' => now()->subYear(),
            'completed_at' => now()->subYear()->addDay(),
            'assigned_branch_id' => $branch->id,
            'assigned_engineer_id' => $engineer->id,
        ]);

        $ticket->clientRequestDetails()->create([
            'alarm_code' => 'E-12',
            'alarm_message' => 'Device not starting',
            'order_type' => 'normal',
        ]);

        TicketTimeline::query()->create([
            'ticket_id' => $ticket->id,
            'status_from' => 'requested',
            'status_to' => 'complete',
            'created_at' => now(),
        ]);

        TicketAction::query()->create([
            'ticket_id' => $ticket->id,
            'type' => 'reject',
            'reason' => 'duplicate request',
            'created_by' => $user->id,
            'created_at' => now(),
        ]);

        $visit = TicketVisit::query()->create([
            'ticket_id' => $ticket->id,
            'engineer_id' => $engineer->id,
            'source' => 'client_request',
        ]);

        TicketReportForm::query()->create(['ticket_visit_id' => $visit->id]);

        $signature = TicketReportSignature::query()->create([
            'ticket_visit_id' => $visit->id,
            'signed_by_role' => 'customer',
            'signed_at' => now(),
            'source' => 'client_app',
        ]);

        $conversation = TicketConversation::query()->create([
            'ticket_id' => $ticket->id,
            'reason' => 'clarification',
            'created_at' => now(),
        ]);

        $message = TicketMessage::query()->create([
            'ticket_id' => $ticket->id,
            'ticket_conversation_id' => $conversation->id,
            'sender_type' => User::class,
            'sender_id' => $user->id,
            'message' => 'Please confirm the fault.',
        ]);

        foreach ([[$ticket, 'attachments'], [$visit, 'signatures'], [$signature, 'signature'], [$message, 'attachments']] as [$model, $collection]) {
            $model->addMediaFromString(base64_decode(self::PNG))
                ->usingFileName('attachment.png')
                ->toMediaCollection($collection);
        }

        $product->addMediaFromString(base64_decode(self::PNG))
            ->usingFileName('product.png')
            ->toMediaCollection('images', 'media');

        $order = SalesOrder::query()->create([
            'code' => 'BLO-'.str()->random(6),
            'source' => 'dashboard',
            'customer_id' => $customer->id,
            'branch_id' => $branch->id,
            'status' => 'delivered',
            'requested_at' => now()->subMonth(),
        ]);

        $item = SalesOrderItem::query()->create([
            'sales_order_id' => $order->id,
            'product_id' => $product->id,
            'product_serial_id' => $serial->id,
        ]);

        SalesOrderEvent::query()->create([
            'sales_order_id' => $order->id,
            'to_status' => 'delivered',
            'actor_type' => 'user',
            'actor_id' => $user->id,
            'occurred_at' => now(),
        ]);

        return compact('ticket', 'visit', 'signature', 'message', 'order', 'item', 'serial', 'product', 'user');
    }

    private function runCleanup(): void
    {
        $this->artisan('cleanup:operational-data', ['--force' => true])->assertSuccessful();
    }

    public function test_cleanup_removes_tickets_and_all_children(): void
    {
        $this->seedOperationalData();

        $this->runCleanup();

        $this->assertSame(0, Ticket::withTrashed()->count());

        foreach ([
            'ticket_visits',
            'ticket_report_forms',
            'ticket_report_signatures',
            'ticket_timeline',
            'ticket_client_request_details',
            'ticket_actions',
            'ticket_messages',
            'ticket_conversations',
        ] as $table) {
            $this->assertSame(0, DB::table($table)->count(), "{$table} should be empty");
        }
    }

    public function test_cleanup_removes_soft_deleted_tickets(): void
    {
        $data = $this->seedOperationalData();
        $data['ticket']->delete();

        $this->assertSame(1, Ticket::withTrashed()->count());

        $this->runCleanup();

        $this->assertSame(0, Ticket::withTrashed()->count());
    }

    public function test_cleanup_removes_ticket_media_rows_and_files(): void
    {
        $data = $this->seedOperationalData();
        $media = $data['ticket']->getFirstMedia('attachments');
        $path = $media->getPath();

        $this->assertFileExists($path);

        $this->runCleanup();

        $this->assertDatabaseMissing('media', ['id' => $media->id]);
        $this->assertFileDoesNotExist($path);
    }

    public function test_cleanup_removes_ticket_child_media_rows_and_files(): void
    {
        $data = $this->seedOperationalData();

        $paths = [];

        foreach (['visit', 'signature', 'message'] as $key) {
            $media = $data[$key]->media()->first();
            $this->assertNotNull($media, "{$key} should have media");
            $paths[$media->id] = $media->getPath();
            $this->assertFileExists($paths[$media->id]);
        }

        $this->runCleanup();

        foreach ($paths as $id => $path) {
            $this->assertDatabaseMissing('media', ['id' => $id]);
            $this->assertFileDoesNotExist($path);
        }
    }

    public function test_cleanup_removes_sales_orders_items_and_events(): void
    {
        $this->seedOperationalData();

        $this->runCleanup();

        $this->assertSame(0, SalesOrder::withTrashed()->count());
        $this->assertSame(0, DB::table('sales_order_items')->count());
        $this->assertSame(0, DB::table('sales_order_events')->count());
    }

    /**
     * Sales models carry no media collections today, so a row is inserted
     * directly to prove the purge already covers them.
     */
    public function test_cleanup_removes_sales_order_media_when_present(): void
    {
        $data = $this->seedOperationalData();

        $mediaId = DB::table('media')->insertGetId([
            'model_type' => SalesOrder::class,
            'model_id' => $data['order']->id,
            'uuid' => (string) str()->uuid(),
            'collection_name' => 'attachments',
            'name' => 'quote',
            'file_name' => 'quote.png',
            'mime_type' => 'image/png',
            'disk' => 'public',
            'size' => 95,
            'manipulations' => '[]',
            'custom_properties' => '[]',
            'generated_conversions' => '[]',
            'responsive_images' => '[]',
            'order_column' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->runCleanup();

        $this->assertDatabaseMissing('media', ['id' => $mediaId]);
    }

    public function test_product_serial_survives_cleanup(): void
    {
        $data = $this->seedOperationalData();

        $this->runCleanup();

        $this->assertDatabaseHas('product_serials', [
            'id' => $data['serial']->id,
            'deleted_at' => null,
        ]);
        $this->assertSame(1, ProductSerial::count());
    }

    public function test_products_survive_cleanup_with_their_media(): void
    {
        $data = $this->seedOperationalData();
        $productMedia = $data['product']->getFirstMedia('images');
        $path = $productMedia->getPath();

        $this->runCleanup();

        $this->assertDatabaseHas('products', ['id' => $data['product']->id]);
        $this->assertDatabaseHas('media', ['id' => $productMedia->id]);
        $this->assertFileExists($path);
    }

    public function test_organizations_users_and_customers_survive_cleanup(): void
    {
        $before = [
            'organizations' => DB::table('organizations')->count(),
            'branches' => DB::table('branches')->count(),
            'customers' => DB::table('customers')->count(),
            'users' => DB::table('users')->count(),
            'engineers' => DB::table('engineers')->count(),
        ];

        $this->seedOperationalData();

        $seeded = [
            'organizations' => DB::table('organizations')->count(),
            'branches' => DB::table('branches')->count(),
            'customers' => DB::table('customers')->count(),
            'users' => DB::table('users')->count(),
            'engineers' => DB::table('engineers')->count(),
        ];

        $this->assertGreaterThan($before['organizations'], $seeded['organizations']);

        $this->runCleanup();

        foreach ($seeded as $table => $count) {
            $this->assertSame($count, DB::table($table)->count(), "{$table} must be preserved");
        }
    }

    public function test_dry_run_changes_nothing(): void
    {
        $data = $this->seedOperationalData();
        $path = $data['ticket']->getFirstMedia('attachments')->getPath();

        $this->artisan('cleanup:operational-data', ['--dry-run' => true])->assertSuccessful();

        $this->assertSame(1, Ticket::count());
        $this->assertSame(1, SalesOrder::count());
        $this->assertSame(1, DB::table('ticket_visits')->count());
        $this->assertSame(1, DB::table('sales_order_items')->count());
        $this->assertSame(5, DB::table('media')->count());
        $this->assertFileExists($path);
    }

    public function test_cleanup_leaves_no_orphan_media_rows_for_the_affected_modules(): void
    {
        $this->seedOperationalData();

        $this->runCleanup();

        $orphans = Media::query()->whereIn('model_type', [
            Ticket::class,
            TicketVisit::class,
            TicketReportSignature::class,
            TicketMessage::class,
            SalesOrder::class,
            SalesOrderItem::class,
            SalesOrderEvent::class,
        ])->count();

        $this->assertSame(0, $orphans);

        $this->assertSame(1, Media::query()->where('model_type', Product::class)->count());
    }

    public function test_module_option_limits_the_scope(): void
    {
        $this->seedOperationalData();

        $this->artisan('cleanup:operational-data', ['--module' => 'sales', '--force' => true])
            ->assertSuccessful();

        $this->assertSame(0, SalesOrder::withTrashed()->count());
        $this->assertSame(1, Ticket::count());
    }

    public function test_invalid_module_option_is_rejected(): void
    {
        $this->artisan('cleanup:operational-data', ['--module' => 'everything'])
            ->assertFailed();
    }
}

<?php

namespace Tests\Feature;

use App\Enum\TicketTypeEnum;
use App\Http\Resources\V1\TicketResource;
use App\Models\Customer;
use App\Models\Organization;
use App\Models\OrganizationType;
use App\Models\Otp;
use App\Models\Ticket;
use App\Support\BusinessTime;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Locks in the timezone architecture:
 *
 *   storage / comparisons / expiry  -> UTC (config('app.timezone'))
 *   business calendar / display     -> Asia/Aden (config('app.display_timezone'))
 */
class TimezoneArchitectureTest extends TestCase
{
    use RefreshDatabase;

    private const YEMEN_MIDNIGHT_UTC = '2026-09-02 21:30:00';

    /**
     * Customer has no factory in this application, so build the minimal
     * organization_type -> organization -> customer chain by hand.
     */
    private function createCustomer(): Customer
    {
        $type = OrganizationType::create([
            'name_ar' => 'عميل',
            'name_en' => 'Client',
            'code' => 'client-'.uniqid(),
        ]);

        $organization = Organization::create([
            'name_ar' => 'منظمة',
            'name_en' => 'Organization',
            'type_id' => $type->id,
            'role' => 'client',
        ]);

        return Customer::create([
            'organization_id' => $organization->id,
            'type' => 'owner',
            'is_active' => true,
        ]);
    }

    /**
     * created_at is not fillable on Ticket, so back-date the persisted row.
     */
    private function createTicketAt(int $customerId, string $utcTimestamp): Ticket
    {
        $ticket = Ticket::create([
            'customer_id' => $customerId,
            'type' => TicketTypeEnum::CLIENT_REQUEST,
        ]);

        DB::table('tickets')->where('id', $ticket->id)->update(['created_at' => $utcTimestamp]);

        return $ticket;
    }

    public function test_application_stores_in_utc_and_displays_in_yemen_time(): void
    {
        $this->assertSame('UTC', config('app.timezone'));
        $this->assertSame('Asia/Aden', config('app.display_timezone'));
        $this->assertSame('UTC', date_default_timezone_get());
        $this->assertSame('Asia/Aden', BusinessTime::timezone());
    }

    public function test_model_timestamps_persist_the_correct_utc_instant(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-09-02T19:24:25Z'));

        $customer = $this->createCustomer();

        $stored = DB::table('customers')->where('id', $customer->id)->value('created_at');

        $this->assertSame('2026-09-02 19:24:25', $stored);
        $this->assertSame('2026-09-02 19:24:25', $customer->fresh()->created_at->utc()->toDateTimeString());
    }

    public function test_ticket_requested_at_persists_without_a_three_hour_shift(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-09-02T19:24:25Z'));

        $ticket = Ticket::create([
            'customer_id' => $this->createCustomer()->id,
            'type' => TicketTypeEnum::CLIENT_REQUEST,
            'requested_at' => now(),
        ]);

        $stored = DB::table('tickets')->where('id', $ticket->id)->value('requested_at');

        $this->assertSame('2026-09-02 19:24:25', $stored);
        $this->assertSame(
            '2026-09-02 22:24:25',
            BusinessTime::display($ticket->fresh()->requested_at)->toDateTimeString(),
        );
    }

    public function test_api_serializes_timestamps_as_explicit_utc(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-09-02T19:24:25Z'));

        $ticket = Ticket::create([
            'customer_id' => $this->createCustomer()->id,
            'type' => TicketTypeEnum::CLIENT_REQUEST,
            'requested_at' => now(),
        ]);

        $payload = (new TicketResource($ticket->fresh()))->toArray(request());

        $this->assertSame('2026-09-02T19:24:25.000000Z', $payload['requested_at']);
        $this->assertStringEndsWith('Z', $payload['created_at']);
    }

    public function test_utc_payload_corresponds_to_the_expected_yemen_wall_clock(): void
    {
        $display = BusinessTime::display('2026-09-02T19:24:25Z');

        $this->assertSame('Asia/Aden', $display->timezoneName);
        $this->assertSame('2026-09-02 22:24:25', $display->toDateTimeString());
        $this->assertSame('2026-09-02T22:24:25+03:00', $display->toIso8601String());
    }

    public function test_yemen_today_is_correct_while_utc_is_still_on_the_previous_day(): void
    {
        // Asia/Aden 2026-09-03 00:30, which is still 2026-09-02 in UTC.
        $this->travelTo(CarbonImmutable::parse(self::YEMEN_MIDNIGHT_UTC, 'UTC'));

        $this->assertSame('2026-09-02', now()->toDateString());
        $this->assertSame('2026-09-03', BusinessTime::today());
        $this->assertSame('2026-09-02 21:00:00', BusinessTime::startOfDay()->toDateTimeString());
        $this->assertSame('2026-09-03 20:59:59', BusinessTime::endOfDay()->toDateTimeString());
        $this->assertSame('2026-08-31 21:00:00', BusinessTime::startOfMonth()->toDateTimeString());
    }

    public function test_business_day_filter_selects_rows_by_the_yemen_calendar_day(): void
    {
        $customerId = $this->createCustomer()->id;

        // 2026-09-03 00:30 Asia/Aden - a Yemen 3 September ticket that UTC
        // still files under 2 September.
        $lateNight = $this->createTicketAt($customerId, self::YEMEN_MIDNIGHT_UTC);

        // 2026-09-02 23:30 Asia/Aden - genuinely the previous Yemen day.
        $previousDay = $this->createTicketAt($customerId, '2026-09-02 20:30:00');

        $onSeptemberThird = Ticket::query()
            ->whereBusinessDateFrom('created_at', '2026-09-03')
            ->whereBusinessDateTo('created_at', '2026-09-03')
            ->pluck('id');

        $this->assertTrue($onSeptemberThird->contains($lateNight->id));
        $this->assertFalse($onSeptemberThird->contains($previousDay->id));

        // The UTC-based whereDate() this replaced would have put both on 2 Sept.
        $this->assertSame(
            2,
            Ticket::query()->whereDate('created_at', '2026-09-02')->count(),
        );
    }

    public function test_incoming_local_datetime_is_interpreted_as_yemen_time(): void
    {
        $withoutOffset = BusinessTime::parseLocal('2026-09-03 10:00:00');
        $this->assertSame('2026-09-03 07:00:00', $withoutOffset->toDateTimeString());

        $withOffset = BusinessTime::parseLocal('2026-09-03T10:00:00+03:00');
        $this->assertSame('2026-09-03 07:00:00', $withOffset->toDateTimeString());

        $asUtc = BusinessTime::parseLocal('2026-09-03T07:00:00Z');
        $this->assertSame('2026-09-03 07:00:00', $asUtc->toDateTimeString());
    }

    public function test_duration_based_expiry_is_unaffected_by_the_business_timezone(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-09-02T19:24:25Z'));

        $otp = Otp::create([
            'channel' => 'email',
            'destination' => 'user@example.test',
            'destination_normalized' => 'user@example.test',
            'purpose' => 'forgot_password',
            'code_hash' => hash('sha256', '123456'),
            'session_token' => bin2hex(random_bytes(16)),
            'expires_at' => now()->addMinutes(10),
        ]);

        $this->assertSame(
            '2026-09-02 19:34:25',
            DB::table('otps')->where('id', $otp->id)->value('expires_at'),
        );
        $this->assertFalse($otp->fresh()->expires_at->lt(now()));

        $this->travel(9)->minutes();
        $this->assertFalse($otp->fresh()->expires_at->lt(now()));

        $this->travel(2)->minutes();
        $this->assertTrue($otp->fresh()->expires_at->lt(now()));
    }
}

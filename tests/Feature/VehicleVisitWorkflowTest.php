<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\VehicleRate;
use App\Models\VehicleRevenueRecap;
use App\Models\VehicleVisit;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class VehicleVisitWorkflowTest extends TestCase
{
    use RefreshDatabase;

    public function test_manager_is_redirected_to_the_only_operational_form_and_cannot_open_finance_or_legacy_pages(): void
    {
        $finance = User::factory()->create(['role' => 'finance']);
        VehicleRate::query()->create([
            'customer_name' => 'Customer A',
            'vehicle_type' => VehicleVisit::VEHICLE_DUMP_TRUCK,
            'effective_from' => today()->toDateString(),
            'rate' => 1250000,
            'updated_by' => $finance->id,
        ]);
        $manager = User::factory()->create(['role' => 'operator']);
        $this->actingAs($manager)
            ->get(route('dashboard'))
            ->assertRedirect(route('vehicle-visits.create'));

        $this->get(route('vehicle-visits.create'))
            ->assertOk()
            ->assertSeeText('Input kendaraan masuk')
            ->assertDontSeeText('Dashboard')
            ->assertSee(route('expenses.index'))
            ->assertSee(route('other-incomes.index'))
            ->assertDontSee(route('delivery-orders.index'));

        $this->get(route('expenses.index'))->assertOk();
        $this->get(route('other-incomes.index'))->assertOk();

        foreach ([
            route('vehicles.index'),
            route('delivery-orders.index'),
            route('deliveries.create'),
            route('work-logs.index'),
            route('fund-requests.index'),
            route('vehicle-revenue.index'),
        ] as $restrictedUrl) {
            $this->get($restrictedUrl)->assertForbidden();
        }
    }

    public function test_manager_records_entry_and_exit_with_server_times_and_required_photos(): void
    {
        $this->freezeTime();
        Storage::fake('local');
        $finance = User::factory()->create(['role' => 'finance']);
        $manager = User::factory()->create(['role' => 'operator']);
        VehicleRate::query()->create([
            'customer_name' => 'Customer A',
            'vehicle_type' => VehicleVisit::VEHICLE_DUMP_TRUCK,
            'effective_from' => today()->toDateString(),
            'rate' => 1250000,
            'updated_by' => $finance->id,
        ]);

        $this->actingAs($manager)
            ->post(route('vehicle-visits.store'), [
                'customer_name' => 'Customer A',
                'vehicle_type' => VehicleVisit::VEHICLE_DUMP_TRUCK,
                'plate_number' => 'b 1234 xx',
                'arrival_photo' => UploadedFile::fake()->image('arrival.jpg'),
            ])
            ->assertRedirect(route('vehicle-visits.create'));

        $visit = VehicleVisit::query()->sole();
        $this->assertSame('B 1234 XX', $visit->plate_number);
        $this->assertSame(now()->toIso8601String(), $visit->arrived_at->toIso8601String());
        $this->assertNull($visit->departed_at);
        $this->assertStringStartsWith('PU-'.today()->format('Ymd').'-', $visit->visit_number);
        Storage::disk('local')->assertExists($visit->arrival_photo_path);

        $this->put(route('vehicle-visits.depart', $visit), [
            'departure_photo' => UploadedFile::fake()->image('departure.jpg'),
        ])->assertRedirect(route('vehicle-visits.create'));

        $visit->refresh();
        $this->assertSame(now()->toIso8601String(), $visit->departed_at?->toIso8601String());
        Storage::disk('local')->assertExists($visit->departure_photo_path);

        $this->actingAs(User::factory()->create(['role' => 'finance']))
            ->get(route('vehicle-revenue.index', ['date' => today()->toDateString()]))
            ->assertOk()
            ->assertSeeText('Customer A')
            ->assertSeeText('B 1234 XX')
            ->assertSeeText('Rp 1.250.000');
    }

    public function test_finance_can_lock_a_daily_recap_and_later_rate_changes_do_not_change_it(): void
    {
        $this->freezeTime();
        Storage::fake('local');
        $finance = User::factory()->create(['role' => 'finance']);
        $manager = User::factory()->create(['role' => 'operator']);
        VehicleRate::query()->create([
            'customer_name' => 'Customer A',
            'vehicle_type' => VehicleVisit::VEHICLE_COLT_DIESEL,
            'effective_from' => today()->toDateString(),
            'rate' => 300000,
            'updated_by' => $finance->id,
        ]);
        $visit = VehicleVisit::query()->create([
            'visit_number' => 'PU-'.today()->format('Ymd').'-000001',
            'customer_name' => 'Customer A',
            'vehicle_type' => VehicleVisit::VEHICLE_COLT_DIESEL,
            'plate_number' => 'A 5678 YY',
            'arrived_at' => now(),
            'arrival_photo_path' => 'vehicle-visits/arrival/a.jpg',
            'departed_at' => now()->addHour(),
            'departure_photo_path' => 'vehicle-visits/departure/a.jpg',
            'recorded_by' => $manager->id,
        ]);
        Storage::disk('local')->put($visit->arrival_photo_path, 'arrival');
        Storage::disk('local')->put($visit->departure_photo_path, 'departure');

        $this->actingAs($finance)
            ->post(route('vehicle-revenue.lock'), ['recap_date' => today()->toDateString()])
            ->assertRedirect(route('vehicle-revenue.index', ['date' => today()->toDateString()]));

        $recap = VehicleRevenueRecap::query()->with('lines')->sole();
        $this->assertSame(300000, $recap->total_amount);
        $this->assertSame(300000, $recap->lines->sole()->unit_rate);

        $this->post(route('vehicle-revenue.rates.store'), [
            'customer_name' => 'Customer A',
            'vehicle_type' => VehicleVisit::VEHICLE_COLT_DIESEL,
            'effective_from' => today()->toDateString(),
            'rate' => 450000,
        ])->assertRedirect();

        $this->assertSame(300000, $recap->refresh()->lines()->sole()->unit_rate);
        $this->post(route('vehicle-revenue.lock'), ['recap_date' => today()->toDateString()])->assertConflict();
    }

    public function test_finance_uses_each_customer_rate_in_the_preview_and_locked_recap(): void
    {
        $this->freezeTime();
        $finance = User::factory()->create(['role' => 'finance']);
        $manager = User::factory()->create(['role' => 'operator']);

        foreach (['Customer A' => 1000000, 'Customer B' => 1500000] as $customer => $rate) {
            VehicleRate::query()->create([
                'customer_name' => $customer,
                'vehicle_type' => VehicleVisit::VEHICLE_DUMP_TRUCK,
                'effective_from' => today()->toDateString(),
                'rate' => $rate,
                'updated_by' => $finance->id,
            ]);
            VehicleVisit::query()->create([
                'visit_number' => 'PU-'.today()->format('Ymd').'-'.($customer === 'Customer A' ? '000001' : '000002'),
                'customer_name' => $customer,
                'vehicle_type' => VehicleVisit::VEHICLE_DUMP_TRUCK,
                'plate_number' => $customer === 'Customer A' ? 'A 1111 AA' : 'B 2222 BB',
                'arrived_at' => now(),
                'arrival_photo_path' => 'vehicle-visits/arrival/'.$customer.'.jpg',
                'departed_at' => now()->addHour(),
                'departure_photo_path' => 'vehicle-visits/departure/'.$customer.'.jpg',
                'recorded_by' => $manager->id,
            ]);
        }

        $this->actingAs($finance)
            ->get(route('vehicle-revenue.index', ['date' => today()->toDateString()]))
            ->assertOk()
            ->assertViewHas('previewLines', fn ($previewLines): bool => $previewLines->map(
                fn (array $line): array => [$line['customer_name'], $line['unit_rate'], $line['amount']],
            )->all() === [
                ['Customer A', 1000000, 1000000],
                ['Customer B', 1500000, 1500000],
            ]);

        $this->post(route('vehicle-revenue.lock'), ['recap_date' => today()->toDateString()])
            ->assertRedirect(route('vehicle-revenue.index', ['date' => today()->toDateString()]));

        $recap = VehicleRevenueRecap::query()->with('lines')->sole();
        $this->assertSame(2500000, $recap->total_amount);
        $this->assertSame(
            [
                ['Customer A', 1, 1000000, 1000000],
                ['Customer B', 1, 1500000, 1500000],
            ],
            $recap->lines
                ->sortBy('customer_name')
                ->map(fn ($line): array => [$line->customer_name, $line->vehicle_count, $line->unit_rate, $line->amount])
                ->values()
                ->all(),
        );
    }

    public function test_finance_combines_customers_under_a_global_rate_when_locking_a_daily_recap(): void
    {
        $this->freezeTime();
        $finance = User::factory()->create(['role' => 'finance']);
        $manager = User::factory()->create(['role' => 'operator']);
        VehicleRate::query()->create([
            'customer_name' => '*',
            'vehicle_type' => VehicleVisit::VEHICLE_DUMP_TRUCK,
            'effective_from' => today()->toDateString(),
            'rate' => 1250000,
            'updated_by' => $finance->id,
        ]);

        foreach (['Customer A', 'Customer B'] as $index => $customer) {
            VehicleVisit::query()->create([
                'visit_number' => 'PU-'.today()->format('Ymd').'-00000'.($index + 1),
                'customer_name' => $customer,
                'vehicle_type' => VehicleVisit::VEHICLE_DUMP_TRUCK,
                'plate_number' => $index === 0 ? 'A 1111 AA' : 'B 2222 BB',
                'arrived_at' => now(),
                'arrival_photo_path' => 'vehicle-visits/arrival/'.$customer.'.jpg',
                'departed_at' => now()->addHour(),
                'departure_photo_path' => 'vehicle-visits/departure/'.$customer.'.jpg',
                'recorded_by' => $manager->id,
            ]);
        }

        $this->actingAs($finance)
            ->get(route('vehicle-revenue.index', ['date' => today()->toDateString()]))
            ->assertOk()
            ->assertViewHas('previewLines', fn ($previewLines): bool => $previewLines->map(
                fn (array $line): array => [$line['customer_name'], $line['vehicle_count'], $line['unit_rate'], $line['amount']],
            )->all() === [['*', 2, 1250000, 2500000]]);

        $this->post(route('vehicle-revenue.lock'), ['recap_date' => today()->toDateString()])
            ->assertRedirect(route('vehicle-revenue.index', ['date' => today()->toDateString()]));

        $recap = VehicleRevenueRecap::query()->with('lines')->sole();
        $this->assertSame(2500000, $recap->total_amount);
        $this->assertSame(1, $recap->lines->count());
        $this->assertSame('*', $recap->lines->sole()->customer_name);
        $this->assertSame(2, $recap->lines->sole()->vehicle_count);
        $this->assertSame(1250000, $recap->lines->sole()->unit_rate);
        $this->assertSame(2500000, $recap->lines->sole()->amount);
    }

    public function test_finance_can_set_copy_and_edit_global_daily_vehicle_rates(): void
    {
        $this->freezeTime();
        $finance = User::factory()->create(['role' => 'finance']);

        $this->actingAs($finance)
            ->post(route('vehicle-revenue.rates.store'), [
                'effective_from' => today()->subDay()->toDateString(),
                'dt_rate' => 1200000,
                'cd_rate' => 300000,
            ])
            ->assertRedirect();

        $this->assertDatabaseCount('vehicle_rates', 2);
        $this->assertTrue(
            VehicleRate::query()
                ->where('customer_name', '*')
                ->where('vehicle_type', VehicleVisit::VEHICLE_DUMP_TRUCK)
                ->whereDate('effective_from', today()->subDay())
                ->where('rate', 1200000)
                ->exists(),
        );

        $this->post(route('vehicle-revenue.rates.copy'), [
            'source_date' => today()->subDay()->toDateString(),
            'target_date' => today()->toDateString(),
            'date' => today()->toDateString(),
        ])->assertRedirect();

        $this->assertTrue(
            VehicleRate::query()
                ->where('customer_name', '*')
                ->where('vehicle_type', VehicleVisit::VEHICLE_COLT_DIESEL)
                ->whereDate('effective_from', today())
                ->where('rate', 300000)
                ->exists(),
        );

        $this->get(route('vehicle-revenue.index', ['date' => today()->toDateString()]))
            ->assertOk()
            ->assertSeeTextInOrder(['Pemasukan Harian', 'Lihat rincian kendaraan', 'Pengaturan Tarif'])
            ->assertSeeText('Lihat rincian kendaraan');
    }

    public function test_finance_can_open_vehicle_operational_detail(): void
    {
        $this->freezeTime();
        Storage::fake('local');
        $finance = User::factory()->create(['role' => 'finance']);
        $manager = User::factory()->create(['role' => 'operator']);
        $visit = VehicleVisit::query()->create([
            'visit_number' => 'PU-'.today()->format('Ymd').'-000001',
            'customer_name' => 'PT Contoh',
            'vehicle_type' => VehicleVisit::VEHICLE_DUMP_TRUCK,
            'plate_number' => 'A 1682 DX',
            'arrived_at' => now()->setTime(8, 11),
            'arrival_photo_path' => 'vehicle-visits/arrival/detail.jpg',
            'departed_at' => now()->setTime(10, 0),
            'departure_photo_path' => 'vehicle-visits/departure/detail.jpg',
            'recorded_by' => $manager->id,
        ]);
        Storage::disk('local')->put($visit->arrival_photo_path, 'arrival');
        Storage::disk('local')->put($visit->departure_photo_path, 'departure');

        $this->actingAs($finance)
            ->get(route('vehicle-revenue.show', $visit))
            ->assertOk()
            ->assertSeeText('PT Contoh')
            ->assertSeeText('A 1682 DX')
            ->assertSeeText('08:11')
            ->assertSeeText('10:00');

        $this->get(route('vehicle-revenue.photo', ['vehicleVisit' => $visit, 'side' => 'arrival']))
            ->assertOk();

        $this->get(route('vehicle-revenue.photo', ['vehicleVisit' => $visit, 'side' => 'departure']))
            ->assertOk();
    }
}

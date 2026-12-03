<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Equipment;
use App\Models\MaintenanceRecord;
use App\Models\User;
use App\Models\WorkLog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class EquipmentMaintenanceTest extends TestCase
{
    use RefreshDatabase;

    public function test_meter_interval_is_required_for_equipment_that_uses_hour_meter(): void
    {
        $finance = User::factory()->create(['role' => 'finance']);
        $payload = [
            'code' => 'DT-METER-01',
            'name' => 'Dump Truck Meter',
            'type' => 'dump_truck',
            'uses_hour_meter' => '1',
        ];

        $this->actingAs($finance)
            ->post(route('equipment.store'), $payload)
            ->assertSessionHasErrors('service_interval_hours');

        $this->post(route('equipment.store'), [
            ...$payload,
            'service_interval_hours' => '250',
        ])->assertRedirect(route('equipment.index'));

        $equipment = Equipment::query()->sole();
        $this->assertTrue($equipment->uses_hour_meter);
        $this->assertSame('250.0', $equipment->service_interval_hours);
        $this->assertNull($equipment->current_hour_meter);
    }

    public function test_meter_enabled_work_log_requires_readings_and_approval_advances_current_meter(): void
    {
        Storage::fake('local');
        $operator = User::factory()->create(['role' => 'operator']);
        $finance = User::factory()->create(['role' => 'finance']);
        $equipment = Equipment::factory()->create([
            'uses_hour_meter' => true,
            'current_hour_meter' => 150,
            'service_interval_hours' => 250,
        ]);
        $payload = [
            'equipment_id' => $equipment->id,
            'work_date' => today()->toDateString(),
            'start_time' => '07:00',
            'end_time' => '17:00',
            'description' => 'Operasi harian',
            'meter_start' => '150.0',
            'meter_end' => '151.5',
        ];

        $this->actingAs($operator)
            ->post(route('work-logs.store'), [
                ...$payload,
                'meter_start' => '149.0',
                'evidence' => UploadedFile::fake()->image('invalid-meter.png'),
            ])
            ->assertSessionHasErrors('meter_start');

        $this->post(route('work-logs.store'), [
            ...$payload,
            'evidence' => UploadedFile::fake()->image('valid-meter.png'),
        ])
            ->assertRedirect(route('work-logs.index'));

        $workLog = WorkLog::query()->sole();
        $this->assertSame('150.0', $workLog->meter_start);
        $this->assertSame('151.5', $workLog->meter_end);
        $this->assertSame('150.0', $equipment->fresh()->current_hour_meter);

        $this->actingAs($finance)
            ->post(route('work-logs.review', $workLog), ['status' => WorkLog::STATUS_APPROVED])
            ->assertRedirect(route('work-logs.index'));

        $this->assertSame('151.5', $equipment->fresh()->current_hour_meter);
        $this->assertDatabaseHas('audit_logs', [
            'actor_id' => $finance->id,
            'event' => 'equipment.meter_updated',
            'auditable_type' => Equipment::class,
            'auditable_id' => $equipment->id,
        ]);
    }

    public function test_meter_readings_must_be_present_and_cannot_decrease(): void
    {
        Storage::fake('local');
        $operator = User::factory()->create(['role' => 'operator']);
        $equipment = Equipment::factory()->create([
            'uses_hour_meter' => true,
            'current_hour_meter' => 200,
            'service_interval_hours' => 500,
        ]);
        $basePayload = [
            'equipment_id' => $equipment->id,
            'work_date' => today()->toDateString(),
            'start_time' => '07:00',
            'end_time' => '17:00',
            'description' => 'Operasi harian',
        ];

        $this->actingAs($operator)
            ->post(route('work-logs.store'), [
                ...$basePayload,
                'evidence' => UploadedFile::fake()->image('missing-readings.png'),
            ])
            ->assertSessionHasErrors(['meter_start', 'meter_end']);

        $this->post(route('work-logs.store'), [
            ...$basePayload,
            'meter_start' => '201',
            'meter_end' => '200.5',
            'evidence' => UploadedFile::fake()->image('decreased-end.png'),
        ])->assertSessionHasErrors('meter_end');

        $this->post(route('work-logs.store'), [
            ...$basePayload,
            'meter_start' => '199.9',
            'meter_end' => '201',
            'evidence' => UploadedFile::fake()->image('decreased-start.png'),
        ])->assertSessionHasErrors('meter_start');

        $this->assertDatabaseCount('work_logs', 0);
    }

    public function test_service_history_resets_the_schedule_and_overdue_units_are_flagged(): void
    {
        $this->freezeTime();
        $finance = User::factory()->create(['role' => 'finance']);
        $operator = User::factory()->create(['role' => 'operator']);
        $equipment = Equipment::factory()->create([
            'code' => 'EX-07',
            'uses_hour_meter' => true,
            'current_hour_meter' => 1100,
            'service_interval_hours' => 250,
        ]);

        $this->actingAs($finance)
            ->post(route('maintenance.store'), [
                'equipment_id' => $equipment->id,
                'serviced_at' => today()->toDateString(),
                'meter_reading' => '1100.0',
                'description' => 'Ganti oli dan filter',
            ])
            ->assertRedirect(route('maintenance.index'));

        $this->assertDatabaseCount('maintenance_records', 1);
        $this->assertSame('1100.0', $equipment->fresh()->current_hour_meter);

        $workLog = WorkLog::factory()->create([
            'equipment_id' => $equipment->id,
            'user_id' => $operator->id,
            'work_date' => today()->toDateString(),
            'meter_start' => '1100.0',
            'meter_end' => '1350.0',
            'status' => WorkLog::STATUS_PENDING,
        ]);

        $this->post(route('work-logs.review', $workLog), ['status' => WorkLog::STATUS_APPROVED])
            ->assertRedirect(route('work-logs.index'));

        $this->get(route('maintenance.index'))
            ->assertOk()
            ->assertSee('Servis jatuh tempo')
            ->assertSee('1.350,0 jam');

        $this->get(route('dashboard'))
            ->assertOk()
            ->assertSee('Jadwal servis perlu ditindaklanjuti')
            ->assertSee('EX-07');

        $this->post(route('maintenance.store'), [
            'equipment_id' => $equipment->id,
            'serviced_at' => today()->toDateString(),
            'meter_reading' => '1350.0',
            'description' => 'Servis berkala selesai',
        ])->assertRedirect(route('maintenance.index'));

        $this->get(route('maintenance.index'))
            ->assertOk()
            ->assertSee('Dalam interval')
            ->assertDontSee('Servis jatuh tempo');

        $this->assertSame(2, MaintenanceRecord::query()->count());
        $this->assertSame(2, AuditLog::query()->where('event', 'maintenance.created')->count());
    }

    public function test_operators_cannot_manage_maintenance_records_and_service_meter_cannot_go_backwards(): void
    {
        $operator = User::factory()->create(['role' => 'operator']);
        $finance = User::factory()->create(['role' => 'finance']);
        $equipment = Equipment::factory()->create([
            'uses_hour_meter' => true,
            'current_hour_meter' => 500,
            'service_interval_hours' => 300,
        ]);

        $this->actingAs($operator)
            ->get(route('maintenance.index'))
            ->assertForbidden();

        $this->post(route('maintenance.store'), [
            'equipment_id' => $equipment->id,
            'serviced_at' => today()->toDateString(),
            'meter_reading' => '500',
            'description' => 'Tidak berwenang',
        ])->assertForbidden();

        $this->actingAs($finance)
            ->post(route('maintenance.store'), [
                'equipment_id' => $equipment->id,
                'serviced_at' => today()->toDateString(),
                'meter_reading' => '499.9',
                'description' => 'Pembacaan tidak valid',
            ])
            ->assertSessionHasErrors('meter_reading');

        $this->assertDatabaseCount('maintenance_records', 0);
    }
}

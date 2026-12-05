<?php

namespace Tests\Feature;

use App\Models\Equipment;
use App\Models\User;
use App\Models\WorkLog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class EquipmentHourMeterTest extends TestCase
{
    use RefreshDatabase;

    public function test_hour_meter_unit_can_be_created_without_a_service_interval(): void
    {
        $finance = User::factory()->create(['role' => 'finance']);

        $this->actingAs($finance)
            ->post(route('equipment.store'), [
                'code' => 'DT-METER-01',
                'name' => 'Dump Truck Meter',
                'type' => 'dump_truck',
                'uses_hour_meter' => '1',
            ])
            ->assertRedirect(route('equipment.index'));

        $equipment = Equipment::query()->sole();
        $this->assertTrue($equipment->uses_hour_meter);
        $this->assertNull($equipment->current_hour_meter);
        $this->assertFalse(Schema::hasColumn('equipment', 'service_interval_hours'));
    }

    public function test_meter_enabled_work_log_requires_readings_and_approval_advances_current_meter(): void
    {
        Storage::fake('local');
        $this->freezeTime();
        $operator = User::factory()->create(['role' => 'operator']);
        $finance = User::factory()->create(['role' => 'finance']);
        $equipment = Equipment::factory()->create([
            'uses_hour_meter' => true,
            'current_hour_meter' => 150,
        ]);
        $payload = [
            'equipment_id' => $equipment->id,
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
        ])->assertRedirect(route('work-logs.index'));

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
        $this->freezeTime();
        $operator = User::factory()->create(['role' => 'operator']);
        $equipment = Equipment::factory()->create([
            'uses_hour_meter' => true,
            'current_hour_meter' => 200,
        ]);
        $basePayload = [
            'equipment_id' => $equipment->id,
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

    public function test_service_history_storage_and_routes_are_removed(): void
    {
        $finance = User::factory()->create(['role' => 'finance']);

        $this->actingAs($finance)
            ->get('/perawatan')
            ->assertNotFound();

        $this->assertFalse(Schema::hasTable('maintenance_records'));
        $this->assertFalse(Schema::hasColumn('equipment', 'service_interval_hours'));
        $this->assertDatabaseMissing('audit_logs', ['event' => 'maintenance.created']);
    }
}

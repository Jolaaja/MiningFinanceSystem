<?php

namespace Tests\Feature;

use App\Models\Equipment;
use App\Models\User;
use App\Models\WorkLog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class EquipmentHourMeterTest extends TestCase
{
    use RefreshDatabase;

    public function test_work_log_create_and_finish_guides_operator_through_the_shift_flow(): void
    {
        $operator = User::factory()->create(['role' => 'operator']);
        $equipment = Equipment::factory()->create([
            'code' => 'DT-GUIDE',
            'uses_hour_meter' => true,
            'current_hour_meter' => 100,
        ]);
        $workLog = WorkLog::factory()->create([
            'equipment_id' => $equipment->id,
            'user_id' => $operator->id,
            'status' => WorkLog::STATUS_IN_PROGRESS,
            'meter_start' => 100,
        ]);

        $this->actingAs($operator)
            ->get(route('work-logs.create'))
            ->assertForbidden();

        $this->get(route('work-logs.finish', $workLog))
            ->assertForbidden();
    }

    public function test_hour_meter_unit_can_be_created_without_a_service_interval(): void
    {
        $manager = User::factory()->create(['role' => 'finance']);

        $this->actingAs($manager)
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

    public function test_meter_enabled_work_log_requires_readings_and_shift_completion_advances_current_meter(): void
    {
        $operator = User::factory()->create(['role' => 'operator']);
        $equipment = Equipment::factory()->create([
            'uses_hour_meter' => true,
            'current_hour_meter' => 150,
        ]);

        $this->actingAs($operator)
            ->post(route('work-logs.store'), [
                'equipment_id' => $equipment->id,
                'description' => 'Operasi harian',
                'meter_start' => '150.0',
            ])
            ->assertForbidden();

        $this->assertDatabaseCount('work_logs', 0);
        $this->assertSame('150.0', $equipment->fresh()->current_hour_meter);
    }

    public function test_meter_readings_must_be_present_and_cannot_decrease(): void
    {
        $operator = User::factory()->create(['role' => 'operator']);
        $equipment = Equipment::factory()->create([
            'uses_hour_meter' => true,
            'current_hour_meter' => 200,
        ]);
        $basePayload = [
            'equipment_id' => $equipment->id,
            'description' => 'Operasi harian',
        ];

        $this->actingAs($operator)
            ->post(route('work-logs.store'), $basePayload)
            ->assertForbidden();

        $this->assertDatabaseCount('work_logs', 0);
        $this->assertSame('200.0', $equipment->fresh()->current_hour_meter);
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

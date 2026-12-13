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
            ->assertOk()
            ->assertSeeText('Cara mencatat aktivitas alat')
            ->assertSeeText('Shortcut aktivitas');

        $this->get(route('work-logs.finish', $workLog))
            ->assertOk()
            ->assertSeeText('Cara menyelesaikan shift')
            ->assertSeeText('Hour meter selesai');
    }

    public function test_hour_meter_unit_can_be_created_without_a_service_interval(): void
    {
        $manager = User::factory()->create(['role' => 'operator']);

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
        Storage::fake('local');
        $this->travelTo('2026-12-05 07:00:00');
        $operator = User::factory()->create(['role' => 'operator']);
        $finance = User::factory()->create(['role' => 'finance']);
        $equipment = Equipment::factory()->create([
            'uses_hour_meter' => true,
            'current_hour_meter' => 150,
        ]);
        $payload = [
            'equipment_id' => $equipment->id,
            'description' => 'Operasi harian',
            'meter_start' => '150.0',
        ];

        $this->actingAs($operator)
            ->post(route('work-logs.store'), [
                ...$payload,
                'meter_start' => '149.0',
            ])
            ->assertSessionHasErrors('meter_start');

        $this->post(route('work-logs.store'), $payload)
            ->assertRedirect(route('work-logs.index'));

        $workLog = WorkLog::query()->sole();
        $this->assertSame(WorkLog::STATUS_IN_PROGRESS, $workLog->status);
        $this->assertSame('150.0', $workLog->meter_start);
        $this->assertNull($workLog->meter_end);
        $this->assertSame('150.0', $equipment->fresh()->current_hour_meter);

        $this->travelTo('2026-12-05 17:00:00');
        $this->post(route('work-logs.finish.store', $workLog), [
            'meter_end' => '151.5',
            'evidence' => UploadedFile::fake()->image('valid-meter.png'),
        ])->assertRedirect(route('work-logs.index'));

        $workLog->refresh();
        $this->assertSame(WorkLog::STATUS_APPROVED, $workLog->status);
        $this->assertSame('151.5', $workLog->meter_end);

        $this->actingAs($finance)
            ->post(route('work-logs.review', $workLog), ['status' => WorkLog::STATUS_APPROVED])
            ->assertForbidden();

        $this->assertSame('151.5', $equipment->fresh()->current_hour_meter);
        $this->assertDatabaseHas('audit_logs', [
            'actor_id' => $operator->id,
            'event' => 'equipment.meter_updated',
            'auditable_type' => Equipment::class,
            'auditable_id' => $equipment->id,
        ]);
        $this->assertDatabaseHas('audit_logs', [
            'actor_id' => $operator->id,
            'event' => 'work_log.auto_approved',
            'auditable_type' => WorkLog::class,
            'auditable_id' => $workLog->id,
        ]);
    }

    public function test_meter_readings_must_be_present_and_cannot_decrease(): void
    {
        Storage::fake('local');
        $this->travelTo('2026-12-05 07:00:00');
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
            ->assertSessionHasErrors('meter_start');

        $this->post(route('work-logs.store'), [
            ...$basePayload,
            'meter_start' => '199.9',
        ])->assertSessionHasErrors('meter_start');

        $this->post(route('work-logs.store'), [
            ...$basePayload,
            'meter_start' => '201',
        ])->assertRedirect(route('work-logs.index'));

        $workLog = WorkLog::query()->sole();
        $this->post(route('work-logs.finish.store', $workLog), [
            'evidence' => UploadedFile::fake()->image('missing-end.png'),
        ])->assertSessionHasErrors('meter_end');

        $this->post(route('work-logs.finish.store', $workLog), [
            'meter_end' => '200.5',
            'evidence' => UploadedFile::fake()->image('decreased-end.png'),
        ])->assertSessionHasErrors('meter_end');

        $this->assertSame(WorkLog::STATUS_IN_PROGRESS, $workLog->fresh()->status);
        $this->assertNull($workLog->fresh()->evidence_path);
        Storage::disk('local')->assertEmpty();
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

<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Delivery;
use App\Models\Equipment;
use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\WorkLog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MasterDataManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_manager_can_update_and_deactivate_vehicles_without_changing_trip_history(): void
    {
        $finance = User::factory()->create(['role' => 'finance']);
        $manager = User::factory()->create(['role' => 'finance']);

        $this->actingAs($manager)
            ->post(route('vehicles.store'), [
                'vehicle_type' => Delivery::VEHICLE_DUMP_TRUCK,
                'plate_number' => ' kt 1234 ab ',
            ])
            ->assertRedirect(route('vehicles.index'));
        $this->actingAs($finance)->get(route('vehicles.index'))->assertOk();

        $vehicle = Vehicle::query()->sole();
        $this->assertSame('KT 1234 AB', $vehicle->plate_number);
        $this->assertTrue($vehicle->is_active);

        $this->actingAs($manager)
            ->get(route('vehicles.index'))
            ->assertOk()
            ->assertSee('Master kendaraan')
            ->assertSee('KT 1234 AB')
            ->assertSee('snapshot perjalanan lama');

        $delivery = Delivery::factory()->create([
            'vehicle_id' => $vehicle->id,
            'vehicle_type' => Delivery::VEHICLE_DUMP_TRUCK,
            'vehicle_plate' => 'KT 1234 AB',
        ]);

        $this->actingAs($manager)
            ->patch(route('vehicles.update', $vehicle), [
                'vehicle_type' => Delivery::VEHICLE_COLT_DIESEL,
                'plate_number' => 'KT 4321 BA',
                'is_active' => '0',
            ])->assertRedirect(route('vehicles.index'));

        $vehicle->refresh();
        $delivery->refresh();

        $this->assertSame(Delivery::VEHICLE_COLT_DIESEL, $vehicle->vehicle_type);
        $this->assertSame('KT 4321 BA', $vehicle->plate_number);
        $this->assertFalse($vehicle->is_active);
        $this->assertSame($vehicle->id, $delivery->vehicle_id);
        $this->assertSame(Delivery::VEHICLE_DUMP_TRUCK, $delivery->vehicle_type);
        $this->assertSame('KT 1234 AB', $delivery->vehicle_plate);

        $logs = AuditLog::query()->where('auditable_type', Vehicle::class)->orderBy('id')->get();
        $this->assertSame(2, $logs->count());
        $this->assertSame('vehicle.created', $logs[0]->event);
        $this->assertSame('vehicle.updated', $logs[1]->event);
        $this->assertSame('KT 1234 AB', $logs[1]->changes['plate_number']['old']);
        $this->assertSame('KT 4321 BA', $logs[1]->changes['plate_number']['new']);
        $this->assertFalse($logs[1]->changes['is_active']['new']);
    }

    public function test_manager_vehicle_and_equipment_indexes_guide_and_filter_by_status(): void
    {
        $manager = User::factory()->create(['role' => 'finance']);
        Vehicle::factory()->create(['is_active' => true, 'plate_number' => 'KT 1111 AA']);
        Vehicle::factory()->create(['is_active' => false, 'plate_number' => 'KT 2222 BB']);
        Equipment::factory()->create(['is_active' => true, 'uses_hour_meter' => true, 'code' => 'DT-11']);
        Equipment::factory()->create(['is_active' => false, 'uses_hour_meter' => false, 'code' => 'EX-22']);

        $this->actingAs($manager)
            ->get(route('vehicles.index'))
            ->assertOk()
            ->assertSeeText('Cara memakai Master Kendaraan')
            ->assertSeeText('Shortcut kendaraan')
            ->assertViewHas('statusCounts', [
                'all' => 2,
                'active' => 1,
                'inactive' => 1,
            ]);

        $this->get(route('vehicles.index', ['status' => 'inactive']))
            ->assertOk()
            ->assertViewHas('vehicles', fn ($vehicles): bool => $vehicles->total() === 1);

        $this->actingAs($manager)
            ->get(route('equipment.index'))
            ->assertOk()
            ->assertSeeText('Cara memakai Master Unit')
            ->assertSeeText('Shortcut unit')
            ->assertViewHas('statusCounts', [
                'all' => 2,
                'active' => 1,
                'inactive' => 1,
                'meter' => 1,
            ]);

        $this->get(route('equipment.index', ['status' => 'meter']))
            ->assertOk()
            ->assertViewHas('equipment', fn ($equipment): bool => $equipment->total() === 1);

        $this->get(route('equipment.index', ['status' => 'invalid']))
            ->assertSessionHasErrors('status');
    }

    public function test_category_index_guides_and_filters_by_status(): void
    {
        $finance = User::factory()->create(['role' => 'finance']);
        ExpenseCategory::factory()->create(['name' => 'BBM Aktif', 'is_active' => true]);
        ExpenseCategory::factory()->create(['name' => 'Sewa Nonaktif', 'is_active' => false]);

        $this->actingAs($finance)
            ->get(route('expense-categories.index'))
            ->assertOk()
            ->assertSeeText('Cara memakai Kategori Biaya')
            ->assertSeeText('Shortcut kategori')
            ->assertViewHas('statusCounts', [
                'all' => 9,
                'active' => 8,
                'inactive' => 1,
            ]);

        $this->get(route('expense-categories.index', ['status' => 'inactive']))
            ->assertOk()
            ->assertViewHas('categories', fn ($categories): bool => $categories->total() === 1);

        $this->get(route('expense-categories.index', ['status' => 'invalid']))
            ->assertSessionHasErrors('status');
    }

    public function test_manager_can_update_and_deactivate_equipment_without_losing_history(): void
    {
        $finance = User::factory()->create(['role' => 'finance']);
        $manager = User::factory()->create(['role' => 'finance']);
        $equipment = Equipment::factory()->create([
            'code' => 'DT-01',
            'name' => 'Dump Truck Lama',
        ]);
        $expense = Expense::factory()->create(['equipment_id' => $equipment->id]);
        $workLog = WorkLog::factory()->create(['equipment_id' => $equipment->id]);

        $this->actingAs($manager)
            ->get(route('equipment.index'))
            ->assertOk()
            ->assertSee('Nonaktifkan unit daripada menghapusnya')
            ->assertSee('Edit unit');
        $this->actingAs($finance)->get(route('equipment.index'))->assertOk();

        $this->actingAs($manager)
            ->patch(route('equipment.update', $equipment), [
                'code' => 'DT-01',
                'name' => 'Dump Truck 01',
                'type' => 'dump_truck',
                'plate_number' => 'KT 1234 AB',
                'is_active' => '0',
                'uses_hour_meter' => '0',
            ])->assertRedirect(route('equipment.index'));

        $equipment->refresh();
        $this->assertSame('Dump Truck 01', $equipment->name);
        $this->assertFalse((bool) $equipment->is_active);
        $this->assertSame($equipment->id, $expense->fresh()->equipment_id);
        $this->assertSame($equipment->id, $workLog->fresh()->equipment_id);

        $audit = AuditLog::query()->where('event', 'equipment.updated')->sole();
        $this->assertSame('Dump Truck Lama', $audit->changes['name']['old']);
        $this->assertSame('Dump Truck 01', $audit->changes['name']['new']);
        $this->assertFalse($audit->changes['is_active']['new']);
    }

    public function test_finance_can_create_rename_and_deactivate_a_category_without_deleting_its_transactions(): void
    {
        $finance = User::factory()->create(['role' => 'finance']);

        $this->actingAs($finance)
            ->post(route('expense-categories.store'), ['name' => 'Bahan Bakar'])
            ->assertRedirect(route('expense-categories.index'));

        $category = ExpenseCategory::query()->where('slug', 'bahan-bakar')->sole();
        $expense = Expense::factory()->create(['expense_category_id' => $category->id]);

        $this->patch(route('expense-categories.update', $category), [
            'name' => 'BBM dan Pelumas',
            'is_active' => '0',
        ])->assertRedirect(route('expense-categories.index'));

        $category->refresh();
        $this->assertSame('BBM dan Pelumas', $category->name);
        $this->assertFalse((bool) $category->is_active);
        $this->assertSame($category->id, $expense->fresh()->expense_category_id);

        $this->get(route('expense-categories.index'))
            ->assertOk()
            ->assertSee('1 transaksi terkait')
            ->assertSee('Perubahan tetap tercatat di riwayat aktivitas.');

        $logs = AuditLog::query()->where('auditable_type', ExpenseCategory::class)->orderBy('id')->get();
        $this->assertSame(2, $logs->count());
        $this->assertSame('expense_category.created', $logs[0]->event);
        $this->assertSame('expense_category.updated', $logs[1]->event);
        $this->assertSame('Bahan Bakar', $logs[1]->changes['name']['old']);
        $this->assertSame('BBM dan Pelumas', $logs[1]->changes['name']['new']);
    }

    public function test_duplicate_equipment_codes_and_category_names_are_rejected(): void
    {
        $manager = User::factory()->create(['role' => 'finance']);
        $finance = User::factory()->create(['role' => 'finance']);
        $firstEquipment = Equipment::factory()->create(['code' => 'DT-01']);
        $secondEquipment = Equipment::factory()->create(['code' => 'DT-02']);
        $category = ExpenseCategory::factory()->create(['name' => 'Bahan Bakar']);

        $this->actingAs($manager)
            ->patch(route('equipment.update', $secondEquipment), [
                'code' => $firstEquipment->code,
                'name' => 'Unit Kedua',
                'type' => 'dump_truck',
                'plate_number' => '',
                'is_active' => '1',
                'uses_hour_meter' => '0',
            ])
            ->assertSessionHasErrors('code');

        $this->actingAs($finance)
            ->post(route('expense-categories.store'), ['name' => $category->name])
            ->assertSessionHasErrors('name');

        $this->assertSame('DT-02', $secondEquipment->fresh()->code);
        $this->assertSame(1, ExpenseCategory::query()->where('name', 'Bahan Bakar')->count());
    }

    public function test_vehicle_plate_numbers_are_normalized_before_duplicate_validation(): void
    {
        $manager = User::factory()->create(['role' => 'finance']);
        Vehicle::factory()->create(['plate_number' => 'KT 1234 AB']);

        $this->actingAs($manager)
            ->post(route('vehicles.store'), [
                'vehicle_type' => Delivery::VEHICLE_DUMP_TRUCK,
                'plate_number' => 'kt 1234 ab',
            ])
            ->assertSessionHasErrors('plate_number');

        $this->assertDatabaseCount('vehicles', 1);
    }

    public function test_manager_and_finance_have_separate_master_data_permissions(): void
    {
        $director = User::factory()->create(['role' => 'owner']);
        $operator = User::factory()->create(['role' => 'operator']);
        $finance = User::factory()->create(['role' => 'finance']);
        $equipment = Equipment::factory()->create();
        $category = ExpenseCategory::factory()->create();
        $vehicle = Vehicle::factory()->create();

        $this->actingAs($director)
            ->get(route('equipment.index'))
            ->assertForbidden();

        $this->get(route('vehicles.index'))->assertForbidden();

        $this->post(route('vehicles.store'), [
            'vehicle_type' => Delivery::VEHICLE_DUMP_TRUCK,
            'plate_number' => 'KT 1234 AB',
        ])->assertForbidden();

        $this->patch(route('equipment.update', $equipment), [
            'code' => $equipment->code,
            'name' => $equipment->name,
            'type' => $equipment->type,
            'plate_number' => $equipment->plate_number ?? '',
            'is_active' => '0',
            'uses_hour_meter' => '0',
        ])->assertForbidden();

        $this->assertTrue((bool) $equipment->fresh()->is_active);

        $this->actingAs($operator)
            ->get(route('equipment.index'))
            ->assertForbidden();

        $this->get(route('vehicles.index'))->assertForbidden();

        $this->actingAs($finance)
            ->get(route('expense-categories.index'))
            ->assertOk();

        $this->actingAs($operator)
            ->get(route('expense-categories.index'))
            ->assertForbidden();

        $this->patch(route('vehicles.update', $vehicle), [
            'vehicle_type' => $vehicle->vehicle_type,
            'plate_number' => $vehicle->plate_number,
            'is_active' => '0',
        ])->assertForbidden();

        $this->patch(route('equipment.update', $equipment), [
            'code' => $equipment->code,
            'name' => $equipment->name,
            'type' => $equipment->type,
            'plate_number' => $equipment->plate_number ?? '',
            'is_active' => '0',
            'uses_hour_meter' => '0',
        ])->assertForbidden();

        $this->actingAs($finance)->patch(route('vehicles.update', $vehicle), [
            'vehicle_type' => $vehicle->vehicle_type,
            'plate_number' => $vehicle->plate_number,
            'is_active' => '0',
        ])->assertRedirect(route('vehicles.index'));

        $this->patch(route('equipment.update', $equipment), [
            'code' => $equipment->code,
            'name' => $equipment->name,
            'type' => $equipment->type,
            'plate_number' => $equipment->plate_number ?? '',
            'is_active' => '0',
            'uses_hour_meter' => '0',
        ])->assertRedirect(route('equipment.index'));

        $this->patch(route('expense-categories.update', $category), [
            'name' => $category->name,
            'is_active' => '0',
        ])->assertRedirect(route('expense-categories.index'));

        auth()->logout();
        $this->get(route('equipment.index'))->assertRedirect(route('login'));
        $this->get(route('vehicles.index'))->assertRedirect(route('login'));
    }
}

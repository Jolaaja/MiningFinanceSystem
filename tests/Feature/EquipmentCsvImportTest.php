<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Equipment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

class EquipmentCsvImportTest extends TestCase
{
    use RefreshDatabase;

    public function test_manager_can_preview_and_import_new_equipment_from_csv(): void
    {
        $manager = User::factory()->create(['role' => 'operator']);
        $csv = "\xEF\xBB\xBFcode,name,type,plate_number,uses_hour_meter\r\n"
            ."DT-CSV-01,\"Dump Truck, Unit 1\",dump_truck,KT 1111 AB,1\r\n"
            ."EX-CSV-02,Excavator,excavator,,0\r\n";

        $this->actingAs($manager)
            ->get(route('equipment.import-template'))
            ->assertDownload('template-unit.csv');

        $previewResponse = $this->post(route('equipment.import.preview'), [
            'equipment_csv' => UploadedFile::fake()->createWithContent('equipment.csv', $csv),
        ]);

        $previewResponse->assertOk()
            ->assertSee('Dump Truck, Unit 1')
            ->assertSeeText('Cara memeriksa pratinjau import')
            ->assertSeeText('Shortcut import unit')
            ->assertSee('Siap diimpor');
        $previewResponse->assertSessionHas('equipment_import_preview');
        $this->assertDatabaseCount('equipment', 0);

        $preview = session('equipment_import_preview');
        $this->post(route('equipment.import'), [
            'preview_token' => $preview['token'],
        ])->assertRedirect(route('equipment.index'))
            ->assertSessionHas('success', '2 unit berhasil diimpor dari CSV.');

        $dumpTruck = Equipment::query()->where('code', 'DT-CSV-01')->sole();
        $excavator = Equipment::query()->where('code', 'EX-CSV-02')->sole();
        $this->assertSame('Dump Truck, Unit 1', $dumpTruck->name);
        $this->assertTrue((bool) $dumpTruck->uses_hour_meter);
        $this->assertNull($dumpTruck->current_hour_meter);
        $this->assertFalse((bool) $excavator->uses_hour_meter);
        $this->assertTrue((bool) $dumpTruck->is_active);
        $this->assertSame(2, AuditLog::query()->where('event', 'equipment.created')->count());
    }

    public function test_preview_rejects_existing_and_repeated_codes_without_importing_any_rows(): void
    {
        $manager = User::factory()->create(['role' => 'operator']);
        Equipment::factory()->create(['code' => 'DT-EXIST']);
        $csv = "code,name,type,plate_number,uses_hour_meter\n"
            ."DT-EXIST,Existing unit,dump_truck,,0\n"
            ."DT-NEW,New unit,excavator,,0\n"
            ."DT-NEW,Repeated unit,loader,,0\n";

        $response = $this->actingAs($manager)
            ->post(route('equipment.import.preview'), [
                'equipment_csv' => UploadedFile::fake()->createWithContent('equipment.csv', $csv),
            ]);

        $response->assertOk()
            ->assertSee('Kode unit sudah terdaftar')
            ->assertSee('Kode unit muncul lebih dari sekali')
            ->assertSee('Perbaiki kesalahan di atas sebelum mengimpor.');
        $this->assertSame(false, session()->has('equipment_import_preview'));
        $this->assertDatabaseCount('equipment', 1);
        $this->assertDatabaseCount('audit_logs', 0);
    }

    public function test_preview_rejects_the_removed_service_interval_column(): void
    {
        $manager = User::factory()->create(['role' => 'operator']);
        $csv = "code,name,type,plate_number,uses_hour_meter,service_interval_hours\n"
            ."EX-METER,Excavator,excavator,KT 9876 AB,1,250\n";

        $this->actingAs($manager)
            ->post(route('equipment.import.preview'), [
                'equipment_csv' => UploadedFile::fake()->createWithContent('equipment.csv', $csv),
            ])
            ->assertOk()
            ->assertSee('Kolom tidak dikenal: service_interval_hours.');

        $this->assertDatabaseCount('equipment', 0);
        $this->assertSame(false, session()->has('equipment_import_preview'));
    }

    public function test_preview_accepts_semicolon_delimited_csv(): void
    {
        $manager = User::factory()->create(['role' => 'operator']);
        $csv = "code;name;type;plate_number;uses_hour_meter\n"
            ."DT-SEMICOLON;Dump Truck;dump_truck;KT 1234 AB;0\n";

        $this->actingAs($manager)
            ->post(route('equipment.import.preview'), [
                'equipment_csv' => UploadedFile::fake()->createWithContent('equipment.csv', $csv),
            ])
            ->assertOk()
            ->assertSee('DT-SEMICOLON')
            ->assertSee('Siap diimpor');

        $this->assertDatabaseCount('equipment', 0);
        $this->assertTrue(session()->has('equipment_import_preview'));
    }

    public function test_preview_rejects_files_with_more_than_two_hundred_units(): void
    {
        $manager = User::factory()->create(['role' => 'operator']);
        $rows = ['code,name,type,plate_number,uses_hour_meter'];

        for ($row = 1; $row <= 201; $row++) {
            $rows[] = "DT-{$row},Dump Truck {$row},dump_truck,,0";
        }

        $this->actingAs($manager)
            ->post(route('equipment.import.preview'), [
                'equipment_csv' => UploadedFile::fake()->createWithContent('equipment.csv', implode("\n", $rows)),
            ])
            ->assertOk()
            ->assertSee('File hanya boleh berisi maksimal 200 unit per impor.');

        $this->assertDatabaseCount('equipment', 0);
        $this->assertFalse(session()->has('equipment_import_preview'));
    }

    public function test_only_field_managers_can_access_import_routes_and_expired_previews_cannot_be_committed(): void
    {
        $operator = User::factory()->create(['role' => 'operator']);
        $finance = User::factory()->create(['role' => 'finance']);
        $csv = "code,name,type,plate_number,uses_hour_meter\n"
            ."DT-CSV-01,Dump Truck,dump_truck,,0\n";

        $this->actingAs($operator)
            ->get(route('equipment.import-template'))
            ->assertDownload('template-unit.csv');

        $this->post(route('equipment.import.preview'), [
            'equipment_csv' => UploadedFile::fake()->createWithContent('equipment.csv', $csv),
        ])->assertOk();

        $this->actingAs($finance)
            ->get(route('equipment.import-template'))
            ->assertForbidden();

        $this->post(route('equipment.import.preview'), [
            'equipment_csv' => UploadedFile::fake()->createWithContent('equipment.csv', $csv),
        ])->assertForbidden();

        $this->actingAs($operator)
            ->post(route('equipment.import.preview'), [
                'equipment_csv' => UploadedFile::fake()->createWithContent('equipment.csv', $csv),
            ])
            ->assertOk();
        $preview = session('equipment_import_preview');
        $preview['expires_at'] = now()->subMinute()->timestamp;
        session(['equipment_import_preview' => $preview]);

        $this->post(route('equipment.import'), [
            'preview_token' => $preview['token'],
        ])->assertRedirect(route('equipment.index'))
            ->assertSessionHasErrors('equipment_import');

        $this->assertDatabaseCount('equipment', 0);
    }
}

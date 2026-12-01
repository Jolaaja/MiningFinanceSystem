<?php

namespace App\Http\Controllers;

use App\Models\Equipment;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class EquipmentController extends Controller
{
    public function index(): View
    {
        return view('equipment.index', [
            'equipment' => Equipment::query()->orderBy('code')->paginate(15),
            'types' => $this->types(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'code' => ['required', 'string', 'max:30', 'unique:equipment,code'],
            'name' => ['required', 'string', 'max:120'],
            'type' => ['required', Rule::in(array_keys($this->types()))],
            'plate_number' => ['nullable', 'string', 'max:30'],
        ]);

        Equipment::create($validated);

        return redirect()->route('equipment.index')->with('success', 'Unit berhasil ditambahkan.');
    }

    /**
     * @return array<string, string>
     */
    private function types(): array
    {
        return [
            'dump_truck' => 'Dump truck',
            'excavator' => 'Excavator',
            'loader' => 'Loader',
            'other' => 'Lainnya',
        ];
    }
}

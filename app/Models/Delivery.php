<?php

namespace App\Models;

use Database\Factories\DeliveryFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphMany;

#[Fillable([
    'delivery_order_id',
    'submitted_by',
    'delivery_date',
    'vehicle_id',
    'vehicle_plate',
    'vehicle_type',
    'driver_name',
    'loaded_quantity',
    'unloaded_quantity',
    'quantity_unit',
    'revenue_trigger',
    'unit_price',
    'billable_quantity',
    'revenue_amount',
    'ticket_reference',
    'ticket_evidence_path',
    'ticket_evidence_captured_at',
    'departure_evidence_path',
    'departure_evidence_captured_at',
    'arrival_evidence_path',
    'arrival_evidence_captured_at',
    'unloading_evidence_path',
    'unloading_evidence_captured_at',
    'note',
    'status',
    'reviewed_by',
    'reviewed_at',
    'review_note',
])]
class Delivery extends Model
{
    public const STATUS_IN_PROGRESS = 'in_progress';

    public const STATUS_PENDING = 'pending';

    public const STATUS_APPROVED = 'approved';

    public const STATUS_REJECTED = 'rejected';

    public const VEHICLE_DUMP_TRUCK = 'dump_truck';

    public const VEHICLE_COLT_DIESEL = 'colt_diesel';

    /** @use HasFactory<DeliveryFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return [
            'delivery_date' => 'date',
            'loaded_quantity' => 'decimal:2',
            'unloaded_quantity' => 'decimal:2',
            'billable_quantity' => 'decimal:2',
            'unit_price' => 'integer',
            'revenue_amount' => 'integer',
            'ticket_evidence_captured_at' => 'datetime',
            'departure_evidence_captured_at' => 'datetime',
            'arrival_evidence_captured_at' => 'datetime',
            'unloading_evidence_captured_at' => 'datetime',
            'reviewed_at' => 'datetime',
        ];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(DeliveryOrder::class, 'delivery_order_id');
    }

    public function submitter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'submitted_by');
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    public function vehicle(): BelongsTo
    {
        return $this->belongsTo(Vehicle::class);
    }

    public function photoEvidences(): MorphMany
    {
        return $this->morphMany(PhotoEvidence::class, 'evidenceable');
    }

    public function vehicleTypeLabel(): string
    {
        if ($this->vehicle_type === null) {
            return 'Belum ditentukan';
        }

        return self::vehicleTypes()[$this->vehicle_type] ?? 'Belum ditentukan';
    }

    /**
     * @return array<string, string>
     */
    public static function vehicleTypes(): array
    {
        return [
            self::VEHICLE_DUMP_TRUCK => 'Dump Truck (DT)',
            self::VEHICLE_COLT_DIESEL => 'Colt Diesel (CD)',
        ];
    }
}

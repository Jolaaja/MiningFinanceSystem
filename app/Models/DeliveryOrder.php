<?php

namespace App\Models;

use Database\Factories\DeliveryOrderFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'customer_name',
    'material_name',
    'destination',
    'order_date',
    'ordered_quantity',
    'quantity_unit',
    'unit_price',
    'revenue_trigger',
    'created_by',
])]
class DeliveryOrder extends Model
{
    public const UNIT_TON = 'ton';

    public const UNIT_CUBIC_METER = 'm3';

    public const UNIT_TRIP = 'ritase';

    public const BILLING_ACCEPTED_UNLOAD = 'accepted_unload';

    public const BILLING_LOADED_DISPATCH = 'loaded_dispatch';

    public const BILLING_MANUAL = 'manual_confirmation';

    /** @use HasFactory<DeliveryOrderFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return [
            'order_date' => 'date',
            'ordered_quantity' => 'decimal:2',
            'unit_price' => 'integer',
        ];
    }

    public function deliveries(): HasMany
    {
        return $this->hasMany(Delivery::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(DeliveryOrderPayment::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function orderNumber(): string
    {
        return 'PS-'.str_pad((string) $this->getKey(), 6, '0', STR_PAD_LEFT);
    }

    public function unitLabel(): string
    {
        return match ($this->quantity_unit) {
            self::UNIT_TON => 'ton',
            self::UNIT_CUBIC_METER => 'm³',
            self::UNIT_TRIP => 'ritase',
            default => $this->quantity_unit,
        };
    }
}

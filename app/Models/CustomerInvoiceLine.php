<?php

namespace App\Models;

use Database\Factories\CustomerInvoiceLineFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'customer_invoice_id',
    'delivery_id',
    'vehicle_visit_id',
    'description',
    'delivery_date',
    'vehicle_plate',
    'driver_name',
    'billable_quantity',
    'quantity_unit',
    'unit_price',
    'amount',
    'ticket_reference',
])]
class CustomerInvoiceLine extends Model
{
    /** @use HasFactory<CustomerInvoiceLineFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return [
            'delivery_date' => 'date',
            'billable_quantity' => 'decimal:2',
            'unit_price' => 'integer',
            'amount' => 'integer',
        ];
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(CustomerInvoice::class, 'customer_invoice_id');
    }

    public function delivery(): BelongsTo
    {
        return $this->belongsTo(Delivery::class);
    }

    public function vehicleVisit(): BelongsTo
    {
        return $this->belongsTo(VehicleVisit::class);
    }
}

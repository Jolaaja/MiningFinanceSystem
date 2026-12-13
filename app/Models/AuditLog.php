<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use LogicException;

#[Fillable(['actor_id', 'event', 'auditable_type', 'auditable_id', 'summary', 'changes'])]
class AuditLog extends Model
{
    public function eventLabel(): string
    {
        return match ($this->event) {
            'delivery.started' => 'Perjalanan muat-bongkar dimulai',
            'delivery.arrived' => 'Foto kedatangan muat-bongkar dicatat',
            'monthly_budget.created' => 'Anggaran kategori dibuat',
            'monthly_budget.updated' => 'Anggaran kategori diperbarui',
            'photo_evidence.updated' => 'Bukti foto diperbarui',
            'delivery.submitted' => 'Catatan muat-bongkar dikirim',
            'delivery.reviewed' => 'Catatan muat-bongkar diperiksa',
            'delivery.completed' => 'Perjalanan muat-bongkar diselesaikan',
            'delivery.resubmitted' => 'Perjalanan diajukan ulang untuk verifikasi',
            'delivery.evidence_updated' => 'Foto bukti perjalanan diperbarui',
            'delivery_order.created' => 'Pesanan muatan pasir dibuat',
            'delivery_order.updated' => 'Pesanan muatan pasir diperbarui',
            'delivery_order.deleted' => 'Pesanan muatan pasir dihapus',
            'delivery_order.payment_recorded' => 'Pembayaran pesanan dicatat',
            'customer_invoice.created' => 'Invoice customer dibuat',
            'customer_invoice.payment_recorded' => 'Pembayaran invoice dicatat',
            'customer_invoice.payment_allocation_updated' => 'Alokasi pembayaran invoice diperbarui',
            'equipment.created' => 'Unit ditambahkan',
            'equipment.updated' => 'Data unit diperbarui',
            'equipment.meter_updated' => 'Meter jam kerja unit diperbarui',
            'expense_category.created' => 'Kategori biaya dibuat',
            'expense_category.updated' => 'Kategori biaya diperbarui',
            'expense.updated' => 'Pengajuan pengeluaran diperbarui',
            'expense.submitted' => 'Pengeluaran diajukan',
            'expense.resubmitted' => 'Pengeluaran diajukan ulang',
            'expense.reviewed' => 'Pengajuan pengeluaran diperiksa',
            'expense.paid' => 'Pembayaran pengeluaran dicatat',
            'fund_request.submitted' => 'Permintaan dana operasional diajukan',
            'fund_request.reviewed' => 'Permintaan dana operasional diperiksa',
            'fund_request.disbursed' => 'Dana operasional dicairkan',
            'fund_request.settlement_submitted' => 'Pertanggungjawaban dana dikirim',
            'fund_request.settled' => 'Pertanggungjawaban dana diverifikasi dan ditutup',
            'other_income.submitted' => 'Pemasukan di luar pesanan diajukan',
            'other_income.reviewed' => 'Pemasukan di luar pesanan ditinjau',
            'employee.created' => 'Data karyawan dibuat',
            'employee.updated' => 'Data karyawan diperbarui',
            'payroll.created' => 'Penggajian bulanan dibuat',
            'payroll.updated' => 'Rincian penggajian diperbarui',
            'payroll.paid' => 'Pembayaran penggajian dicatat',
            'payout_account.updated' => 'Rekening pencairan diperbarui',
            'user.created' => 'Akun pengguna dibuat',
            'user.deleted' => 'Akun pengguna dihapus',
            'user.updated' => 'Pengaturan akun diperbarui',
            'work_log.updated' => 'Pengajuan aktivitas alat diperbarui',
            'work_log.submitted' => 'Aktivitas alat diajukan',
            'work_log.resubmitted' => 'Aktivitas alat diajukan ulang',
            'work_log.auto_approved' => 'Aktivitas alat disetujui otomatis',
            'work_log.reviewed' => 'Pengajuan aktivitas alat diperiksa',
            default => 'Aktivitas lainnya',
        };
    }

    protected function casts(): array
    {
        return [
            'changes' => 'array',
        ];
    }

    protected static function booted(): void
    {
        static::updating(function (): never {
            throw new LogicException('Audit records are immutable.');
        });

        static::deleting(function (): never {
            throw new LogicException('Audit records are immutable.');
        });
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }

    public function auditable(): MorphTo
    {
        return $this->morphTo();
    }
}

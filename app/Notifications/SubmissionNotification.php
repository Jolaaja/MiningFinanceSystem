<?php

namespace App\Notifications;

use App\Models\Delivery;
use App\Models\Expense;
use App\Models\FundRequest;
use App\Models\WorkLog;
use Illuminate\Notifications\Notification;

class SubmissionNotification extends Notification
{
    public function __construct(
        public readonly string $subject,
        public readonly int $subjectId,
        public readonly string $status,
        public readonly string $title,
        public readonly string $message,
    ) {}

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toDatabase(object $notifiable): array
    {
        return [
            'subject' => $this->subject,
            'subject_id' => $this->subjectId,
            'status' => $this->status,
            'title' => $this->title,
            'message' => $this->message,
        ];
    }

    public static function expenseSubmitted(Expense $expense, string $submitterName): self
    {
        return new self(
            'expense',
            $expense->id,
            Expense::STATUS_PENDING,
            'Pengeluaran baru perlu ditinjau',
            $submitterName.' mengajukan pengeluaran Rp '.number_format($expense->amount, 0, ',', '.').'.',
        );
    }

    public static function expenseUpdated(Expense $expense, string $submitterName): self
    {
        return new self(
            'expense',
            $expense->id,
            Expense::STATUS_PENDING,
            'Pengeluaran diperbarui, perlu ditinjau',
            $submitterName.' memperbarui pengajuan pengeluaran Rp '.number_format($expense->amount, 0, ',', '.').'.',
        );
    }

    public static function workLogSubmitted(WorkLog $workLog, string $submitterName, string $equipmentCode): self
    {
        return new self(
            'work_log',
            $workLog->id,
            WorkLog::STATUS_PENDING,
            'Aktivitas alat baru perlu ditinjau',
            $submitterName.' mengirim aktivitas '.$equipmentCode.' untuk tanggal '.$workLog->work_date->format('d M Y').'.',
        );
    }

    public static function workLogUpdated(WorkLog $workLog, string $submitterName, string $equipmentCode): self
    {
        return new self(
            'work_log',
            $workLog->id,
            WorkLog::STATUS_PENDING,
            'Aktivitas alat diperbarui, perlu ditinjau',
            $submitterName.' memperbarui aktivitas '.$equipmentCode.' untuk tanggal '.$workLog->work_date->format('d M Y').'.',
        );
    }

    public static function deliverySubmitted(Delivery $delivery, string $submitterName): self
    {
        return new self(
            'delivery',
            $delivery->id,
            Delivery::STATUS_PENDING,
            'Catatan muat-bongkar baru perlu ditinjau',
            $submitterName.' mencatat kendaraan '.$delivery->vehicle_plate.' untuk pesanan '.$delivery->order->orderNumber().'.',
        );
    }

    public static function deliveryReviewed(Delivery $delivery): self
    {
        $statusLabel = $delivery->status === Delivery::STATUS_APPROVED ? 'disetujui' : 'ditolak';
        $message = 'Catatan muat-bongkar Anda '.$statusLabel.'.';

        if ($delivery->review_note !== null && $delivery->review_note !== '') {
            $message .= ' Catatan keuangan: '.$delivery->review_note;
        }

        return new self(
            'delivery',
            $delivery->id,
            $delivery->status,
            'Catatan muat-bongkar '.$statusLabel,
            $message,
        );
    }

    public static function expenseReviewed(Expense $expense): self
    {
        $statusLabel = $expense->status === Expense::STATUS_APPROVED ? 'disetujui' : 'ditolak';
        $message = 'Pengajuan pengeluaran Anda '.$statusLabel.'.';

        if ($expense->review_note !== null && $expense->review_note !== '') {
            $message .= ' Catatan keuangan: '.$expense->review_note;
        }

        return new self(
            'expense',
            $expense->id,
            $expense->status,
            'Pengeluaran '.$statusLabel,
            $message,
        );
    }

    public static function workLogReviewed(WorkLog $workLog): self
    {
        $statusLabel = $workLog->status === WorkLog::STATUS_APPROVED ? 'disetujui' : 'ditolak';
        $message = 'Pengajuan aktivitas alat Anda '.$statusLabel.'.';

        if ($workLog->review_note !== null && $workLog->review_note !== '') {
            $message .= ' Catatan keuangan: '.$workLog->review_note;
        }

        return new self(
            'work_log',
            $workLog->id,
            $workLog->status,
            'Aktivitas alat '.$statusLabel,
            $message,
        );
    }

    public static function fundRequestSubmitted(FundRequest $fundRequest, string $submitterName): self
    {
        $message = $submitterName.' mengajukan dana Rp '.number_format($fundRequest->requested_amount, 0, ',', '.');

        if (filled($fundRequest->driver_name)) {
            $message .= ' atas laporan '.$fundRequest->driver_name;
        }

        if ($fundRequest->vehicle_type !== null && $fundRequest->vehicle_plate !== null) {
            $message .= ' untuk kendaraan '.$fundRequest->vehicleTypeLabel().' '.$fundRequest->vehicle_plate;
        }

        return new self(
            'fund_request',
            $fundRequest->id,
            FundRequest::STATUS_PENDING,
            'Permintaan dana operasional baru',
            $message.'.',
        );
    }

    public static function fundRequestReviewed(FundRequest $fundRequest): self
    {
        $statusLabel = $fundRequest->status === FundRequest::STATUS_APPROVED ? 'disetujui' : 'ditolak';
        $message = $fundRequest->status === FundRequest::STATUS_APPROVED
            ? 'Permintaan dana Anda '.$statusLabel.' dengan jumlah Rp '.number_format($fundRequest->approved_amount, 0, ',', '.').'.'
            : 'Permintaan dana Anda '.$statusLabel.'.';

        if (filled($fundRequest->review_note)) {
            $message .= ' Catatan Keuangan: '.$fundRequest->review_note;
        }

        return new self(
            'fund_request',
            $fundRequest->id,
            $fundRequest->status,
            'Permintaan dana '.$statusLabel,
            $message,
        );
    }

    public static function fundRequestDisbursed(FundRequest $fundRequest): self
    {
        return new self(
            'fund_request',
            $fundRequest->id,
            FundRequest::STATUS_DISBURSED,
            'Dana operasional dicairkan',
            'Dana Rp '.number_format($fundRequest->disbursed_amount, 0, ',', '.').' telah dicairkan. Kirim pertanggungjawaban setelah digunakan.',
        );
    }

    public static function fundRequestSettlementSubmitted(FundRequest $fundRequest): self
    {
        return new self(
            'fund_request',
            $fundRequest->id,
            FundRequest::STATUS_SETTLEMENT_SUBMITTED,
            'Pertanggungjawaban dana perlu diverifikasi',
            $fundRequest->requester->name.' mengirim pertanggungjawaban dana operasional.',
        );
    }

    public static function fundRequestSettled(FundRequest $fundRequest): self
    {
        return new self(
            'fund_request',
            $fundRequest->id,
            FundRequest::STATUS_SETTLED,
            'Pertanggungjawaban dana selesai',
            'Pertanggungjawaban dana operasional Anda telah diverifikasi dan ditutup.',
        );
    }
}

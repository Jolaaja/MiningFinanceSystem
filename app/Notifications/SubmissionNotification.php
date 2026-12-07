<?php

namespace App\Notifications;

use App\Models\Delivery;
use App\Models\Expense;
use App\Models\FundRequest;
use App\Models\OtherIncome;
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

    public static function deliveryCompleted(Delivery $delivery): self
    {
        return new self(
            'delivery',
            $delivery->id,
            Delivery::STATUS_APPROVED,
            'Bukti perjalanan baru tersedia',
            'Bukti foto perjalanan muat-bongkar yang sudah selesai tersedia untuk dilihat.',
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

    public static function otherIncomeSubmitted(OtherIncome $income, string $submitterName): self
    {
        return new self(
            'other_income',
            $income->id,
            OtherIncome::STATUS_PENDING,
            'Pemasukan lain perlu ditinjau',
            $submitterName.' mencatat pemasukan '.$income->incomeTypeLabel().' sebesar Rp '.number_format($income->amount, 0, ',', '.').'.',
        );
    }

    public static function otherIncomeReviewed(OtherIncome $income): self
    {
        $statusLabel = $income->status === OtherIncome::STATUS_APPROVED ? 'disetujui' : 'ditolak';
        $message = 'Pemasukan '.$income->incomeNumber().' '.$statusLabel.'.';

        if (filled($income->review_note)) {
            $message .= ' Catatan Keuangan: '.$income->review_note;
        }

        return new self(
            'other_income',
            $income->id,
            $income->status,
            'Pemasukan lain '.$statusLabel,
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
        $message = $submitterName.' mengajukan '.$fundRequest->requestNumber().' sebesar Rp '.number_format($fundRequest->requested_amount, 0, ',', '.');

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
            ? 'Pengajuan '.$fundRequest->requestNumber().' '.$statusLabel.' dengan jumlah Rp '.number_format($fundRequest->approved_amount, 0, ',', '.').'.'
            : 'Pengajuan '.$fundRequest->requestNumber().' '.$statusLabel.'.';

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
            'Pengajuan '.$fundRequest->requestNumber().' sebesar Rp '.number_format($fundRequest->disbursed_amount, 0, ',', '.').' telah dicairkan. Kirim LPJ setelah digunakan.',
        );
    }

    public static function fundRequestSettlementSubmitted(FundRequest $fundRequest): self
    {
        return new self(
            'fund_request',
            $fundRequest->id,
            FundRequest::STATUS_SETTLEMENT_SUBMITTED,
            'Pertanggungjawaban dana perlu diverifikasi',
            $fundRequest->requester->name.' mengirim LPJ '.$fundRequest->requestNumber().'.',
        );
    }

    public static function fundRequestSettled(FundRequest $fundRequest): self
    {
        return new self(
            'fund_request',
            $fundRequest->id,
            FundRequest::STATUS_SETTLED,
            'Pertanggungjawaban dana selesai',
            'LPJ '.$fundRequest->requestNumber().' telah diverifikasi dan ditutup.',
        );
    }
}

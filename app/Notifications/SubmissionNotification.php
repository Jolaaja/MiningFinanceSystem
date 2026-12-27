<?php

namespace App\Notifications;

use App\Models\Delivery;
use App\Models\Expense;
use App\Models\FundRequest;
use App\Models\Lpj;
use App\Models\OtherIncome;
use App\Models\WorkLog;
use Carbon\CarbonImmutable;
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

    public static function workLogCompleted(WorkLog $workLog, string $submitterName, string $equipmentCode): self
    {
        return new self(
            'work_log',
            $workLog->id,
            WorkLog::STATUS_APPROVED,
            'Aktivitas alat selesai',
            $submitterName.' menyelesaikan aktivitas '.$equipmentCode.' untuk tanggal '.$workLog->work_date->format('d M Y').'.',
        );
    }

    public static function deliveryCompleted(Delivery $delivery): self
    {
        return new self(
            'delivery',
            $delivery->id,
            Delivery::STATUS_AWAITING_REVIEW,
            'Pendapatan perjalanan perlu diverifikasi',
            'Perjalanan selesai. Periksa jumlah dan bukti untuk memverifikasi nilai pendapatannya.',
        );
    }

    public static function deliveryResubmitted(Delivery $delivery): self
    {
        return new self(
            'delivery',
            $delivery->id,
            Delivery::STATUS_AWAITING_REVIEW,
            'Perbaikan perjalanan perlu ditinjau',
            'Manager Lapangan mengirim ulang perjalanan setelah melakukan perbaikan.',
        );
    }

    public static function deliveryReviewed(Delivery $delivery): self
    {
        $statusLabel = $delivery->status === Delivery::STATUS_APPROVED ? 'disetujui' : 'dikembalikan';
        $message = $delivery->status === Delivery::STATUS_APPROVED
            ? 'Nilai pendapatan perjalanan Anda telah disetujui Keuangan.'
            : 'Perjalanan Anda dikembalikan untuk diperbaiki.';

        if (filled($delivery->review_note)) {
            $message .= ' Catatan Keuangan: '.$delivery->review_note;
        }

        return new self(
            'delivery',
            $delivery->id,
            $delivery->status,
            'Pendapatan perjalanan '.$statusLabel,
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

    public static function lpjSubmitted(Lpj $lpj): self
    {
        return new self(
            'lpj',
            $lpj->id,
            Lpj::STATUS_PENDING,
            'Pengajuan LPJ menunggu persetujuan Direktur',
            $lpj->lpj_number.' diajukan oleh Keuangan untuk periode '.CarbonImmutable::parse($lpj->period_start)->translatedFormat('d M Y').'–'.CarbonImmutable::parse($lpj->period_end)->translatedFormat('d M Y').'.',
        );
    }

    public static function lpjReviewed(Lpj $lpj): self
    {
        $statusLabel = match ($lpj->status) {
            Lpj::STATUS_APPROVED => 'disetujui',
            Lpj::STATUS_REJECTED => 'ditolak',
            Lpj::STATUS_CORRECTION_REQUIRED => 'perlu perbaikan',
            default => 'ditinjau',
        };

        return new self(
            'lpj',
            $lpj->id,
            $lpj->status,
            'LPJ '.$statusLabel,
            $lpj->lpj_number.' '.$statusLabel.'.',
        );
    }
}

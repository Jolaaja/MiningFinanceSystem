<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Database\Factories\WorkLogFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;

#[Fillable([
    'equipment_id',
    'user_id',
    'work_date',
    'start_time',
    'end_time',
    'description',
    'evidence_path',
    'meter_start',
    'meter_end',
    'status',
    'reviewed_by',
    'reviewed_at',
    'review_note',
    'resubmitted_from_id',
])]
class WorkLog extends Model
{
    /** @use HasFactory<WorkLogFactory> */
    use HasFactory;

    public const STATUS_PENDING = 'pending';

    public const STATUS_IN_PROGRESS = 'in_progress';

    public const STATUS_APPROVED = 'approved';

    public const STATUS_REJECTED = 'rejected';

    protected function casts(): array
    {
        return [
            'work_date' => 'date',
            'meter_start' => 'decimal:1',
            'meter_end' => 'decimal:1',
            'reviewed_at' => 'datetime',
        ];
    }

    public function equipment(): BelongsTo
    {
        return $this->belongsTo(Equipment::class);
    }

    public function operator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    public function resubmissions(): HasMany
    {
        return $this->hasMany(self::class, 'resubmitted_from_id');
    }

    public function photoEvidences(): MorphMany
    {
        return $this->morphMany(PhotoEvidence::class, 'evidenceable');
    }

    public function endsNextDay(): bool
    {
        return $this->end_time !== null
            && substr($this->end_time, 0, 5) < substr($this->start_time, 0, 5);
    }

    public function endDate(): CarbonImmutable
    {
        $date = CarbonImmutable::parse($this->work_date->toDateString());

        return $this->endsNextDay() ? $date->addDay() : $date;
    }

    public function durationMinutes(): ?int
    {
        if ($this->end_time === null) {
            return null;
        }

        $start = CarbonImmutable::parse($this->work_date->toDateString().' '.$this->start_time);
        $end = CarbonImmutable::parse($this->endDate()->toDateString().' '.$this->end_time);

        return (int) $start->diffInMinutes($end);
    }

    public function durationLabel(): string
    {
        $minutes = $this->durationMinutes();

        if ($minutes === null) {
            return 'Sedang berjalan';
        }

        $hours = intdiv($minutes, 60);
        $remainingMinutes = $minutes % 60;

        return $hours.' jam'.($remainingMinutes > 0 ? ' '.$remainingMinutes.' menit' : '');
    }
}

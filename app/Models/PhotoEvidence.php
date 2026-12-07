<?php

namespace App\Models;

use Database\Factories\PhotoEvidenceFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

#[Fillable([
    'evidenceable_type',
    'evidenceable_id',
    'evidence_type',
    'file_path',
    'uploaded_by',
    'last_uploaded_by',
    'first_uploaded_at',
    'uploaded_at',
    'version',
])]
class PhotoEvidence extends Model
{
    /** @use HasFactory<PhotoEvidenceFactory> */
    use HasFactory;

    protected $table = 'photo_evidences';

    protected function casts(): array
    {
        return [
            'first_uploaded_at' => 'datetime',
            'uploaded_at' => 'datetime',
            'version' => 'integer',
        ];
    }

    public function evidenceable(): MorphTo
    {
        return $this->morphTo();
    }

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }

    public function lastUploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'last_uploaded_by');
    }
}

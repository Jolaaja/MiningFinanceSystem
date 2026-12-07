<?php

namespace App\Observers;

use App\Models\PhotoEvidence;
use App\Models\User;
use App\Services\PhotoEvidenceService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

class PhotoEvidenceObserver
{
    public function __construct(private PhotoEvidenceService $photoEvidenceService) {}

    public function saving(Model $record): void
    {
        foreach ($this->definitionsFor($record) as $evidenceType => $definition) {
            if (! $record->isDirty($definition['path']) || $record->getRawOriginal($definition['path']) === null) {
                continue;
            }

            $photoEvidence = PhotoEvidence::query()
                ->where('evidenceable_type', $record->getMorphClass())
                ->where('evidenceable_id', $record->getKey())
                ->where('evidence_type', $evidenceType)
                ->first();

            if (! $photoEvidence instanceof PhotoEvidence) {
                throw ValidationException::withMessages([
                    'evidence' => 'Riwayat foto tidak tersedia, sehingga penggantian foto ini dikunci.',
                ]);
            }

            $user = Auth::user();
            abort_unless($user instanceof User, 403);
            $this->photoEvidenceService->assertCanEdit($user, $photoEvidence);
        }
    }

    public function saved(Model $record): void
    {
        foreach ($this->definitionsFor($record) as $evidenceType => $definition) {
            $filePath = $record->{$definition['path']};

            if (! is_string($filePath) || $filePath === '') {
                continue;
            }

            $photoEvidence = PhotoEvidence::query()
                ->where('evidenceable_type', $record->getMorphClass())
                ->where('evidenceable_id', $record->getKey())
                ->where('evidence_type', $evidenceType)
                ->first();

            if (! $record->wasChanged($definition['path']) && (! $record->wasRecentlyCreated || $photoEvidence !== null)) {
                continue;
            }

            $actor = Auth::user();
            $actorId = $actor instanceof User ? $actor->id : $record->{$definition['uploader']};
            $uploadedAt = isset($definition['captured_at'])
                ? ($record->{$definition['captured_at']} ?? now())
                : now();

            if ($photoEvidence instanceof PhotoEvidence) {
                $photoEvidence->update([
                    'file_path' => $filePath,
                    'last_uploaded_by' => $actorId,
                    'uploaded_at' => $uploadedAt,
                    'version' => $photoEvidence->version + 1,
                ]);

                continue;
            }

            $previousUse = PhotoEvidence::query()
                ->where('file_path', $filePath)
                ->orderBy('first_uploaded_at')
                ->first();
            $firstUploadIsNew = $record->wasRecentlyCreated
                || $record->getRawOriginal($definition['path']) === null;

            PhotoEvidence::query()->create([
                'evidenceable_type' => $record->getMorphClass(),
                'evidenceable_id' => $record->getKey(),
                'evidence_type' => $evidenceType,
                'file_path' => $filePath,
                'uploaded_by' => $previousUse?->uploaded_by ?? $actorId,
                'last_uploaded_by' => $previousUse?->last_uploaded_by ?? $actorId,
                'first_uploaded_at' => $previousUse?->first_uploaded_at ?? ($firstUploadIsNew ? $uploadedAt : null),
                'uploaded_at' => $previousUse?->uploaded_at ?? $uploadedAt,
                'version' => $previousUse?->version ?? 1,
            ]);
        }
    }

    /**
     * @return array<string, array<string, string>>
     */
    private function definitionsFor(Model $record): array
    {
        return array_filter(
            $this->photoEvidenceService->definitions(),
            fn (array $definition): bool => $record instanceof ($definition['model']),
        );
    }
}

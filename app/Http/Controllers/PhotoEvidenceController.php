<?php

namespace App\Http\Controllers;

use App\Models\PhotoEvidence;
use App\Models\User;
use App\Services\AuditTrail;
use App\Services\PhotoEvidenceService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Throwable;

class PhotoEvidenceController extends Controller
{
    public function __construct(
        private PhotoEvidenceService $photoEvidenceService,
        private AuditTrail $auditTrail,
    ) {}

    public function status(Request $request, PhotoEvidence $photoEvidence): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        abort_unless($this->photoEvidenceService->canView($user, $photoEvidence), 404);
        $photoEvidence->loadMissing('lastUploader');
        $uploadedAt = $photoEvidence->uploaded_at;

        return response()->json([
            'url' => $this->photoEvidenceService->url($photoEvidence),
            'version' => $photoEvidence->version,
            'uploaded_at' => $uploadedAt?->toIso8601String(),
            'uploaded_at_label' => $uploadedAt?->translatedFormat('d M Y, H:i') ?? 'Waktu unggah belum tercatat',
            'uploaded_by' => $photoEvidence->lastUploader?->name ?? 'Akun pengunggah tidak diketahui',
            'can_edit' => $this->photoEvidenceService->canEdit($user, $photoEvidence),
        ]);
    }

    public function update(Request $request, PhotoEvidence $photoEvidence): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        abort_unless($this->photoEvidenceService->canView($user, $photoEvidence), 404);
        $inputName = 'evidence_'.$photoEvidence->id;
        $this->photoEvidenceService->assertCanEdit($user, $photoEvidence, $inputName);

        $validated = $request->validate([
            $inputName => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
        ], [
            $inputName.'.required' => 'Pilih foto pengganti sebelum menyimpan.',
            $inputName.'.image' => 'File pengganti harus berupa foto.',
            $inputName.'.mimes' => 'Foto harus berformat JPG, PNG, atau WebP.',
            $inputName.'.max' => 'Ukuran foto maksimal 5 MB.',
        ]);

        $storedPath = null;
        $previousPath = null;

        try {
            DB::transaction(function () use ($validated, $photoEvidence, $user, $inputName, &$storedPath, &$previousPath): void {
                $record = $photoEvidence->evidenceable()->lockForUpdate()->firstOrFail();
                $lockedEvidence = PhotoEvidence::query()
                    ->lockForUpdate()
                    ->findOrFail($photoEvidence->id);
                $lockedEvidence->setRelation('evidenceable', $record);
                $this->photoEvidenceService->assertCanEdit($user, $lockedEvidence, $inputName);
                $definition = $this->photoEvidenceService->definition($lockedEvidence->evidence_type);
                $previousPath = $record->{$definition['path']};
                abort_if($previousPath === null, 404);

                $storedPath = $validated[$inputName]->store(
                    $this->photoEvidenceService->uploadDirectory($lockedEvidence),
                    'local',
                );

                if (! is_string($storedPath)) {
                    throw new RuntimeException('Foto pengganti gagal disimpan.');
                }

                $changes = [$definition['path'] => $storedPath];

                if (isset($definition['captured_at'])) {
                    $changes[$definition['captured_at']] = now();
                }

                $record->update($changes);
                $this->auditTrail->record(
                    $user,
                    'photo_evidence.updated',
                    $record,
                    'Foto bukti transaksi diperbarui',
                    [
                        'evidence_type' => ['old' => null, 'new' => $lockedEvidence->evidence_type],
                        'previous_uploaded_at' => [
                            'old' => $lockedEvidence->uploaded_at?->toIso8601String(),
                            'new' => null,
                        ],
                        'uploaded_at' => ['old' => null, 'new' => now()->toIso8601String()],
                    ],
                );
            });
        } catch (Throwable $exception) {
            if (is_string($storedPath) && ! Storage::disk('local')->delete($storedPath)) {
                report(new RuntimeException('Foto pengganti gagal dibersihkan setelah transaksi dibatalkan.'));
            }

            throw $exception;
        }

        if (
            $previousPath !== null
            && ! PhotoEvidence::query()->where('file_path', $previousPath)->exists()
            && ! Storage::disk('local')->delete($previousPath)
        ) {
            report(new RuntimeException('Foto lama gagal dihapus setelah foto pengganti disimpan.'));
        }

        return back()->with('success', 'Foto bukti berhasil diperbarui.');
    }
}

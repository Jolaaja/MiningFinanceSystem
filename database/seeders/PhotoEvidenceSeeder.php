<?php

namespace Database\Seeders;

use App\Services\PhotoEvidenceService;
use Illuminate\Database\Seeder;

class PhotoEvidenceSeeder extends Seeder
{
    public function run(PhotoEvidenceService $photoEvidenceService): void
    {
        $photoEvidenceService->registerUntrackedExistingEvidence();
    }
}

<?php

namespace App\Domains\Fleet\Application\Actions;

use App\Domains\Fleet\Domain\Rules\PreparationSteps;
use App\Domains\Fleet\Domain\Models\VehicleContract;
use App\Domains\Fleet\Domain\Models\VehicleContractPreparationStep;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Joindre ou remplacer la preuve d'une étape (2026-10-20). Le statut est relu
 * sous verrou AVANT de ranger le fichier : un contrat passé en service entre-temps ne garde rien.
 */
final class AttachPreparationProof
{
    public const MAX_KILOBYTES = 10240;

    public const MIME_TYPES = ['application/pdf', 'image/jpeg', 'image/png', 'image/webp'];

    public function __invoke(VehicleContract $contract, VehicleContractPreparationStep $step, UploadedFile $file): void
    {
        $path = null;
        try {
            DB::transaction(function () use ($contract, $step, $file, &$path) {
                $contract = VehicleContract::query()->lockForUpdate()->findOrFail($contract->id);
                PreparationSteps::assertEditable($contract);
                $step = VehicleContractPreparationStep::query()->lockForUpdate()->findOrFail($step->id);
                PreparationSteps::assertNotAgentArrival($step, 'file');

                $path = $file->store("preparation/{$contract->id}", 'local');
                // L'ancienne preuve ne part qu'après la validation (PreparationSteps::forgetProof).
                PreparationSteps::forgetProof($step);
                $step->fill([
                    'proof_path' => $path,
                    'proof_original_name' => mb_substr($file->getClientOriginalName(), 0, 255),
                    'proof_mime_type' => (string) $file->getMimeType(),
                    'proof_size' => (int) $file->getSize(),
                ])->save();
            });
        } catch (\Throwable $e) {
            // L'écriture a échoué : le fichier rangé ne serait désigné par rien.
            if ($path) {
                Storage::disk('local')->delete($path);
            }
            throw $e;
        }
    }
}

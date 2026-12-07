<?php

namespace App\Domains\Finance\Application\Actions;

use App\Domains\Finance\Domain\Models\OwnerDisbursement;
use App\Domains\Finance\Domain\Models\RemunerationStatement;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\Storage;

/**
 * Le versement dont le propriétaire télécharge la preuve : le sien, sur son véhicule, enregistré,
 * avec une preuve encore rangée ; sinon 404, comme un versement qui n'existe pas.
 */
final class FindOwnerDisbursementProof
{
    public function __invoke(string $ownerId, string $id): OwnerDisbursement
    {
        $disbursement = RemunerationStatement::visibleToOwners() ? OwnerDisbursement::query()
            ->where('status', 'recorded')->whereNotNull('proof_path')
            ->whereHas('contract', fn (Builder $q) => $q->where('owner_id', $ownerId)
                ->whereHas('vehicle', fn (Builder $v) => $v->where('owner_id', $ownerId)))
            ->find($id) : null;
        if (! $disbursement || ! Storage::disk('local')->exists($disbursement->proof_path)) {
            throw (new ModelNotFoundException)->setModel(OwnerDisbursement::class);
        }

        return $disbursement;
    }
}

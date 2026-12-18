<?php

namespace App\Domains\Booking\Application\Actions;

use App\Domains\Booking\Domain\Models\SubscriptionEnrollment;
use App\Domains\Booking\Domain\Models\SubscriptionEnrollmentPerson;
use Illuminate\Support\Facades\Storage;

/**
 * Reprend une inscription remplie sur celle d'un abonnement renouvelé (2026-12-18) : les réponses,
 * les personnes et la pièce d'identité. La pièce est COPIÉE, pas partagée : chaque inscription a sa
 * propre conservation, et la purge de l'une ne doit pas effacer l'autre. Une pièce déjà purgée, ou
 * absente du disque, n'est pas reprise. Rend le chemin de la pièce copiée, pour que l'appelant
 * l'efface si sa transaction échoue ensuite : le disque ne suit pas un retour en arrière.
 */
final class CopyEnrollment
{
    private const ANSWERS = [
        'client_name', 'whatsapp', 'email', 'home_address', 'kind', 'school_name', 'school_contact',
        'workplace', 'work_hours', 'pickup_landmark', 'dropoff_landmark', 'commitments_accepted_at',
        'id_document_type', 'id_document_other',
    ];

    public function __invoke(SubscriptionEnrollment $from, SubscriptionEnrollment $to, ?string &$copied = null): void
    {
        $to->fill($from->only(self::ANSWERS));
        $to->submitted_at = now();

        $disk = Storage::disk('local');
        if ($from->id_document_path && ! $from->id_document_purged_at && $disk->exists($from->id_document_path)) {
            $path = "enrollments/{$to->id}/".basename($from->id_document_path);
            $disk->copy($from->id_document_path, $path);
            $copied = $path;
            $to->id_document_path = $path;
            $to->id_document_uploaded_at = now();
        }

        $to->save();

        foreach ($from->people as $person) {
            SubscriptionEnrollmentPerson::create([
                'enrollment_id' => $to->id,
                ...$person->only(['position', 'full_name', 'age', 'school_class', 'health_notes', 'profession']),
            ]);
        }
    }
}

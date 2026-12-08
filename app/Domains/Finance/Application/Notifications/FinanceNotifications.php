<?php

namespace App\Domains\Finance\Application\Notifications;

use App\Domains\Finance\Application\Mail\DisbursementMail;
use App\Domains\Finance\Domain\Models\OwnerDisbursement;
use App\Domains\Finance\Domain\Models\Payment;
use App\Domains\Finance\Domain\Models\RemunerationStatement;
use App\Domains\Notification\Application\NotificationChannel;
use App\Domains\Fleet\Domain\Models\VehicleContract;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

/**
 * Qui est prévenu des paiements, des versements et des fiches de rémunération (2026-12).
 * Sortis mot pour mot du `Notifier` ; `NotificationChannel` porte l'envoi.
 *
 * | Événement                                   | Destinataire                                   |
 * |---------------------------------------------|------------------------------------------------|
 * | Paiement validé / annulé                    | l'agent concerné, lui seul                     |
 * | Versement enregistré                        | le propriétaire du contrat, sous conditions    |
 * | Fiche de rémunération émise / annulée       | le propriétaire du véhicule                    |
 * | Cumul du contrat atteint, contrat à solder  | les administrateurs                            |
 *
 * ⚠️ C'est l'ACTION sur un paiement — sa validation, son annulation — qui est notifiée,
 * jamais sa création. Les paiements journaliers sont générés chaque soir du lundi au
 * vendredi pour chaque contrat : notifier la création enverrait à chaque agent une alerte
 * quotidienne perpétuelle pour une écriture sur laquelle il n'a rien à faire. Et pas aux
 * administrateurs : ce n'est pas une action d'agent, et c'est l'un d'eux qui agit.
 */
final class FinanceNotifications
{
    public function __construct(private readonly NotificationChannel $channel) {}

    // ----- Paiements ---------------------------------------------------------

    /**
     * Un paiement est validé : l'agent concerné, et lui seul.
     *
     * ⚠️ C'est l'ACTION sur le paiement qui est notifiée, et non sa création. La création
     * est majoritairement automatique — `generateDailyPaymentForContract()` tourne chaque
     * soir du lundi au vendredi pour chaque contrat actif — et la notifier enverrait à
     * chaque agent une alerte quotidienne perpétuelle pour une écriture comptable sur
     * laquelle il n'a rien à faire. La validation, elle, est un geste d'administrateur
     * qui change quelque chose pour l'agent : son argent est reconnu comme dû.
     *
     * ⚠️ Pas aux administrateurs : ce n'est pas une action d'agent, et c'est l'un d'eux
     * qui vient de valider.
     */
    public function paymentValidated(Payment $paiement): void
    {
        $this->channel->vers(
            $paiement->driver?->user,
            'Paiement validé',
            // Le BRUT : l'agent ne connaît que ce montant ; le net est l'affaire du
            // propriétaire et des administrateurs (2026-10-08).
            'Votre paiement du '.$this->channel->jour($paiement->payment_date).' a été validé — '
                .$this->channel->montant($paiement->amount)
                .' ('.$this->channel->libellePaiement($paiement->payment_type).').',
            'success',
            // Pas de destination : l'espace agent n'a pas encore d'écran de paiements.
            null,
        );
    }

    /**
     * Un paiement est annulé.
     *
     * Le ton est `warning` et non `error` : une annulation est un fait de gestion, pas
     * une panne. Mais elle doit être dite — un agent qui comptait sur cette somme a le
     * droit de l'apprendre autrement qu'en s'en apercevant.
     */
    public function paymentCancelled(Payment $paiement): void
    {
        $this->channel->vers(
            $paiement->driver?->user,
            'Paiement annulé',
            'Votre paiement du '.$this->channel->jour($paiement->payment_date).' a été annulé — '
                .$this->channel->montant($paiement->amount)
                .'. Contactez un administrateur si cela vous semble erroné.',
            'warning',
            null,
        );
    }

    // ----- Versements au propriétaire ----------------------------------------

    /**
     * Un versement fait au propriétaire (2026-10-22). Trois
     * conditions, sans quoi il ne part pas : daté au plus tôt du jour de la livraison (le
     * réglage absent, rien ne part — la régularisation de l'historique reste silencieuse),
     * fiches visibles aux propriétaires, et le propriétaire du contrat l'est encore du
     * véhicule — sinon le lien mènerait à un 404.
     */
    public function disbursementRecorded(OwnerDisbursement $disbursement): void
    {
        // Un effet de bord : rien ici ne doit faire échouer un versement déjà enregistré.
        $this->channel->sansCasser(function () use ($disbursement) {
            $from = $this->notifyFrom();
            $contract = $disbursement->contract()->with('vehicle.owner')->first();
            $vehicle = $contract?->vehicle;
            if (! $from || $disbursement->paid_on->lt($from)
                || ! RemunerationStatement::visibleToOwners()
                || ! $vehicle || $vehicle->owner_id !== $contract->owner_id) {
                return;
            }

            $this->channel->vers(
                $vehicle->owner,
                'Versement de votre revenu',
                $vehicle->vehicle_number.' : '.number_format((float) $disbursement->amount, 0, ',', ' ').' F versés le '.$disbursement->paid_on->format('d/m/Y').'.',
                'success',
                "/owner/vehicles/{$vehicle->id}/payments?view=disbursements",
            );
            // L'e-mail du Service Comptabilité, preuve jointe s'il y en a une (2026-10-26) : mêmes
            // conditions que la notification, donc jamais pour un versement d'avant la livraison.
            if ($vehicle->owner?->email) {
                Mail::to($vehicle->owner->email)->queue(new DisbursementMail($disbursement));
            }
            $disbursement->forceFill(['owner_notified_at' => now()])->save();
        });
    }

    /** Le jour de la livraison, lu comme une date ; illisible ou absent : aucun versement ne notifie. */
    private function notifyFrom(): ?Carbon
    {
        $value = trim((string) config('remuneration.disbursement_notify_from'));
        if ($value === '') {
            return null;
        }
        try {
            return Carbon::parse($value)->startOfDay();
        } catch (\Throwable) {
            Log::warning("REMUNERATION_DISBURSEMENT_NOTIFY_FROM illisible : « {$value} » ; aucun versement ne notifie.");

            return null;
        }
    }

    // ----- Fiches de rémunération et cumuls du contrat ------------------------

    public function remunerationStatementIssued(RemunerationStatement $statement): void
    {
        $vehicle = $statement->contract?->vehicle;

        $this->channel->vers(
            $vehicle?->owner,
            'Fiche de rémunération '.$this->monthWithArticle($statement->month),
            // `immatriculation()` ouvre une phrase (« Le véhicule … ») : ici le véhicule vient
            // en milieu de phrase.
            'Votre fiche de rémunération '.$statement->number.' pour '
                .($vehicle?->vehicle_number ? 'le véhicule '.$vehicle->vehicle_number : 'votre véhicule')
                .' est disponible : solde dû '.$this->channel->montant($statement->balance_due).'.',
            'success',
            $vehicle ? "/owner/vehicles/{$vehicle->id}/payments" : null,
        );
    }

    public function remunerationStatementCancelled(RemunerationStatement $statement): void
    {
        $vehicle = $statement->contract?->vehicle;

        $this->channel->vers(
            $vehicle?->owner,
            'Fiche de rémunération annulée',
            'Votre fiche de rémunération '.$this->monthWithArticle($statement->month)
                .' a été annulée, une version corrigée va suivre.',
            'warning',
            $vehicle ? "/owner/vehicles/{$vehicle->id}/payments" : null,
        );
    }

    /**
     * Un cumul du contrat atteint à la validation d'une fiche (2026-10-12).
     *
     * @param  'revenue'|'charges'  $target
     */
    public function contractTargetReached(VehicleContract $contract, string $target, CarbonInterface $month): void
    {
        $plate = $contract->vehicle?->vehicle_number ?? '';
        $what = $target === 'revenue' ? 'le revenu total du contrat est atteint' : 'le total des charges du contrat est atteint';

        $this->channel->versLesAdmins('Cumul du contrat atteint', "{$plate} : {$what} (fiche de ".$month->translatedFormat('F Y').').', 'info', "/admin/vehicle-contracts/{$contract->id}");
    }

    /** Les deux cumuls atteints : le contrat peut être soldé (2026-10-12). */
    public function contractReadyToSettle(VehicleContract $contract): void
    {
        $plate = $contract->vehicle?->vehicle_number ?? '';

        $this->channel->versLesAdmins('Contrat à solder', "{$plate} : les deux cumuls sont atteints : vous pouvez solder le contrat.", 'warning', "/admin/vehicle-contracts/{$contract->id}");
    }

    /** « d'octobre 2026 », « d'août 2026 », mais « de juillet 2026 ». */
    private function monthWithArticle(CarbonInterface $month): string
    {
        $label = $month->locale('fr')->translatedFormat('F Y');

        return (in_array(mb_substr($label, 0, 1), ['a', 'e', 'i', 'o', 'u', 'é'], true) ? 'd\'' : 'de ').$label;
    }
}

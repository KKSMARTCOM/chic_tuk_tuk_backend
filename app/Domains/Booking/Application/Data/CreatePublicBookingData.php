<?php

namespace App\Domains\Booking\Application\Data;

use App\Domains\Booking\Domain\Enums\WeekDays;
use App\Domains\Booking\Application\Data\Concerns\ValidatesCirculationDays;
use App\Shared\Data\BaseData;
use Carbon\Carbon;
use Illuminate\Validation\Rule;
use Spatie\TypeScriptTransformer\Attributes\LiteralTypeScriptType;
use Illuminate\Validation\Validator;
use Spatie\LaravelData\Support\Validation\ValidationContext;

/**
 * Demande de réservation déposée depuis le tunnel public (landing).
 *
 * Reprend à l'identique les règles de Web\BookingController::store(), y compris la
 * contrainte des 24 heures d'anticipation. Aucun champ de prix n'est accepté :
 * le tarif est recalculé côté serveur à la création, un client ne peut donc pas
 * imposer le sien — ce que permettait la variante admin de cette route.
 */
class CreatePublicBookingData extends BaseData
{
    use ValidatesCirculationDays;

    public function __construct(
        public string $fromLocation,
        public string $toLocation,
        public float $fromLat,
        public float $fromLng,
        public float $toLat,
        public float $toLng,
        public string $pickupDate,
        public string $pickupTime,
        public string $phone,
        public int $days = 1,
        public bool $roundTrip = false,
        public ?string $returnTime = null,
        public ?WeekDays $weekDays = null,
        #[LiteralTypeScriptType('number[] | null')]
        public ?array $circulationDays = null,
        public ?string $specialRequests = null,
        public ?string $promoCode = null,
        /** La case « J'ai lu les CGU » ; `accepted` la rend obligatoire (2026-09-29). */
        public bool $termsAccepted = false,
    ) {}

    public static function rules(ValidationContext $context): array
    {
        return [
            'from_location' => ['required', 'string', 'max:255'],
            'to_location' => ['required', 'string', 'max:255'],
            'from_lat' => ['required', 'numeric', 'between:6,13'],
            'from_lng' => ['required', 'numeric', 'between:0,4'],
            'to_lat' => ['required', 'numeric', 'between:6,13'],
            'to_lng' => ['required', 'numeric', 'between:0,4'],
            'pickup_date' => ['required', 'date'],
            'pickup_time' => ['required', 'date_format:H:i'],
            'phone' => ['required', 'string', 'regex:/^[0-9+\-\s()]+$/', 'min:10', 'max:20'],
            'days' => ['nullable', 'integer', 'min:1', 'max:366'],
            'round_trip' => ['nullable', 'boolean'],
            'return_time' => ['nullable', 'required_if:round_trip,true', 'date_format:H:i', 'after:pickup_time'],
            // L'obligation pour un abonnement est traitée dans withValidator().
            'week_days' => ['nullable', Rule::enum(WeekDays::class)],
            ...self::circulationDaysRules(),
            'special_requests' => ['nullable', 'string', 'max:500'],
            'promo_code' => ['nullable', 'string', 'max:50'],
            'terms_accepted' => ['accepted'],
        ];
    }

    public static function messages(): array
    {
        return [
            ...self::circulationDaysMessages(),
            'from_location.required' => 'Veuillez sélectionner une ville de départ.',
            'to_location.required' => 'Veuillez sélectionner une ville de destination.',
            'from_lat.required' => 'Veuillez choisir une ville de départ dans la liste de suggestions.',
            'from_lng.required' => 'Veuillez choisir une ville de départ dans la liste de suggestions.',
            'to_lat.required' => 'Veuillez choisir une destination dans la liste de suggestions.',
            'to_lng.required' => 'Veuillez choisir une destination dans la liste de suggestions.',
            'from_lat.between' => 'Le point de départ est en dehors de la zone desservie.',
            'to_lat.between' => 'La destination est en dehors de la zone desservie.',
            'pickup_date.required' => 'La date de prise en charge est obligatoire.',
            'pickup_time.required' => 'L\'heure de prise en charge est obligatoire.',
            'phone.regex' => 'Le numéro de téléphone contient des caractères invalides.',
            'phone.min' => 'Le numéro de téléphone est trop court.',
            'return_time.required_if' => 'L\'heure de retour est requise pour les trajets aller-retour.',
            'return_time.after' => 'L\'heure de retour doit être postérieure à l\'heure de prise en charge.',
            'terms_accepted.accepted' => 'Veuillez accepter les conditions générales d\'utilisation.',
            'terms_accepted.required' => 'Veuillez accepter les conditions générales d\'utilisation.',
        ];
    }

    /**
     * Règles qui dépendent de plusieurs champs à la fois.
     */
    public static function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator) {
            $input = $validator->getData();

            // Un abonnement impose des jours de circulation, et son premier jour doit en être un.
            self::checkCirculationDays($validator, $input);

            // Anticipation minimale de 24 heures.
            if (empty($input['pickup_date']) || empty($input['pickup_time'])) {
                return;
            }

            try {
                $pickupAt = Carbon::parse($input['pickup_date'].' '.$input['pickup_time']);
            } catch (\Throwable) {
                return; // format déjà signalé par les règles de base
            }

            if ($pickupAt->lt(now()->addHours(24))) {
                $validator->errors()->add(
                    'pickup_date',
                    'La réservation doit être effectuée au moins 24 heures à l\'avance.',
                );
            }
        });
    }

    /** Charge utile attendue par `CreateBooking`. */
    public function toServicePayload(): array
    {
        return [
            'from_location' => $this->fromLocation,
            'to_location' => $this->toLocation,
            'from_lat' => $this->fromLat,
            'from_lng' => $this->fromLng,
            'to_lat' => $this->toLat,
            'to_lng' => $this->toLng,
            'pickup_date' => $this->pickupDate,
            'pickup_time' => $this->pickupTime,
            'phone' => $this->phone,
            'days' => $this->days,
            'round_trip' => $this->roundTrip,
            'return_time' => $this->returnTime,
            'circulation_days' => $this->resolvedCirculationDays(),
            'special_requests' => $this->specialRequests,
            'promo_code' => $this->promoCode,
        ];
    }
}

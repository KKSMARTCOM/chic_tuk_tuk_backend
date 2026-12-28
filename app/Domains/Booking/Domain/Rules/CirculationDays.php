<?php

namespace App\Domains\Booking\Domain\Rules;

use App\Domains\Booking\Domain\Enums\WeekDays;
use Carbon\Carbon;

/**
 * Les jours de circulation d'un abonnement : n'importe quel ensemble de jours de la semaine,
 * d'un jour à sept (2026-12-17). Les trois choix historiques (`WeekDays`) n'en sont que des
 * raccourcis.
 *
 * ⚠️ Convention Carbon `dayOfWeek` : dimanche = 0, lundi = 1 … samedi = 6 — PAS l'ISO, où
 * dimanche vaut 7. La liste est rangée du lundi au dimanche : [1, 2, 3, 4, 5, 6, 0].
 */
final class CirculationDays
{
    /** L'ordre d'affichage : la semaine commence le lundi. */
    private const ORDER = [1, 2, 3, 4, 5, 6, 0];

    private const ABBREVIATIONS = [0 => 'Dim', 1 => 'Lun', 2 => 'Mar', 3 => 'Mer', 4 => 'Jeu', 5 => 'Ven', 6 => 'Sam'];

    private const NAMES = [0 => 'dimanche', 1 => 'lundi', 2 => 'mardi', 3 => 'mercredi', 4 => 'jeudi', 5 => 'vendredi', 6 => 'samedi'];

    /** @param list<int> $days déjà normalisée */
    private function __construct(private readonly array $days) {}

    /**
     * Depuis une liste d'entiers ou un code `WeekDays`. Rien, une liste vide ou un code
     * inconnu ne donnent rien : à l'appelant de décider ce que vaut l'absence.
     *
     * @param  array<int, int|string>|string|null  $value
     */
    public static function from(array|string|null $value): ?self
    {
        if (is_string($value)) {
            $preset = WeekDays::tryFrom($value);

            return $preset ? self::normalized($preset->daysOfWeek()) : null;
        }

        if (! $value) {
            return null;
        }

        foreach ($value as $day) {
            if (! is_numeric($day) || (int) $day != $day || $day < 0 || $day > 6) {
                throw new \InvalidArgumentException('Un jour de circulation va de 0 (dimanche) à 6 (samedi).');
            }
        }

        return self::normalized(array_map('intval', $value));
    }

    public static function everyDay(): self
    {
        return new self(self::ORDER);
    }

    /** @param array<int, int> $days */
    private static function normalized(array $days): self
    {
        return new self(array_values(array_filter(self::ORDER, fn (int $day) => in_array($day, $days, true))));
    }

    /** @return list<int> */
    public function days(): array
    {
        return $this->days;
    }

    public function contains(Carbon $date): bool
    {
        return in_array($date->dayOfWeek, $this->days, true);
    }

    public function equals(self $other): bool
    {
        return $this->days === $other->days;
    }

    /** Le raccourci dont les jours sont exactement ceux-ci, s'il y en a un. */
    public function preset(): ?WeekDays
    {
        foreach (WeekDays::cases() as $preset) {
            if (self::normalized($preset->daysOfWeek())->equals($this)) {
                return $preset;
            }
        }

        return null;
    }

    /** « Lun → Ven (5j/7) » pour un raccourci, sinon « Lun, Mar, Jeu, Ven (4j/7) ». */
    public function label(): string
    {
        if ($preset = $this->preset()) {
            return $preset->label();
        }

        return $this->shortNames().' ('.count($this->days).'j/7)';
    }

    /** « Lun, Mar, Jeu, Ven » : tous les jours nommés, même pour un raccourci. */
    public function shortNames(): string
    {
        return implode(', ', array_map(fn (int $day) => self::ABBREVIATIONS[$day], $this->days));
    }

    /** « lundi, mardi, jeudi ou vendredi » — pour dire quels jours choisir. */
    public function names(): string
    {
        $names = array_map(fn (int $day) => self::NAMES[$day], $this->days);
        $last = array_pop($names);

        return $names ? implode(', ', $names).' ou '.$last : $last;
    }
}

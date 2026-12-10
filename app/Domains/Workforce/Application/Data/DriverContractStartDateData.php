<?php

namespace App\Domains\Workforce\Application\Data;

use App\Shared\Data\BaseData;

/** POST /admin/driver-contracts/{id}/confirm-start et /postpone-start — la date choisie. */
final class DriverContractStartDateData extends BaseData
{
    public function __construct(
        public string $startDate,
    ) {}

    /** @return array<string, mixed> */
    public static function rules(): array
    {
        return ['start_date' => ['required', 'date']];
    }

    /** @return array<string, string> */
    public static function messages(): array
    {
        return ['start_date.required' => 'La date est obligatoire.', 'start_date.date' => 'La date est invalide.'];
    }
}

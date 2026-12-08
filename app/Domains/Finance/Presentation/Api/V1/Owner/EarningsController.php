<?php

namespace App\Domains\Finance\Presentation\Api\V1\Owner;

use App\Domains\Finance\Application\Actions\BuildOwnerEarnings;
use App\Shared\Http\ApiException;
use App\Shared\Support\BeninDate;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * Les gains du propriétaire sur une période, tous véhicules confondus : le tableau de bord.
 * La portée est le propriétaire connecté ; une période invalide est un 422.
 */
final class EarningsController
{
    /** Trois ans, bornes comprises. */
    private const MAX_DAYS = 1096;

    public function show(Request $request, BuildOwnerEarnings $build): JsonResponse
    {
        try {
            $data = Validator::make($request->query(), [
                'from' => ['required', 'date_format:Y-m-d'],
                'to' => ['required', 'date_format:Y-m-d', 'after_or_equal:from', 'before_or_equal:'.BeninDate::today()],
            ], [
                'from.required' => 'Choisissez le premier jour.',
                'from.date_format' => 'Choisissez le premier jour.',
                'to.required' => 'Choisissez le dernier jour.',
                'to.date_format' => 'Choisissez le dernier jour.',
                'to.after_or_equal' => 'Le dernier jour doit suivre le premier.',
                'to.before_or_equal' => 'La période ne peut pas finir après aujourd\'hui.',
            ])->validate();

            $days = CarbonImmutable::parse($data['from'])->diffInDays(CarbonImmutable::parse($data['to'])) + 1;
            if ($days > self::MAX_DAYS) {
                throw ValidationException::withMessages(['from' => 'Choisissez une période de trois ans au plus.']);
            }

            return response()->json($build($request->user()->id, $data['from'], $data['to']));
        } catch (ValidationException|ApiException $e) {
            throw $e;
        } catch (\Throwable $e) {
            Log::error('Erreur lors de la lecture des gains : '.$e->getMessage(), ['exception' => $e, 'user_id' => $request->user()?->id]);

            return response()->json(['message' => 'Vos gains n\'ont pas pu être chargés. Réessayez.', 'code' => 'OWNER_EARNINGS_READ_FAILED'], 500);
        }
    }
}

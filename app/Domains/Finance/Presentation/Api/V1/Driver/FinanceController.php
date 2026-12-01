<?php

namespace App\Domains\Finance\Presentation\Api\V1\Driver;

use App\Domains\Finance\Application\Actions\BuildDriverFinanceOverview;
use App\Shared\Http\ApiException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

/** GET /driver/finance — situation financière de l'agent authentifié. */
final class FinanceController
{
    public function __invoke(Request $request, BuildDriverFinanceOverview $build): JsonResponse
    {
        try {
            $driver = $request->user()?->driver;

            if (! $driver) {
                throw new ApiException(
                    409,
                    'DRIVER_PROFILE_MISSING',
                    'Votre compte agent est incomplet. Contactez un administrateur.',
                );
            }

            return response()->json($build($driver, max(1, $request->integer('page', 1))));
        } catch (ApiException $e) {
            throw $e;
        } catch (\Throwable $e) {
            Log::error('Erreur sur la situation financière agent : '.$e->getMessage(), [
                'exception' => $e,
                'user_id' => $request->user()?->id,
            ]);

            return response()->json([
                'message' => 'Votre situation financière n\'a pas pu être chargée. Réessayez.',
                'code' => 'DRIVER_FINANCE_FAILED',
            ], 500);
        }
    }
}

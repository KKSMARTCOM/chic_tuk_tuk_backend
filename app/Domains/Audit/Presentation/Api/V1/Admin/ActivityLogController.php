<?php

namespace App\Domains\Audit\Presentation\Api\V1\Admin;

use App\Domains\Audit\Application\Actions\ListActivityLog;
use App\Domains\Audit\Application\Data\ActivityLogPageData;
use App\Shared\Http\GuardsInternalFailures;
use Illuminate\Http\Request;

/** Le journal d'activité, en lecture seule. Non publié dans la doc OpenAPI : écran interne de l'administrateur. */
final class ActivityLogController
{
    use GuardsInternalFailures;

    public function index(Request $request, ListActivityLog $list): ActivityLogPageData
    {
        return $this->guard($request, 'la lecture du journal d\'activité', 'Le journal d\'activité n\'a pas pu être chargé. Réessayez.', 'ACTIVITY_LOG_READ_FAILED',
            fn () => $list($request->query()));
    }
}

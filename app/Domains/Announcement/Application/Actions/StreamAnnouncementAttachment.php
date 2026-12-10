<?php

namespace App\Domains\Announcement\Application\Actions;

use App\Domains\Announcement\Domain\Models\AnnouncementAttachment;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Le fichier d'une pièce jointe, pour l'administration comme pour un destinataire.
 *
 * ⚠️ Toujours en téléchargement, jamais en ligne, et `nosniff` : un fichier déposé ne doit
 * jamais être interprété par le navigateur comme une page.
 */
final class StreamAnnouncementAttachment
{
    public function __invoke(AnnouncementAttachment $file): StreamedResponse
    {
        return Storage::disk('local')->download($file->path, $file->original_name, [
            'Content-Type' => $file->mime_type,
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}

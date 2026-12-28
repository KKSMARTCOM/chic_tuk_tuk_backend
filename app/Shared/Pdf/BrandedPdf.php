<?php

namespace App\Shared\Pdf;

use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Facades\File;

/**
 * L'habillage commun des PDF de la société : logo, filigrane, police et réglages de dompdf. La
 * fiche de rémunération et le devis d'une réservation le partagent, avec les gabarits de
 * `resources/views/pdf/partials`.
 *
 * Les images passent en `data:` URI : dompdf n'a aucun fichier à ouvrir hors de son `chroot`.
 */
final class BrandedPdf
{
    /** @return array{logo: string, watermark: string, fonts: string} */
    public function viewData(): array
    {
        $image = fn (string $path) => 'data:image/png;base64,'.base64_encode((string) file_get_contents($path));

        return [
            'logo' => $image(Branding::logoPath()),
            'watermark' => $image(Branding::watermarkPath()),
            'fonts' => resource_path('fonts'),
        ];
    }

    public function render(string $html): string
    {
        // dompdf met en cache les métriques de Montserrat : un dossier ignoré par git, créé
        // au besoin — `storage/fonts`, son défaut, n'existe ni en local ni dans l'image.
        $fontCache = storage_path('framework/cache/dompdf');
        File::ensureDirectoryExists($fontCache);

        return Pdf::loadHTML($html)
            ->setPaper('a4')
            ->setOption([
                'chroot' => base_path(),
                'isRemoteEnabled' => false,
                'fontDir' => $fontCache,
                'fontCache' => $fontCache,
                // Seuls les glyphes utilisés : sans cela, les trois graisses entières pèsent
                // plus d'un mégaoctet par fiche envoyée.
                'isFontSubsettingEnabled' => true,
            ])
            ->output();
    }
}

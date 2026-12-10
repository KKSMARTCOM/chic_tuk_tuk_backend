<?php

namespace Tests\Feature\Announcement;

use App\Domains\Announcement\Presentation\Api\V1\Admin\AnnouncementController;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Validator;
use Tests\TestCase;

/** La règle du fichier joint, sortie pour la doc, refuse avec les mêmes messages (2026-12). */
class AnnouncementAttachmentRulesTest extends TestCase
{
    /** @return array<string, list<string>> */
    private function errors(array $input): array
    {
        return Validator::make($input, AnnouncementController::attachmentRules(), AnnouncementController::attachmentMessages())
            ->errors()->toArray();
    }

    public function test_sans_fichier(): void
    {
        $this->assertSame(['file' => ['Aucun fichier reçu : choisissez un fichier de 10 Mo au plus.']], $this->errors([]));
    }

    public function test_un_type_refuse(): void
    {
        $this->assertSame(['file' => ['Seuls les PDF et les images JPEG, PNG ou WebP sont acceptés.']],
            $this->errors(['file' => UploadedFile::fake()->create('a.txt', 1, 'text/plain')]));
    }

    public function test_un_fichier_trop_gros(): void
    {
        $this->assertSame(['file' => ['Un fichier fait 10 Mo au plus.']],
            $this->errors(['file' => UploadedFile::fake()->create('gros.pdf', 11264, 'application/pdf')]));
    }

    public function test_un_pdf_passe(): void
    {
        $this->assertSame([], $this->errors(['file' => UploadedFile::fake()->create('plan.pdf', 100, 'application/pdf')]));
    }
}

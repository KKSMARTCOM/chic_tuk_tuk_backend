<?php

namespace Tests\Feature\Announcement;

use App\Domains\Identity\Domain\Enums\Profil;
use App\Domains\Identity\Domain\Models\User;
use App\Domains\Announcement\Domain\Models\Announcement;
use App\Domains\Announcement\Domain\Models\AnnouncementAttachment;
use App\Domains\Announcement\Domain\Models\AnnouncementRecipient;
use Database\Seeders\ReferenceRolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Kreait\Firebase\Contract\Messaging;
use Mockery;
use Tests\Concerns\AssertsResponseSnapshots;
use Tests\TestCase;

/**
 * Le JSON des 21 routes des communiqués ne bouge pas d'un octet pendant le rangement (2026-12).
 *
 * Instantanés pris sur le code d'AVANT le rangement : `tests/Fixtures/announcement-responses`,
 * statut compris. Données posées le jeudi 2026-12-10 à partir de 06:00, une minute d'écart entre deux
 * créations (pas d'ex æquo départagé par un uuid tiré au hasard), requêtes à 08:00 ; toutes les
 * valeurs qu'une fabrique tirerait au hasard sont posées à la main.
 *
 * Régénérer (seulement pour un changement VOULU du JSON) : `UPDATE_SNAPSHOTS=1`.
 */
class AnnouncementResponseShapeTest extends TestCase
{
    use AssertsResponseSnapshots;
    use RefreshDatabase;

    private const DIR = 'announcement-responses';

    private string $adminToken;

    private string $koffiToken;

    private string $paulToken;

    private User $koffi;

    private User $bella;

    private Announcement $sent;

    private Announcement $draft;

    private Announcement $withdrawn;

    private AnnouncementAttachment $attachment;

    private AnnouncementRecipient $koffiRow;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-12-10 06:00:00');
        $draw = 0;
        Str::createRandomStringsUsing(function (int $length) use (&$draw): string {
            $draw++;

            return substr(str_repeat(strtoupper(base_convert((string) (1_000_000 + $draw), 10, 36)), 64), 0, $length);
        });
        $this->seed(ReferenceRolesAndPermissionsSeeder::class);
        Mail::fake();
        Queue::fake();
        Storage::fake('local');
        $this->app->instance(Messaging::class, Mockery::mock(Messaging::class)->shouldIgnoreMissing());

        $admin = $this->account(Profil::Admin, 'Awa Admin', 'awa@chictuktuk.com', '+22990000001');
        $admin->assignRole('admin');
        $this->koffi = $this->account(Profil::Driver, 'Koffi AGBO', 'koffi@chictuktuk.com', '+22990000002');
        $this->bella = $this->account(Profil::Driver, 'Bella SOSSA', 'bella@chictuktuk.com', '+22990000003');
        $carla = $this->account(Profil::Client, 'Carla HOUNSOU', 'carla@chictuktuk.com', '+22990000004');
        $paul = $this->account(Profil::Owner, 'Paul DOSSOU', 'paul@chictuktuk.com', '+22990000005');

        $this->sent = Announcement::factory()->create([
            'title' => 'Casque obligatoire', 'body' => "**Dès lundi**, le casque est obligatoire.\n\n- Merci.",
            'status' => 'sent', 'target_profiles' => ['driver'], 'target_user_ids' => [$carla->id],
            'created_by' => $admin->id, 'sent_by' => $admin->id, 'sent_at' => now(),
        ]);
        Storage::disk('local')->put('announcements/casque/reglement.pdf', '%PDF-1.4 reglement');
        $this->attachment = $this->sent->attachments()->create([
            'original_name' => 'reglement.pdf', 'mime_type' => 'application/pdf', 'size' => 18,
            'path' => 'announcements/casque/reglement.pdf',
        ]);
        $this->koffiRow = AnnouncementRecipient::factory()->for($this->sent)->create([
            'user_id' => $this->koffi->id, 'profil' => 'driver', 'read_at' => '2026-12-10 07:00:00',
        ]);
        $this->travel(1)->minutes();
        AnnouncementRecipient::factory()->for($this->sent)->create(['user_id' => $this->bella->id, 'profil' => 'driver']);
        $this->travel(1)->minutes();
        AnnouncementRecipient::factory()->for($this->sent)->create(['user_id' => $carla->id, 'profil' => 'client']);

        $this->travel(1)->minutes();
        $this->draft = Announcement::factory()->create([
            'title' => 'Jours fériés', 'body' => 'Les versements du **25 décembre** sont reportés.',
            'target_profiles' => ['owner'], 'target_user_ids' => [], 'created_by' => $admin->id,
        ]);

        $this->travel(1)->minutes();
        $this->withdrawn = Announcement::factory()->create([
            'title' => 'Ancienne consigne', 'body' => 'Retirée.', 'status' => 'withdrawn',
            'target_profiles' => ['driver'], 'target_user_ids' => [], 'created_by' => $admin->id,
            'sent_by' => $admin->id, 'sent_at' => now()->subDay(), 'withdrawn_at' => now(),
        ]);
        AnnouncementRecipient::factory()->for($this->withdrawn)->create(['user_id' => $this->koffi->id, 'profil' => 'driver']);

        // Un agent arrivé après l'envoi : « les nouveaux du ciblage ».
        $this->account(Profil::Driver, 'Dina ZINSOU', 'dina@chictuktuk.com', '+22990000006');

        $this->travelTo('2026-12-10 08:00:00');
        $this->adminToken = $this->login('awa@chictuktuk.com');
        $this->koffiToken = $this->login('koffi@chictuktuk.com');
        $this->paulToken = $this->login('paul@chictuktuk.com');
    }

    public function test_admin_lectures(): void
    {
        $base = '/api/v1/admin/announcements';
        $this->shot('admin-index', $this->as($this->adminToken)->getJson($base));
        $this->shot('admin-index-sent', $this->as($this->adminToken)->getJson($base.'?filter[status]=sent'));
        $this->shot('admin-index-sorted', $this->as($this->adminToken)->getJson($base.'?sort=-sent_at'));
        $this->shot('admin-index-page-2', $this->as($this->adminToken)->getJson($base.'?page=2&per_page=1'));
        $this->shot('admin-show-sent', $this->as($this->adminToken)->getJson("{$base}/{$this->sent->id}"));
        $this->shot('admin-show-draft', $this->as($this->adminToken)->getJson("{$base}/{$this->draft->id}"));
        $this->shot('admin-recipients', $this->as($this->adminToken)->getJson("{$base}/{$this->sent->id}/recipients"));
        $this->shot('admin-recipients-unread', $this->as($this->adminToken)->getJson("{$base}/{$this->sent->id}/recipients?filter[read]=unread"));
        $this->shot('admin-preview', $this->as($this->adminToken)->postJson("{$base}/recipients/preview", [
            'target_profiles' => ['driver'], 'target_user_ids' => [],
        ]));
        $this->shot('admin-search', $this->as($this->adminToken)->getJson("{$base}/recipients/search?q=sossa"));
        $this->shot('admin-search-on-announcement', $this->as($this->adminToken)->getJson("{$base}/recipients/search?q=sossa&announcement_id={$this->sent->id}"));
        $this->shot('admin-new-recipients', $this->as($this->adminToken)->getJson("{$base}/{$this->sent->id}/recipients/new"));
    }

    public function test_admin_brouillon(): void
    {
        $base = '/api/v1/admin/announcements';
        $created = $this->as($this->adminToken)->postJson($base, [
            'title' => 'Essai', 'body' => 'Un *texte*.', 'target_profiles' => ['client'], 'target_user_ids' => [$this->bella->id],
        ]);
        $this->shot('admin-store', $created);
        $id = $created->json('id');

        $this->shot('admin-update', $this->as($this->adminToken)->putJson("{$base}/{$id}", [
            'title' => 'Essai modifié', 'body' => null, 'target_profiles' => [], 'target_user_ids' => [$this->bella->id],
        ]));
        $attached = $this->as($this->adminToken)->post("{$base}/{$id}/attachments", [
            'file' => UploadedFile::fake()->create('plan.pdf', 100, 'application/pdf'),
        ], ['Accept' => 'application/json']);
        $this->shot('admin-add-attachment', $attached);
        $this->shot('admin-remove-attachment', $this->as($this->adminToken)->deleteJson("{$base}/{$id}/attachments/{$attached->json('attachments.0.id')}"));

        $deleted = $this->as($this->adminToken)->deleteJson("{$base}/{$id}");
        $deleted->assertNoContent();
        $this->assertSame('', $deleted->getContent());
    }

    public function test_admin_envoi(): void
    {
        $base = '/api/v1/admin/announcements';
        $this->shot('admin-send', $this->as($this->adminToken)->postJson("{$base}/{$this->draft->id}/send"));
        $this->shot('admin-remind', $this->as($this->adminToken)->postJson("{$base}/{$this->sent->id}/remind"));

        $this->travel(2)->hours();
        $this->shot('admin-remind-selection', $this->as($this->adminToken)->postJson("{$base}/{$this->sent->id}/remind", [
            'recipient_ids' => [$this->koffiRow->id], 'note' => 'Merci de lire avant lundi.',
        ]));
        $this->shot('admin-add-recipients', $this->as($this->adminToken)->postJson("{$base}/{$this->sent->id}/recipients", [
            'new_from_targeting' => true,
        ]));
        $this->shot('admin-duplicate', $this->as($this->adminToken)->postJson("{$base}/{$this->sent->id}/duplicate"));
        $this->shot('admin-withdraw', $this->as($this->adminToken)->postJson("{$base}/{$this->sent->id}/withdraw"));
    }

    public function test_recus(): void
    {
        $this->shot('my-index', $this->as($this->koffiToken)->getJson('/api/v1/announcements'));
        $this->shot('my-unread-count', $this->as($this->koffiToken)->getJson('/api/v1/announcements/unread-count'));
        $this->shot('my-show', $this->as($this->koffiToken)->getJson("/api/v1/announcements/{$this->sent->id}"));
    }

    /** Toujours en téléchargement, au type enregistré, et `nosniff`. */
    public function test_telechargements(): void
    {
        $admin = $this->as($this->adminToken)->get("/api/v1/admin/announcements/{$this->sent->id}/attachments/{$this->attachment->id}");
        $mine = $this->as($this->koffiToken)->get("/api/v1/announcements/{$this->sent->id}/attachments/{$this->attachment->id}");

        foreach ([$admin, $mine] as $response) {
            $response->assertOk()
                ->assertHeader('Content-Type', 'application/pdf')
                ->assertHeader('X-Content-Type-Options', 'nosniff')
                ->assertDownload('reglement.pdf');
            $this->assertStringStartsWith('attachment', (string) $response->headers->get('Content-Disposition'));
            $this->assertSame('%PDF-1.4 reglement', $response->streamedContent());
        }
    }

    /** Une pièce ne se télécharge que depuis un communiqué reçu, envoyé, et qui la porte. */
    public function test_telechargements_refuses(): void
    {
        $file = $this->withdrawn->attachments()->create([
            'original_name' => 'ancien.pdf', 'mime_type' => 'application/pdf', 'size' => 3, 'path' => 'announcements/ancien/a.pdf',
        ]);
        $this->as($this->koffiToken)->getJson("/api/v1/announcements/{$this->withdrawn->id}/attachments/{$file->id}")
            ->assertStatus(410)->assertJsonPath('code', 'ANNOUNCEMENT_WITHDRAWN');

        // La pièce d'un autre communiqué, demandée par l'adresse d'un communiqué reçu.
        $other = Announcement::factory()->sent()->create();
        $foreign = $other->attachments()->create([
            'original_name' => 'autre.pdf', 'mime_type' => 'application/pdf', 'size' => 3, 'path' => 'announcements/autre/a.pdf',
        ]);
        $this->as($this->koffiToken)->getJson("/api/v1/announcements/{$this->sent->id}/attachments/{$foreign->id}")->assertNotFound();
        $this->as($this->adminToken)->getJson("/api/v1/admin/announcements/{$this->sent->id}/attachments/{$foreign->id}")->assertNotFound();
    }

    public function test_refus(): void
    {
        $base = '/api/v1/admin/announcements';
        $this->shot('refus-withdrawn', $this->as($this->koffiToken)->getJson("/api/v1/announcements/{$this->withdrawn->id}"));
        $this->shot('refus-not-mine', $this->as($this->paulToken)->getJson("/api/v1/announcements/{$this->sent->id}"));
        $this->shot('refus-not-mine-attachment', $this->as($this->paulToken)->getJson("/api/v1/announcements/{$this->sent->id}/attachments/{$this->attachment->id}"));
        $this->shot('refus-not-draft', $this->as($this->adminToken)->putJson("{$base}/{$this->sent->id}", [
            'title' => 'Autre', 'body' => 'x', 'target_profiles' => [], 'target_user_ids' => [],
        ]));
        $this->as($this->adminToken)->postJson("{$base}/{$this->sent->id}/remind")->assertOk();
        $this->shot('refus-reminded-recently', $this->as($this->adminToken)->postJson("{$base}/{$this->sent->id}/remind"));
        $this->shot('refus-remind-draft', $this->as($this->adminToken)->postJson("{$base}/{$this->draft->id}/remind"));
        $this->shot('refus-duplicate-draft', $this->as($this->adminToken)->postJson("{$base}/{$this->draft->id}/duplicate"));
        $this->shot('refus-attachment-missing', $this->as($this->adminToken)->post("{$base}/{$this->draft->id}/attachments", [], ['Accept' => 'application/json']));
        $this->shot('refus-attachment-too-big', $this->as($this->adminToken)->post("{$base}/{$this->draft->id}/attachments", [
            'file' => UploadedFile::fake()->create('gros.pdf', 11264, 'application/pdf'),
        ], ['Accept' => 'application/json']));
        $this->shot('refus-attachment-type', $this->as($this->adminToken)->post("{$base}/{$this->draft->id}/attachments", [
            'file' => UploadedFile::fake()->create('note.txt', 1, 'text/plain'),
        ], ['Accept' => 'application/json']));
        $this->shot('refus-unknown-sort', $this->as($this->adminToken)->getJson($base.'?sort=inconnu'));
    }

    private function shot(string $name, TestResponse $response): void
    {
        $this->snapshot(self::DIR, $name, $response);
    }

    private function account(Profil $profil, string $name, string $email, string $phone): User
    {
        return User::factory()->profil($profil)->create([
            'name' => $name, 'email' => $email, 'phone' => $phone, 'adresse' => 'Cotonou',
            'password' => Hash::make('Bon-mot-de-passe1!'), 'is_active' => true,
        ]);
    }

    private function login(string $email): string
    {
        return $this->postJson('/api/v1/auth/login', ['email' => $email, 'password' => 'Bon-mot-de-passe1!'])->json('token');
    }

    private function as(string $token): static
    {
        Auth::forgetGuards();

        return $this->withHeader('Authorization', 'Bearer '.$token);
    }
}

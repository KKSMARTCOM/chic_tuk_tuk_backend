<?php

namespace Tests\Feature\Api;

use App\Shared\Data\MessageData;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * Une `Data` rendue telle quelle répond 200, même sur un POST (2026-12) : laravel-data
 * renvoie 201 pour tout POST, ce qui aurait changé le statut de `/auth/login` ou de
 * `/admin/users/{user}/status`. Le 201 se demande : `->created()`.
 */
class BaseDataStatusTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Route::post('/api/v1/_test/data/plain', fn () => new MessageData('ok'));
        Route::post('/api/v1/_test/data/created', fn () => (new MessageData('ok'))->created());
        Route::get('/api/v1/_test/data/plain', fn () => new MessageData('ok'));
    }

    public function test_un_post_qui_rend_une_data_repond_200(): void
    {
        $this->postJson('/api/v1/_test/data/plain')->assertStatus(200)->assertExactJson(['message' => 'ok']);
    }

    public function test_une_creation_se_demande(): void
    {
        $this->postJson('/api/v1/_test/data/created')->assertStatus(201)->assertExactJson(['message' => 'ok']);
    }

    public function test_un_get_repond_200(): void
    {
        $this->getJson('/api/v1/_test/data/plain')->assertStatus(200);
    }
}

<?php

namespace Tests\Concerns;

use App\Domains\Identity\Domain\Enums\Profil;
use App\Domains\Identity\Domain\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Testing\TestResponse;
use Spatie\Permission\Models\Permission;

/**
 * Lire l'API au nom d'un administrateur qui n'a que les permissions données.
 */
trait SignsInAdmins
{
    /** @param  list<string>  $permissions */
    protected function adminToken(array $permissions): string
    {
        $user = User::factory()->profil(Profil::Admin)->create(['password' => Hash::make('bon-mot-de-passe')]);
        foreach ($permissions as $permission) {
            $user->givePermissionTo(Permission::firstOrCreate(['name' => $permission, 'guard_name' => 'web']));
        }

        return $this->postJson('/api/v1/auth/login', ['email' => $user->email, 'password' => 'bon-mot-de-passe'])->json('token');
    }

    /** Le garde mémorise l'utilisateur entre deux requêtes d'un même test. */
    protected function getAs(string $token, string $path): TestResponse
    {
        Auth::forgetGuards();

        return $this->withHeader('Authorization', "Bearer {$token}")->getJson('/api/v1'.$path);
    }

    /** Le nombre de requêtes SQL d'un appel réussi, le même quel que soit le volume lu. */
    protected function countQueries(string $token, string $path): int
    {
        // Un premier appel remplit le cache des permissions : il ne doit pas fausser le compte.
        $this->getAs($token, $path)->assertOk();
        DB::enableQueryLog();
        DB::flushQueryLog();
        $this->getAs($token, $path)->assertOk();
        $count = count(DB::getQueryLog());
        DB::disableQueryLog();

        return $count;
    }
}

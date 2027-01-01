<?php

namespace Tests\Feature\Database;

use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Chaque connexion à PostgreSQL est réglée par l'application, pas par le serveur. */
class PostgresConnectorTest extends TestCase
{
    public function test_postgresql_ne_compile_pas_les_requetes(): void
    {
        $this->assertSame('off', DB::scalar('show jit'));

        DB::purge();
        $this->assertSame('off', DB::scalar('show jit'));
    }
}

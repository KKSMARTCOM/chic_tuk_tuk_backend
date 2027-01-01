<?php

namespace App\Shared\Database;

use Illuminate\Database\Connectors\PostgresConnector as BaseConnector;
use PDO;

/**
 * La connexion à PostgreSQL, sans compilation des requêtes (JIT).
 *
 * ⚠️ PostgreSQL compile une requête qu'il estime coûteuse. Sur nos volumes, il y passe bien plus de
 * temps qu'à la lire : la recherche des paiements prenait 830 ms au lieu de 50 à partir d'environ
 * 14 000 lignes, d'un jour à l'autre, sans que rien n'ait changé dans le code.
 */
final class PostgresConnector extends BaseConnector
{
    public function connect(array $config): PDO
    {
        $connection = parent::connect($config);
        $connection->exec('set jit = off');

        return $connection;
    }
}

<?php

declare(strict_types=1);

namespace Omnitrix\Core\Database\Driver\SQLite;

use InvalidArgumentException;
use Omnitrix\Core\Database\Config\DatabaseConfig;
use Omnitrix\Core\Database\Connection\PdoConnection;
use Omnitrix\Core\Database\Contracts\ConnectionInterface;
use Omnitrix\Core\Database\Contracts\DriverInterface;
use Omnitrix\Core\Database\Contracts\GrammarInterface;
use Omnitrix\Core\Database\Exception\ConnectionException;
use Omnitrix\Core\Support\Id;
use PDO;
use PDOException;

use function dirname;
use function extension_loaded;

final class SqliteDriver implements DriverInterface
{
    public function name(): string
    {
        return 'sqlite';
    }

    public function grammar(): GrammarInterface
    {
        return new SqliteGrammar();
    }

    public function connect(DatabaseConfig $config): ConnectionInterface
    {
        if (!extension_loaded('pdo_sqlite')) {
            throw new ConnectionException('The sqlite driver requires ext-pdo_sqlite');
        }
        $path = $config->database;
        if ($path !== ':memory:') {
            $dir = dirname($path);
            if (!is_dir($dir) && !@mkdir($dir, 0o775, true) && !is_dir($dir)) {
                throw new ConnectionException("Cannot create SQLite database directory: {$dir}");
            }
        }
        try {
            $pdo = new PDO('sqlite:' . $path, options: [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION] + $config->options);
            $pdo->exec('PRAGMA busy_timeout = ' . (int) round($config->connectTimeout * 1000));
            $pdo->exec('PRAGMA foreign_keys = ON');
        } catch (PDOException $e) {
            throw new ConnectionException("Could not open SQLite database {$path}: " . $e->getMessage(), 0, $e);
        }

        return new PdoConnection($pdo, $config->name . ':' . Id::generate(), static function (PDO $pdo, float $seconds): void {
            if ($seconds > 0) {
                throw new InvalidArgumentException('SQLite does not support server-side statement timeouts');
            }
        });
    }
}

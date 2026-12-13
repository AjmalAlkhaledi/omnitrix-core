<?php

declare(strict_types=1);

namespace Omnitrix\Core\Tests\Unit\Database;

use Omnitrix\Core\Database\Config\DatabaseConfig;
use Omnitrix\Core\Database\Config\PoolConfig;
use Omnitrix\Core\Database\Exception\ConnectionException;
use Omnitrix\Core\Database\Exception\ConstraintViolationException;
use Omnitrix\Core\Database\Exception\DeadlockException;
use Omnitrix\Core\Database\Exception\ErrorClassifier;
use Omnitrix\Core\Database\Exception\LockWaitTimeoutException;
use Omnitrix\Core\Database\Exception\QueryException;
use Omnitrix\Core\Database\Exception\QueryTimeoutException;
use Omnitrix\Core\Database\Exception\UniqueConstraintViolationException;
use Omnitrix\Core\Runtime\Config\InvalidConfigurationException;
use Omnitrix\Core\Tests\Support\TestCase;
use PDOException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

#[CoversClass(DatabaseConfig::class)]
#[CoversClass(PoolConfig::class)]
#[CoversClass(ErrorClassifier::class)]
#[CoversClass(QueryException::class)]
final class DatabaseConfigAndErrorsTest extends TestCase
{
    public function testDefaultsAndExplicitValues(): void
    {
        self::assertSame('sqlite', DatabaseConfig::fromArray([])->driver);
        self::assertStringEndsWith('database/database.sqlite', DatabaseConfig::fromArray([])->database);
        $c = DatabaseConfig::fromArray(['driver' => 'mysql', 'database' => 'app']);
        self::assertSame('mysql', $c->driver);
        self::assertSame('127.0.0.1', $c->host);
        self::assertSame(3306, $c->port);
        self::assertSame('utf8mb4', $c->charset);
        self::assertSame(1, $c->pool->min);
        self::assertSame(10, $c->pool->max);
        self::assertSame(5.0, $c->pool->acquireTimeout);
        self::assertSame(30.0, $c->statementTimeout);
        self::assertTrue($c->strict);

        $c = DatabaseConfig::fromArray(['driver' => 'mariadb', 'database' => 'x', 'port' => 33306, 'password' => 's', 'pool' => ['min' => 2, 'max' => 4, 'acquire_timeout' => 1, 'idle_timeout' => 0], 'connect_timeout' => 2, 'statement_timeout' => 0], 'analytics');
        self::assertSame('analytics', $c->name);
        self::assertSame(2, $c->pool->min);
        self::assertSame(1.0, $c->pool->acquireTimeout);
        self::assertSame(0.0, $c->pool->idleTimeout);
        self::assertSame(2.0, $c->connectTimeout);

        $c = DatabaseConfig::fromArray(['driver' => 'postgres', 'database' => 'app']);
        self::assertSame('pgsql', $c->driver, 'postgres and postgresql are aliases');
        self::assertSame(5432, $c->port);
        self::assertSame('postgres', $c->username);
        self::assertSame('utf8', $c->charset);
        self::assertSame('public', $c->schema);
        self::assertSame('reporting', DatabaseConfig::fromArray(['driver' => 'pgsql', 'database' => 'app', 'schema' => 'reporting'])->schema);
    }

    /** @return iterable<string, array{array<string, mixed>, string}> */
    public static function invalid(): iterable
    {
        yield 'missing database' => [['driver' => 'mysql'], 'database.default.database'];
        yield 'unknown key' => [['database' => 'x', 'hostname' => 'h'], 'database.default.hostname'];
        yield 'bad driver' => [['database' => 'x', 'driver' => 'sqlsrv'], 'database.default.driver'];
        yield 'min > max' => [['driver' => 'mysql', 'database' => 'x', 'pool' => ['min' => 5, 'max' => 2]], 'database.default.pool.min'];
        yield 'bad pool key' => [['driver' => 'mysql', 'database' => 'x', 'pool' => ['size' => 2]], 'database.default.pool.size'];
        yield 'null driver' => [['driver' => null, 'database' => 'app'], 'database.default.driver'];
        yield 'memory pool' => [['driver' => 'sqlite', 'database' => ':memory:', 'pool' => ['max' => 2]], 'database.default.pool'];
        yield 'legacy implicit mysql' => [['database' => 'app'], 'database.default.driver'];
        yield 'legacy host only' => [['host' => 'localhost'], 'database.default.driver'];
        yield 'port range' => [['driver' => 'mysql', 'database' => 'x', 'port' => 0], 'database.default.port'];
        yield 'options keys' => [['driver' => 'mysql', 'database' => 'x', 'options' => ['a' => 1]], 'database.default.options'];
    }

    /** @param array<string, mixed> $input */
    #[DataProvider('invalid')]
    public function testRejectsInvalid(array $input, string $path): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessage("'{$path}'");
        DatabaseConfig::fromArray($input);
    }

    /** @return iterable<string, array{string, int, string, class-string}> */
    public static function errors(): iterable
    {
        yield 'gone away' => ['HY000', 2006, 'MySQL server has gone away', ConnectionException::class];
        yield 'lost connection' => ['HY000', 2013, 'Lost connection to MySQL server during query', ConnectionException::class];
        yield 'refused' => ['HY000', 2002, 'Connection refused', ConnectionException::class];
        yield 'too many connections' => ['08004', 1040, 'Too many connections', ConnectionException::class];
        yield 'deadlock' => ['40001', 1213, 'Deadlock found when trying to get lock', DeadlockException::class];
        yield 'lock wait' => ['HY000', 1205, 'Lock wait timeout exceeded', LockWaitTimeoutException::class];
        yield 'mariadb statement time' => ['70100', 1969, 'Query execution was interrupted (max_statement_time exceeded)', QueryTimeoutException::class];
        yield 'mysql execution time' => ['HY000', 3024, 'Query execution was interrupted, maximum statement execution time exceeded', QueryTimeoutException::class];
        yield 'duplicate' => ['23000', 1062, "Duplicate entry 'a' for key 'users.email'", UniqueConstraintViolationException::class];
        yield 'fk' => ['23000', 1452, 'Cannot add or update a child row', ConstraintViolationException::class];
        yield 'not null' => ['23000', 1048, "Column 'name' cannot be null", ConstraintViolationException::class];
        yield 'syntax' => ['42000', 1064, 'You have an error in your SQL syntax', QueryException::class];
        // PostgreSQL: pdo_pgsql reports driver code 7 for every server error; the SQLSTATE decides.
        yield 'SQLite busy' => ['HY000', 5, 'database is locked', LockWaitTimeoutException::class];
        yield 'pg deadlock' => ['40P01', 7, 'ERROR:  deadlock detected', DeadlockException::class];
        yield 'pg serialization' => ['40001', 7, 'ERROR:  could not serialize access due to concurrent update', DeadlockException::class];
        yield 'pg lock timeout' => ['55P03', 7, 'ERROR:  canceling statement due to lock timeout', LockWaitTimeoutException::class];
        yield 'pg statement timeout' => ['57014', 7, 'ERROR:  canceling statement due to statement timeout', QueryTimeoutException::class];
        yield 'pg unique' => ['23505', 7, 'ERROR:  duplicate key value violates unique constraint "users_email_unique"', UniqueConstraintViolationException::class];
        yield 'pg fk' => ['23503', 7, 'ERROR:  insert or update on table "posts" violates foreign key constraint', ConstraintViolationException::class];
        yield 'pg not null' => ['23502', 7, 'ERROR:  null value in column "name" violates not-null constraint', ConstraintViolationException::class];
        yield 'pg admin shutdown' => ['57P01', 7, 'FATAL:  terminating connection due to administrator command', ConnectionException::class];
        yield 'pg closed' => ['HY000', 7, 'server closed the connection unexpectedly', ConnectionException::class];
        yield 'pg syntax' => ['42601', 7, 'ERROR:  syntax error at or near "selec"', QueryException::class];
    }

    /** @param class-string $expected */
    #[DataProvider('errors')]
    public function testClassifiesPdoErrors(string $sqlState, int $code, string $message, string $expected): void
    {
        $pdo = new PDOException("SQLSTATE[{$sqlState}]: {$message}");
        $pdo->errorInfo = [$sqlState, $code, $message];
        $classified = ErrorClassifier::classify($pdo, 'select * from t where id = ?', [1]);

        self::assertInstanceOf($expected, $classified);
        self::assertSame($code, $classified->getCode());
        self::assertSame($pdo, $classified->getPrevious());
        if ($classified instanceof QueryException) {
            self::assertSame($sqlState, $classified->sqlState());
            self::assertSame(1, $classified->bindingCount());
            self::assertStringContainsString('select * from t', $classified->getMessage());
            self::assertStringNotContainsString('1]', $classified->sql(), 'bindings never appear in messages');
        }
    }
}

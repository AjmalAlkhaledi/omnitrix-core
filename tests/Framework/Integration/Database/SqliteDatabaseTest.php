<?php

declare(strict_types=1);

namespace Omnitrix\Tests\Integration\Database;

use InvalidArgumentException;
use Omnitrix\Application;
use Omnitrix\Core\Database\Driver\SQLite\SqliteDriver;
use Omnitrix\Core\Database\Exception\ConstraintViolationException;
use Omnitrix\Core\Database\Pool\PooledConnection;
use Omnitrix\Database\Migrations\Migrator;
use Omnitrix\Database\Schema\Schema;
use Omnitrix\Facades\DB;
use Omnitrix\Tests\Support\Models\User;
use Omnitrix\Tests\Support\TestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use RuntimeException;

use function dirname;

#[CoversClass(SqliteDriver::class)]
final class SqliteDatabaseTest extends TestCase
{
    public function testDuplicateKeyIsDistinguishedFromOtherConstraintErrors(): void
    {
        $app = Application::create(['database' => ['driver' => 'sqlite', 'database' => ':memory:']]);
        $app->withServices(static function (): void {
            $db = DB::connection();
            $db->execute('CREATE TABLE items (code TEXT UNIQUE)');
            $db->table('items')->insert(['code' => 'sample']);
            try {
                $db->table('items')->insert(['code' => 'sample']);
                self::fail('Duplicate accepted');
            } catch (\Omnitrix\Core\Database\Exception\UniqueConstraintViolationException) {
                self::assertSame(1, $db->table('items')->count());
            }
        });
    }

    public function testValidInsertOnSameConnectionAfterForeignKeyViolation(): void
    {
        Application::create(['database' => ['driver' => 'sqlite', 'database' => ':memory:']])->withServices(static function (): void {
            DB::connection()->transaction(static function (PooledConnection $connection): void {
                $connection->execute('CREATE TABLE parents (id INTEGER PRIMARY KEY)');
                $connection->execute('CREATE TABLE children (parent_id INTEGER REFERENCES parents(id))');
                $connection->execute('INSERT INTO parents (id) VALUES (1)');
                $insert = 'INSERT INTO children (parent_id) VALUES (?)';
                try {
                    $connection->execute($insert, [2]);
                    self::fail('Expected a foreign key violation');
                } catch (ConstraintViolationException) {
                    self::assertSame([], $connection->select('SELECT parent_id FROM children'));
                }
                self::assertSame(1, $connection->execute($insert, [1]));
                self::assertSame([['parent_id' => 1]], $connection->select('SELECT parent_id FROM children'));
            });
        });
    }

    public function testOffsetAndLimitedWritesOnTheSelectedRows(): void
    {
        Application::create(['database' => ['driver' => 'sqlite', 'database' => ':memory:']])->withServices(static function (): void {
            $db = DB::connection();
            $db->execute('CREATE TABLE records (id INTEGER PRIMARY KEY, value TEXT)');
            $db->table('records')->insert([['value' => 'a'], ['value' => 'b'], ['value' => 'c']]);
            self::assertSame([2, 3], array_column($db->table('records')->orderBy('id')->offset(1)->get(), 'id'));
            self::assertSame(1, $db->table('records')->orderByDesc('id')->limit(1)->update(['value' => 'last']));
            self::assertSame(1, $db->table('records')->where('id', '>', 0)->orderBy('id')->limit(1)->delete());
            self::assertSame(['b', 'last'], array_column($db->table('records')->orderBy('id')->get(), 'value'));
        });
    }

    public function testLimitedWritesRespectThePredicateWhenRowidIsAnApplicationColumn(): void
    {
        Application::create(['database' => ['driver' => 'sqlite', 'database' => ':memory:']])->withServices(static function (): void {
            $db = DB::connection();
            $db->execute('CREATE TABLE items (id INTEGER PRIMARY KEY, _rowid_ TEXT, active INTEGER NOT NULL DEFAULT 0)');
            $db->table('items')->insert([['id' => 1, '_rowid_' => 'group'], ['id' => 2, '_rowid_' => 'group']]);

            $updated = $db->table('items')->where('id', 1)->limit(1)->update(['active' => 1]);
            $untouched = $db->table('items')->where('id', 2)->value('active');
            $deleted = $db->table('items')->where('id', 1)->limit(1)->delete();
            self::assertSame([1, 0, 1, [2]], [$updated, $untouched, $deleted, array_column($db->table('items')->get(), 'id')]);
        });
    }

    public function testLimitedWriteUsesWholeCompositeKeyWithoutRowid(): void
    {
        Application::create(['database' => ['driver' => 'sqlite', 'database' => ':memory:']])->withServices(static function (): void {
            $db = DB::connection();
            $db->execute('CREATE TABLE pairs (a TEXT, b TEXT, n INTEGER, PRIMARY KEY (a, b)) WITHOUT ROWID');
            $db->table('pairs')->insert([['a' => 'x', 'b' => '1', 'n' => 1], ['a' => 'x', 'b' => '2', 'n' => 2]]);
            self::assertSame(1, $db->table('pairs')->where('a', 'x')->orderByDesc('n')->limit(1)->update(['n' => 3]));
            self::assertSame(1, $db->table('pairs')->where('a', 'x')->orderByDesc('n')->limit(1)->delete());
            self::assertSame([['a' => 'x', 'b' => '1', 'n' => 1]], $db->table('pairs')->get());
        });
    }

    public function testLimitedWriteRefusesATableWithoutAnAddressableKey(): void
    {
        Application::create(['database' => ['driver' => 'sqlite', 'database' => ':memory:']])->withServices(static function (): void {
            $db = DB::connection();
            $db->execute('CREATE TABLE items (rowid TEXT, _ROWID_ TEXT, oid TEXT)');
            $db->table('items')->insert([['rowid' => 'r', '_ROWID_' => 'r', 'oid' => 'r'], ['rowid' => 'r', '_ROWID_' => 'r', 'oid' => 'r']]);
            try {
                $db->table('items')->where('oid', 'r')->limit(1)->delete();
                self::fail('Cannot safely identify an individual row');
            } catch (InvalidArgumentException $e) {
                self::assertStringContainsString('row identity', $e->getMessage());
            }
            self::assertSame(2, $db->table('items')->count());
        });
    }

    public function testQualifiedLimitedWriteInspectsTheTableNamedInTheSql(): void
    {
        Application::create(['database' => ['driver' => 'sqlite', 'database' => ':memory:']])->withServices(static function (): void {
            $db = DB::connection();
            $db->execute('CREATE TABLE " items" (id INTEGER PRIMARY KEY)');
            $db->execute('CREATE TABLE items (id INTEGER PRIMARY KEY, _rowid_ TEXT)');
            $db->table('items')->insert([['id' => 1, '_rowid_' => 'group'], ['id' => 2, '_rowid_' => 'group']]);
            self::assertSame(1, $db->table('main. items')->where('id', 1)->limit(1)->delete());
            self::assertSame([2], array_column($db->table('items')->get(), 'id'));
        });
    }

    public function testFailedMigrationRollsBackItsTableAndRecord(): void
    {
        $dir = sys_get_temp_dir() . '/omnitrix-migration-' . bin2hex(random_bytes(8));
        mkdir($dir);
        $fixture = $dir . '/001_failing.php';
        file_put_contents($fixture, <<<'PHP'
            <?php
            use Omnitrix\Database\Migrations\Migration;
            use Omnitrix\Database\Schema\Blueprint;
            use Omnitrix\Database\Schema\Schema;
            return new class extends Migration {
                public function up(Schema $schema): void {
                    $schema->create('unfinished', static fn(Blueprint $t) => $t->id());
                    throw new RuntimeException('migration interrupted');
                }
                public function down(Schema $schema): void {}
            };
            PHP);
        try {
            Application::create(['database' => ['driver' => 'sqlite', 'database' => ':memory:']])->withServices(static function () use ($dir): void {
                $m = new Migrator(DB::manager(), $dir);
                try {
                    $m->migrate();
                    self::fail('Expected migration failure');
                } catch (RuntimeException $e) {
                    self::assertSame('migration interrupted', $e->getMessage());
                }
                self::assertFalse((new Schema(DB::connection()))->hasTable('unfinished'));
                self::assertSame([], $m->ran());
            });
        } finally {
            unlink($fixture);
            rmdir($dir);
        }
    }

    public function testFileBackedMigrationsModelsAndTransactions(): void
    {
        $file = sys_get_temp_dir() . '/omnitrix-' . bin2hex(random_bytes(8)) . '.sqlite';
        $app = Application::create(['database' => ['driver' => 'sqlite', 'database' => $file]]);
        $run = static fn(): Migrator => new Migrator(DB::manager(), dirname(__DIR__, 2) . '/Fixtures/migrations');
        try {
            $app->withServices(static function () use ($run): void {
                $m = $run();
                self::assertCount(3, $m->migrate());
                $schema = new Schema(DB::connection());
                self::assertTrue($schema->hasColumn('users', 'name'));
                self::assertSame(['comments', 'migrations', 'post_tag', 'posts', 'profiles', 'tags', 'users'], $schema->tables());
                $user = User::create(['name' => 'Ada', 'email' => 'a@example.test', 'password' => 'x']);
                self::assertSame(1, $user->id);
                $user->posts()->create(['title' => 'Hello']);
                try {
                    DB::connection()->transaction(static function () use ($user): void {
                        $user->delete();
                        throw new RuntimeException('roll back');
                    });
                } catch (RuntimeException $e) {
                    self::assertSame('roll back', $e->getMessage());
                }
            });
            $app->withServices(static function () use ($run): void {
                $m = $run();
                self::assertSame([], $m->migrate());
                $u = User::findOrFail(1);
                self::assertSame(['Hello'], $u->posts->pluck('title'));
                $u->delete();
                self::assertSame(0, DB::connection()->table('posts')->count());
                self::assertCount(3, $m->fresh());
                self::assertCount(3, $m->rollback());
            });
        } finally {
            if (is_file($file)) {
                unlink($file);
            }
        }
    }
}

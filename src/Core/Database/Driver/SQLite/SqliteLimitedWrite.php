<?php

declare(strict_types=1);

namespace Omnitrix\Core\Database\Driver\SQLite;

use InvalidArgumentException;
use Omnitrix\Core\Database\Database;
use Omnitrix\Core\Database\Query\QueryExecutorInterface;

use function is_string;

/** Portable ordered/limited writes without relying on SQLITE_ENABLE_UPDATE_DELETE_LIMIT. @internal */
final class SqliteLimitedWrite
{
    /** @param list<mixed> $bindings SET bindings followed by WHERE bindings */
    public static function execute(QueryExecutorInterface $executor, string $wrappedTable, string $head, string $selection, array $bindings): int
    {
        if (!$executor instanceof Database) {
            throw new InvalidArgumentException('A limited SQLite write needs a transactional database executor');
        }
        // Metadata and mutation must see the same schema, including temp tables, even with a pool.
        $write = static function () use ($executor, $wrappedTable, $head, $selection, $bindings): int {
            $key = self::identity($executor, $wrappedTable);
            $columns = implode(', ', $key);

            return $executor->execute("{$head} where ({$columns}) in (select {$columns} from {$wrappedTable}{$selection})", $bindings);
        };

        return $executor->inTransaction() ? $write() : $executor->transaction($write);
    }

    /** @return non-empty-list<string> SQL expressions identifying at most one row */
    private static function identity(Database $db, string $table): array
    {
        // Use exactly the identifier and optional alias emitted by wrapTable(), not a
        // second interpretation of the caller's spelling (spaces, quotes, qualification).
        $quoted = '"((?:[^"]|"")+)"';
        if (preg_match('/^(?:' . $quoted . '\.)?' . $quoted . '(?: as "(?:[^"]|"")+")?$/D', $table, $parts) !== 1) {
            throw new InvalidArgumentException("Cannot determine SQLite row identity for {$table}");
        }
        $name = str_replace('""', '"', $parts[2]);
        $schema = $parts[1] === '' ? null : str_replace('""', '"', $parts[1]);
        $columns = $schema === null
            ? $db->select('select name, pk, "notnull" from pragma_table_xinfo(?) order by pk', [$name])
            : $db->select('select name, pk, "notnull" from pragma_table_xinfo(?, ?) order by pk', [$name, $schema]);
        $declared = [];
        $primary = [];
        $notNull = true;
        foreach ($columns as $column) {
            if (!is_string($column['name']) || !is_numeric($column['pk']) || !is_numeric($column['notnull'])) {
                throw new InvalidArgumentException('Cannot determine SQLite row identity from column metadata');
            }
            $columnName = $column['name'];
            $declared[strtolower($columnName)] = true;
            if ((int) $column['pk'] > 0) {
                $primary[] = '"' . str_replace('"', '""', $columnName) . '" collate binary';
                $notNull = $notNull && (int) $column['notnull'] === 1;
            }
        }
        // Includes WITHOUT ROWID tables. Compare stored keys, not a potentially broader
        // default column collation than the one used by the PRIMARY KEY index.
        if ($primary !== [] && $notNull) {
            return $primary;
        }
        if ($columns !== []) {
            foreach (['_rowid_', 'rowid', 'oid'] as $alias) {
                if (!isset($declared[$alias])) {
                    return [$alias]; // bare keyword, never a double-quoted string literal
                }
            }
        }
        throw new InvalidArgumentException("No safe SQLite row identity for a limited write on {$table}");
    }
}

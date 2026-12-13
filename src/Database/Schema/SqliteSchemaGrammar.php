<?php

declare(strict_types=1);

namespace Omnitrix\Database\Schema;

use InvalidArgumentException;

use function in_array;

final class SqliteSchemaGrammar implements SchemaGrammarInterface
{
    use StandardSchemaDdl;

    public function compile(Blueprint $blueprint): array
    {
        if ($blueprint->creating) {
            return $this->createTableStatements($blueprint);
        }
        if ($blueprint->foreignKeys() !== [] || $blueprint->droppedForeignKeys() !== []) {
            throw new InvalidArgumentException('SQLite foreign keys must be defined when creating the table');
        }
        $table = $this->wrap($blueprint->table);
        $sql = [];
        foreach ($blueprint->droppedIndexes() as $index) {
            $sql[] = 'DROP INDEX ' . $this->wrap($index);
        }
        foreach ($blueprint->renamedColumns() as $rename) {
            $sql[] = "ALTER TABLE {$table} RENAME COLUMN " . $this->wrap($rename['from']) . ' TO ' . $this->wrap($rename['to']);
        }
        foreach ($blueprint->columns() as $column) {
            $sql[] = "ALTER TABLE {$table} ADD COLUMN " . $this->column($column);
        }
        foreach ($blueprint->droppedColumns() as $name) {
            $sql[] = "ALTER TABLE {$table} DROP COLUMN " . $this->wrap($name);
        }
        foreach ($blueprint->indexes() as $index) {
            $sql[] = $this->createIndex($blueprint->table, $index);
        }

        return $sql;
    }

    private function column(ColumnDefinition $column): string
    {
        $name = $this->wrap($column->name);
        if ($column->autoIncrement) {
            return $name . ' INTEGER PRIMARY KEY AUTOINCREMENT';
        }
        $type = match ($column->type) {
            'tinyint', 'smallint', 'int', 'bigint', 'boolean' => 'INTEGER',
            'float', 'double' => 'REAL',
            'decimal' => 'NUMERIC',
            'blob' => 'BLOB',
            'text', 'mediumtext', 'longtext', 'char', 'varchar', 'json', 'enum', 'date', 'time', 'datetime', 'timestamp' => 'TEXT',
            default => throw new InvalidArgumentException("Unsupported SQLite column type '{$column->type}'"),
        };
        $sql = $name . ' ' . $type . ($column->nullable ? '' : ' NOT NULL');
        if ($column->primary) {
            $sql .= ' PRIMARY KEY';
        }
        if ($column->collation !== null) {
            $sql .= ' COLLATE ' . $this->wrap($column->collation);
        }
        if ($column->useCurrent) {
            $sql .= ' DEFAULT CURRENT_TIMESTAMP';
        } elseif ($column->hasDefault) {
            $sql .= ' DEFAULT ' . $this->defaultValue($column->default);
        }
        if ($column->type === 'enum') {
            $sql .= ' CHECK (' . $name . ' IN (' . implode(', ', array_map($this->quote(...), $this->values($column->parameters['values'] ?? []))) . '))';
        }

        return $sql;
    }

    /** @param array{type: string, columns: list<string>, name: string} $index */
    private function createIndex(string $table, array $index): string
    {
        if (!in_array($index['type'], ['index', 'unique'], true)) {
            throw new InvalidArgumentException('Unsupported SQLite index operation: ' . $index['type']);
        }

        return 'CREATE ' . ($index['type'] === 'unique' ? 'UNIQUE ' : '') . 'INDEX ' . $this->wrap($index['name']) . ' ON ' . $this->wrap($table) . ' (' . $this->columns($index['columns']) . ')';
    }

    public function currentSchema(): string
    {
        return "'main'";
    }

    public function compileDropAll(array $tables): array
    {
        return array_map(fn(string $table): string => $this->compileDrop($table, true), $tables);
    }
}

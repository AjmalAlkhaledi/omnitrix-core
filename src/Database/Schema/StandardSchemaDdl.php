<?php

declare(strict_types=1);

namespace Omnitrix\Database\Schema;

use InvalidArgumentException;
use Omnitrix\Core\Database\Query\Expression;

use function array_map;
use function implode;
use function is_bool;
use function is_float;
use function is_int;
use function is_string;
use function str_replace;

/** DDL shared by PostgreSQL and SQLite. @internal */
trait StandardSchemaDdl
{
    /** @return list<string> */
    private function createTableStatements(Blueprint $blueprint): array
    {
        $lines = array_map(fn(ColumnDefinition $c): string => $this->column($c), $blueprint->columns());
        foreach ($blueprint->indexes() as $index) {
            if ($index['type'] === 'primary') {
                $lines[] = 'PRIMARY KEY (' . $this->columns($index['columns']) . ')';
            }
        }
        foreach ($blueprint->foreignKeys() as $foreign) {
            $lines[] = $this->foreignClause($blueprint, $foreign);
        }
        $statements = ['CREATE TABLE ' . $this->wrap($blueprint->table) . " (\n    " . implode(",\n    ", $lines) . "\n)"];
        foreach ($blueprint->indexes() as $index) {
            if ($index['type'] !== 'primary') {
                $statements[] = $this->createIndex($blueprint->table, $index);
            }
        }

        return $statements;
    }

    public function compileDrop(string $table, bool $ifExists): string
    {
        return 'DROP TABLE ' . ($ifExists ? 'IF EXISTS ' : '') . $this->wrap($table);
    }

    public function compileRename(string $from, string $to): string
    {
        return 'ALTER TABLE ' . $this->wrap($from) . ' RENAME TO ' . $this->wrap($to);
    }

    public function wrap(string $identifier): string
    {
        return '"' . str_replace('"', '""', $identifier) . '"';
    }

    private function foreignClause(Blueprint $blueprint, ForeignKeyDefinition $foreign): string
    {
        if ($foreign->on === null) {
            throw new InvalidArgumentException('Foreign key on ' . implode(', ', $foreign->columns) . " of '{$blueprint->table}' needs a referenced table (->on())");
        }
        $name = $foreign->name ?? $blueprint->indexName('foreign', $foreign->columns);

        return 'CONSTRAINT ' . $this->wrap($name) . ' FOREIGN KEY (' . $this->columns($foreign->columns) . ')'
            . ' REFERENCES ' . $this->wrap($foreign->on) . ' (' . $this->columns($foreign->references) . ')'
            . ' ON DELETE ' . $foreign->onDelete . ' ON UPDATE ' . $foreign->onUpdate;
    }

    /** @param list<string> $columns */
    private function columns(array $columns): string
    {
        return implode(', ', array_map($this->wrap(...), $columns));
    }

    /**
     * @param int|list<string> $values
     *
     * @return list<string>
     */
    private function values(int|array $values): array
    {
        return is_int($values) ? [] : $values;
    }

    private function defaultValue(string|int|float|bool|Expression|null $value): string
    {
        return match (true) {
            $value === null => 'NULL',
            is_bool($value) => $value ? 'TRUE' : 'FALSE',
            is_int($value), is_float($value) => (string) $value,
            is_string($value) => $this->quote($value),
            default => $value->sql,
        };
    }

    private function quote(string $value): string
    {
        // standard_conforming_strings is on by default: only the quote is escaped.
        return "'" . str_replace("'", "''", $value) . "'";
    }
}

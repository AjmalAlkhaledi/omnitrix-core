<?php

declare(strict_types=1);

namespace Omnitrix\Core\Database\Driver\SQLite;

use Omnitrix\Core\Database\Contracts\GrammarInterface;

/** SQLite identifier quoting and dialect fragments. */
final class SqliteGrammar implements GrammarInterface
{
    use \Omnitrix\Core\Database\Driver\QuotesIdentifiers;

    public function parameter(): string
    {
        return '?';
    }

    public function compileLimitOffset(?int $limit, ?int $offset): string
    {
        $sql = $limit !== null ? ' limit ' . $limit : '';
        if ($offset !== null && $offset > 0) {
            $sql .= ($limit === null ? ' limit -1' : '') . ' offset ' . $offset;
        }

        return $sql;
    }

    public function supportsReturning(): bool
    {
        return true;
    }

    public function dialect(): string
    {
        return 'sqlite';
    }

    public function supportsLimitedWrites(): bool
    {
        return false;
    }

    public function compileInsertGetId(string $insert, string $key): string
    {
        return $insert . ' returning ' . $this->wrap($key);
    }
}

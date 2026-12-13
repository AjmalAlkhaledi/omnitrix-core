<?php

declare(strict_types=1);

namespace Omnitrix\Core\Database\Driver\PostgreSQL;

use Omnitrix\Core\Database\Contracts\GrammarInterface;

/** PostgreSQL identifier quoting and dialect fragments. */
final class PgSqlGrammar implements GrammarInterface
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
            $sql .= ' offset ' . $offset;
        }

        return $sql;
    }

    public function supportsReturning(): bool
    {
        return true;
    }

    public function dialect(): string
    {
        return 'pgsql';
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

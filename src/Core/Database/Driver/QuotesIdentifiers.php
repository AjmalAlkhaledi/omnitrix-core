<?php

declare(strict_types=1);

namespace Omnitrix\Core\Database\Driver;

use function count;
use function explode;
use function implode;
use function preg_split;
use function str_replace;
use function stripos;
use function trim;

/** Standard SQL double-quoted identifiers. @internal */
trait QuotesIdentifiers
{
    public function wrap(string $identifier): string
    {
        $identifier = trim($identifier);
        if ($identifier === '*') {
            return '*';
        }
        if (stripos($identifier, ' as ') !== false) {
            $parts = preg_split('/\s+as\s+/i', $identifier, 2);
            if ($parts !== false && count($parts) === 2) {
                return $this->wrap($parts[0]) . ' as ' . $this->wrapSegment($parts[1]);
            }
        }
        $segments = explode('.', $identifier);
        foreach ($segments as $i => $segment) {
            $segments[$i] = $segment === '*' ? '*' : $this->wrapSegment($segment);
        }

        return implode('.', $segments);
    }

    public function wrapTable(string $table): string
    {
        return $this->wrap($table);
    }

    private function wrapSegment(string $segment): string
    {
        return '"' . str_replace('"', '""', trim($segment)) . '"';
    }
}

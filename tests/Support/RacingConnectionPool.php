<?php

/**
 * Connections to the database, where another request adds a record just before the first write
 *
 * @category  Tollwerk
 * @package   Tollwerk\TwAntibot
 * @author    Joschi Kuphal <joschi@tollwerk.de>
 * @copyright 2026 tollwerk GmbH
 * @license   https://spdx.org/licenses/GPL-2.0-or-later.html GPL-2.0-or-later
 * @link      https://code.tollwerk.net/tollwerk/typo3/extensions/tw-antibot
 */

declare(strict_types=1);

namespace Tollwerk\TwAntibot\Tests\Support;

use Doctrine\DBAL\Exception as DBALException;
use Override;
use TYPO3\CMS\Core\Database\Connection;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Database\Query\QueryBuilder;

/**
 * Connections to the database, where another request adds a record just before the first write
 *
 * Reads go through query builders, writes through a connection: a record added when a connection is asked for, other
 * than the one of a query builder, comes after the reads and before the write, as one of a request running at the
 * same time would.
 *
 * @category  Tollwerk
 * @package   Tollwerk\TwAntibot
 * @author    Joschi Kuphal <joschi@tollwerk.de>
 * @copyright 2026 tollwerk GmbH
 * @license   https://spdx.org/licenses/GPL-2.0-or-later.html GPL-2.0-or-later
 * @link      https://code.tollwerk.net/tollwerk/typo3/extensions/tw-antibot
 */
final class RacingConnectionPool extends ConnectionPool
{
    /**
     * Whether a query builder asks for its connection
     *
     * @var boolean
     */
    private bool $reading = false;

    /**
     * Constructor
     *
     * @param string                        $table  Table of the record
     * @param array<string, integer|string> $record Record the other request adds, once; none once added
     */
    public function __construct(private readonly string $table, private ?array $record)
    {
        parent::__construct();
    }

    /**
     * Query builder for a table, whose connection adds no record
     *
     * @param string $tableName Table
     *
     * @return QueryBuilder
     */
    #[Override]
    public function getQueryBuilderForTable(string $tableName): QueryBuilder
    {
        $this->reading = true;
        try {
            return parent::getQueryBuilderForTable($tableName);
        } finally {
            $this->reading = false;
        }
    }

    /**
     * Connection for a table, once the other request added its record
     *
     * @param string $tableName Table
     *
     * @return Connection
     *
     * @throws DBALException If the record cannot be added
     */
    #[Override]
    public function getConnectionForTable(string $tableName): Connection
    {
        $connection = parent::getConnectionForTable($tableName);
        if (!$this->reading && null !== $this->record && $this->table === $tableName) {
            $connection->insert($tableName, $this->record);
            $this->record = null;
        }

        return $connection;
    }
}

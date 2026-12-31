<?php
declare(strict_types=1);

namespace Remp\MailerModule\Repositories;

use Nette;
use Nette\Caching\Storage;
use Nette\Database\Conventions;
use Nette\Database\Explorer;
use Nette\Database\Table\Selection as NetteSelection;

class Selection extends NetteSelection
{
    use DateFieldsProcessorTrait;

    /**
     * @inheritdoc
     */
    public function __construct(
        Explorer $explorer,
        Conventions $conventions,
        string $tableName,
        ?Storage $cacheStorage = null
    ) {
        parent::__construct($explorer, $conventions, $tableName, $cacheStorage);
    }

    public function createSelectionInstance(?string $table = null): NetteSelection
    {
        return new self(
            $this->context,
            $this->conventions,
            $table ?: $this->name,
            $this->cache ? $this->cache->getStorage() : null
        );
    }

    public function createRow(array $row): Nette\Database\Table\ActiveRow
    {
        return new ActiveRow($row, $this);
    }

    public function condition($condition, array $params, $tableChain = null): void
    {
        $params = $this->processDateFields($params);
        parent::condition($condition, $params, $tableChain);
    }

    public function insert(iterable $data): ActiveRow
    {
        $row = parent::insert($data);

        // nette/database 3.2 creates the row through createRow(), 3.3 does so only for non-integer primary keys
        if ($row instanceof ActiveRow) {
            return $row;
        }

        // nette/database 3.3 creates the row through Explorer and bypasses createRow(). Create our own ActiveRow holding
        // only the primary key; the other columns are fetched on first access.
        $primary = $row->getPrimary();
        $selection = $this->createSelectionInstance()
            ->select('*')
            ->wherePrimary($primary);

        $insertedRow = new ActiveRow(is_array($primary) ? $primary : [$this->primary => $primary], $selection);
        $insertedRow->deferFetch();
        return $insertedRow;
    }

    /**
     * Inserts multiple rows in a single query and returns number of inserted rows. Every row has to contain the same columns.
     */
    public function insertMulti(iterable $data): int
    {
        // nette/database 3.2 doesn't have insertMany()
        if (!method_exists(parent::class, 'insertMany')) {
            return parent::insert($data);
        }
        return parent::insertMany($data);
    }
}

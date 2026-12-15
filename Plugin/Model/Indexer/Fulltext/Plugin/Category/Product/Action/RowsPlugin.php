<?php

declare(strict_types=1);

namespace LupaSearch\LupaSearchPlugin\Plugin\Model\Indexer\Fulltext\Plugin\Category\Product\Action;

use LupaSearch\LupaSearchPlugin\Setup\ConfigOptionsList;
use Magento\Catalog\Model\Indexer\Category\Product\Action\Rows as ActionRows;
use Magento\Catalog\Model\Indexer\Category\Product\TableMaintainer;
use Magento\CatalogSearch\Model\Indexer\Fulltext as FulltextIndexer;
use Magento\Elasticsearch\Model\Indexer\Fulltext\Plugin\Category\Product\Action\Rows as Subject;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\Indexer\IndexerRegistry;
use Magento\Framework\Search\EngineResolverInterface;
use Magento\Store\Model\StoreManagerInterface;

use function array_chunk;
use function array_keys;
use function max;

class RowsPlugin
{
    private readonly int $batchSize;

    public function __construct(
        private readonly EngineResolverInterface $engineResolver,
        private readonly IndexerRegistry $indexerRegistry,
        private readonly StoreManagerInterface $storeManager,
        private readonly ResourceConnection $resourceConnection,
        private readonly TableMaintainer $tableMaintainer,
        int $batchSize = 10000,
    ) {
        $this->batchSize = max(1, $batchSize);
    }

    /**
     * @param int[] $entityIds
     */
    public function aroundAfterExecute(
        Subject $subject,
        callable $proceed,
        ActionRows $rows,
        ActionRows $result,
        array $entityIds,
        bool $useTempTable = false,
    ): ActionRows {
        if (ConfigOptionsList::SEARCH_ENGINE !== $this->engineResolver->getCurrentSearchEngine()) {
            return $proceed($rows, $result, $entityIds, $useTempTable);
        }

        if ([] === $entityIds) {
            return $result;
        }

        $indexer = $this->indexerRegistry->get(FulltextIndexer::INDEXER_ID);

        if (!$indexer->isScheduled()) {
            return $result;
        }

        $productIds = $this->getProductIds($entityIds, $useTempTable);

        if ([] === $productIds) {
            return $result;
        }

        $connection = $this->resourceConnection->getConnection();
        $changelogTable = $this->resourceConnection->getTableName($indexer->getView()->getChangelog()->getName());

        foreach (array_chunk($productIds, $this->batchSize) as $batch) {
            $connection->insertArray($changelogTable, ['entity_id'], $batch);
        }

        return $result;
    }

    /**
     * @param int[] $categoryIds
     * @return int[]
     */
    private function getProductIds(array $categoryIds, bool $useTempTable): array
    {
        $connection = $this->resourceConnection->getConnection();
        $productIds = [];

        foreach ($this->storeManager->getStores() as $store) {
            $storeId = (int)$store->getId();
            $indexTable = $useTempTable
                ? $this->tableMaintainer->getMainReplicaTable($storeId)
                : $this->tableMaintainer->getMainTable($storeId);

            $select = $connection->select()
                ->from($indexTable, ['product_id'])
                ->where('category_id IN (?)', $categoryIds)
                ->distinct();

            foreach ($connection->fetchCol($select) as $productId) {
                $productIds[(int)$productId] = true;
            }
        }

        return array_keys($productIds);
    }
}

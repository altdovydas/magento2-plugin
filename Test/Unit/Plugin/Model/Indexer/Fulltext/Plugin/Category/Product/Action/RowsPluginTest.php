<?php

declare(strict_types=1);

namespace LupaSearch\LupaSearchPlugin\Test\Unit\Plugin\Model\Indexer\Fulltext\Plugin\Category\Product\Action;

use LupaSearch\LupaSearchPlugin\Plugin\Model\Indexer\Fulltext\Plugin\Category\Product\Action\RowsPlugin;
use Magento\Catalog\Model\Indexer\Category\Product\Action\Rows;
use Magento\Catalog\Model\Indexer\Category\Product\TableMaintainer;
use Magento\Elasticsearch\Model\Indexer\Fulltext\Plugin\Category\Product\Action\Rows as Subject;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\DB\Adapter\AdapterInterface;
use Magento\Framework\DB\Select;
use Magento\Framework\Indexer\IndexerInterface;
use Magento\Framework\Indexer\IndexerRegistry;
use Magento\Framework\Mview\View\ChangelogInterface;
use Magento\Framework\Mview\ViewInterface;
use Magento\Framework\Search\EngineResolverInterface;
use Magento\Store\Api\Data\StoreInterface;
use Magento\Store\Model\StoreManagerInterface;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

class RowsPluginTest extends TestCase
{
    private EngineResolverInterface&MockObject $engineResolverMock;

    private IndexerRegistry&MockObject $indexerRegistryMock;

    private StoreManagerInterface&MockObject $storeManagerMock;

    private TableMaintainer&MockObject $tableMaintainerMock;

    private IndexerInterface&MockObject $indexerMock;

    private AdapterInterface&MockObject $connectionMock;

    private Subject&MockObject $subjectMock;

    private Rows&MockObject $rowsMock;

    private RowsPlugin $plugin;

    private string $searchEngine = 'lupasearch';

    public function testProceedsWhenOtherSearchEngine(): void
    {
        $this->searchEngine = 'opensearch';
        $this->indexerRegistryMock->expects($this->never())->method('get');

        $proceed = function (Rows $subject, Rows $result, array $entityIds, bool $useTempTable): Rows {
            $this->assertSame($this->rowsMock, $subject);
            $this->assertSame([10], $entityIds);
            $this->assertTrue($useTempTable);

            return $result;
        };

        $result = $this->execute([10], true, $proceed);

        $this->assertSame($this->rowsMock, $result);
    }

    public function testNoCategoryIds(): void
    {
        $this->indexerRegistryMock->expects($this->never())->method('get');

        $result = $this->execute([]);

        $this->assertSame($this->rowsMock, $result);
    }

    public function testFulltextIndexerNotScheduled(): void
    {
        $this->indexerMock->method('isScheduled')->willReturn(false);
        $this->connectionMock->expects($this->never())->method('fetchCol');

        $this->execute([10]);
    }

    public function testAddsUniqueProductIdsInBatches(): void
    {
        $this->indexerMock->method('isScheduled')->willReturn(true);
        $this->mockStores([1 => ['1', '2', '3'], 2 => ['2', '3', '4', '5']]);
        $this->tableMaintainerMock->method('getMainTable')->willReturnArgument(0);
        $this->tableMaintainerMock->expects($this->never())->method('getMainReplicaTable');

        $batches = [];
        $this->connectionMock->expects($this->exactly(3))->method('insertArray')->willReturnCallback(
            static function (string $table, array $columns, array $ids) use (&$batches): int {
                $batches[] = [$table, $columns, $ids];

                return count($ids);
            },
        );

        $this->execute([10, 11]);

        $expected = [];

        foreach ([[1, 2], [3, 4], [5]] as $ids) {
            $expected[] = ['catalogsearch_fulltext_cl', ['entity_id'], $ids];
        }

        $this->assertSame($expected, $batches);
    }

    public function testUsesReplicaTablesForTempTable(): void
    {
        $this->indexerMock->method('isScheduled')->willReturn(true);
        $this->mockStores([1 => ['7']]);
        $this->tableMaintainerMock->expects($this->once())
            ->method('getMainReplicaTable')
            ->with(1)
            ->willReturn('replica');
        $this->tableMaintainerMock->expects($this->never())->method('getMainTable');
        $this->connectionMock->expects($this->once())
            ->method('insertArray')
            ->with('catalogsearch_fulltext_cl', ['entity_id'], [7]);

        $this->execute([10], true);
    }

    public function testNoProductsInCategories(): void
    {
        $this->indexerMock->method('isScheduled')->willReturn(true);
        $this->mockStores([1 => []]);
        $this->tableMaintainerMock->method('getMainTable')->willReturn('index_store1');
        $this->connectionMock->expects($this->never())->method('insertArray');

        $this->execute([10]);
    }

    protected function setUp(): void
    {
        $this->engineResolverMock = $this->createMock(EngineResolverInterface::class);
        $this->indexerRegistryMock = $this->createMock(IndexerRegistry::class);
        $this->storeManagerMock = $this->createMock(StoreManagerInterface::class);
        $this->tableMaintainerMock = $this->createMock(TableMaintainer::class);
        $this->indexerMock = $this->createMock(IndexerInterface::class);
        $this->connectionMock = $this->createMock(AdapterInterface::class);
        $this->subjectMock = $this->createMock(Subject::class);
        $this->rowsMock = $this->createMock(Rows::class);

        $this->engineResolverMock->method('getCurrentSearchEngine')->willReturnCallback(
            fn (): string => $this->searchEngine,
        );
        $this->mockFulltextIndexer();

        $this->plugin = new RowsPlugin(
            $this->engineResolverMock,
            $this->indexerRegistryMock,
            $this->storeManagerMock,
            $this->createResourceConnectionMock(),
            $this->tableMaintainerMock,
            2,
        );
    }

    private function createResourceConnectionMock(): ResourceConnection&MockObject
    {
        $resourceConnectionMock = $this->createMock(ResourceConnection::class);
        $resourceConnectionMock->method('getTableName')->willReturnArgument(0);
        $resourceConnectionMock->method('getConnection')->willReturn($this->connectionMock);

        return $resourceConnectionMock;
    }

    private function mockFulltextIndexer(): void
    {
        $changelogMock = $this->createMock(ChangelogInterface::class);
        $changelogMock->method('getName')->willReturn('catalogsearch_fulltext_cl');
        $viewMock = $this->createMock(ViewInterface::class);
        $viewMock->method('getChangelog')->willReturn($changelogMock);
        $this->indexerMock->method('getView')->willReturn($viewMock);
        $this->indexerRegistryMock->method('get')->with('catalogsearch_fulltext')->willReturn($this->indexerMock);
    }

    /**
     * @param int[] $entityIds
     */
    private function execute(array $entityIds, bool $useTempTable = false, ?callable $proceed = null): Rows
    {
        return $this->plugin->aroundAfterExecute(
            $this->subjectMock,
            $proceed ?? $this->failingProceed(),
            $this->rowsMock,
            $this->rowsMock,
            $entityIds,
            $useTempTable,
        );
    }

    private function failingProceed(): callable
    {
        return function (): never {
            $this->fail('Magento plugin must not run when LupaSearch is the search engine.');
        };
    }

    /**
     * @param array<int, string[]> $productIdsByStore
     */
    private function mockStores(array $productIdsByStore): void
    {
        $stores = [];

        foreach (array_keys($productIdsByStore) as $storeId) {
            $storeMock = $this->createMock(StoreInterface::class);
            $storeMock->method('getId')->willReturn($storeId);
            $stores[] = $storeMock;
        }

        $this->storeManagerMock->method('getStores')->willReturn($stores);

        $selectMock = $this->createMock(Select::class);
        $selectMock->method('from')->willReturnSelf();
        $selectMock->method('where')->willReturnSelf();
        $selectMock->method('distinct')->willReturnSelf();

        $this->connectionMock->method('select')->willReturn($selectMock);
        $this->connectionMock->method('fetchCol')
            ->willReturnOnConsecutiveCalls(...array_values($productIdsByStore));
    }
}

<?php

declare(strict_types=1);

namespace LupaSearch\LupaSearchPlugin\Test\Unit\Model\Indexer;

use LupaSearch\Exceptions\ApiException;
use LupaSearch\Exceptions\BadResponseException;
use LupaSearch\Exceptions\TooManyRequestsException;
use LupaSearch\Exceptions\TooManyRetriesException;
use LupaSearch\Handlers\ErrorHandlerInterface;
use LupaSearch\LupaSearchPlugin\Model\Adapter\SearchEngineAdapterInterface;
use LupaSearch\LupaSearchPlugin\Model\Filter\CommittableDataFilterInterface;
use LupaSearch\LupaSearchPlugin\Model\Indexer\DataGeneratorInterface;
use LupaSearch\LupaSearchPlugin\Model\Indexer\PartialIndexer;
use LupaSearch\LupaSearchPlugin\Model\Indexer\Product\IdListResolverInterface;
use LupaSearch\LupaSearchPlugin\Model\ResourceModel\DeleteProductHashes;
use Magento\Framework\Event\Manager as EventManager;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

class PartialIndexerTest extends TestCase
{
    private const STORE_ID = 3;

    private PartialIndexer $object;

    private MockObject $adapter;

    private MockObject $dataGenerator;

    private MockObject $errorHandler;

    private MockObject $logger;

    private MockObject $deleteProductHashes;

    private MockObject $dataFilter;

    /**
     * @var array<int, array<string, int|string>>
     */
    private array $data = [1 => ['id' => 1, 'name' => 'A'], 2 => ['id' => 2, 'name' => 'B']];

    public function testHashesAreCommittedAfterSuccessfulSend(): void
    {
        $changed = [2 => $this->data[2]];

        $this->dataGenerator->method('generate')->with([1, 2], self::STORE_ID)->willReturn($this->data);
        $this->dataFilter->method('filter')->with($this->data, self::STORE_ID)->willReturn($changed);
        $this->adapter->expects(self::once())->method('addDocuments')->with($changed)->willReturn('batch-key');
        $this->dataFilter->expects(self::once())->method('commit')->with($changed, self::STORE_ID);

        $this->object->reindex([1, 2], self::STORE_ID);
    }

    public function testHashesAreNotCommittedWhenSendFails(): void
    {
        $this->dataGenerator->method('generate')->willReturn($this->data);
        $this->dataFilter->method('filter')->willReturn($this->data);
        $this->adapter->method('addDocuments')->willThrowException(new BadResponseException('Bad request', 400));
        $this->errorHandler->method('handle')->willThrowException(new ApiException('Bad request'));
        $this->dataFilter->expects(self::never())->method('commit');
        $this->logger->expects(self::once())->method('critical')->with('Bad request');

        $this->object->reindex([1, 2], self::STORE_ID);
    }

    public function testHashesAreNotCommittedWhenNothingWasSent(): void
    {
        $this->dataGenerator->method('generate')->willReturn($this->data);
        $this->dataFilter->method('filter')->willReturn($this->data);
        $this->adapter->method('addDocuments')->willReturn('');
        $this->dataFilter->expects(self::never())->method('commit');

        $this->object->reindex([1, 2], self::STORE_ID);
    }

    public function testTooManyRequestsOnSendIsRethrownForRequeue(): void
    {
        $exception = new BadResponseException(
            'Too Many Requests',
            429,
            new TooManyRequestsException('Too Many Requests', 429),
        );

        $this->dataGenerator->method('generate')->willReturn($this->data);
        $this->dataFilter->method('filter')->willReturn($this->data);
        $this->adapter->method('addDocuments')->willThrowException($exception);
        $this->errorHandler->expects(self::never())->method('handle');
        $this->dataFilter->expects(self::never())->method('commit');

        $this->expectExceptionObject($exception);

        $this->object->reindex([1, 2], self::STORE_ID);
    }

    public function testTooManyRetriesOnDeleteIsRethrownForRequeue(): void
    {
        $exception = new BadResponseException('Request failed', 0, new TooManyRetriesException('Request failed'));

        $this->dataGenerator->method('generate')->willReturn([1 => $this->data[1]]);
        $this->deleteProductHashes->expects(self::once())->method('execute')->with([1 => 2], self::STORE_ID);
        $this->adapter->method('deleteDocuments')->willThrowException($exception);
        $this->adapter->expects(self::never())->method('addDocuments');

        $this->expectExceptionObject($exception);

        $this->object->reindex([1, 2], self::STORE_ID);
    }

    protected function setUp(): void
    {
        $this->adapter = $this->createMock(SearchEngineAdapterInterface::class);
        $this->dataGenerator = $this->createMock(DataGeneratorInterface::class);
        $this->errorHandler = $this->createMock(ErrorHandlerInterface::class);
        $this->logger = $this->createMock(LoggerInterface::class);
        $this->deleteProductHashes = $this->createMock(DeleteProductHashes::class);
        $this->dataFilter = $this->createMock(CommittableDataFilterInterface::class);

        $idListResolver = $this->createMock(IdListResolverInterface::class);
        $idListResolver->method('resolve')->willReturnArgument(0);

        $this->object = new PartialIndexer(
            $this->adapter,
            $this->dataGenerator,
            $this->createMock(EventManager::class),
            $this->errorHandler,
            $this->logger,
            $this->deleteProductHashes,
            $idListResolver,
            $this->dataFilter,
        );
    }
}

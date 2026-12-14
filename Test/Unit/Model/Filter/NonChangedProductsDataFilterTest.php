<?php

declare(strict_types=1);

namespace LupaSearch\LupaSearchPlugin\Test\Unit\Model\Filter;

use LupaSearch\LupaSearchPlugin\Model\Config\Index\ProductConfigInterface;
use LupaSearch\LupaSearchPlugin\Model\Filter\NonChangedProductsDataFilter;
use LupaSearch\LupaSearchPlugin\Model\Formatter\HashDataFormatterInterface;
use LupaSearch\LupaSearchPlugin\Model\ResourceModel\GetProductHashesByProductIds;
use LupaSearch\LupaSearchPlugin\Model\ResourceModel\UpdateProductHashes;
use Magento\Framework\Serialize\SerializerInterface;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

use function json_encode;
use function md5;

class NonChangedProductsDataFilterTest extends TestCase
{
    private NonChangedProductsDataFilter $object;

    private MockObject $getProductHashesByProductIds;

    private MockObject $updateProductHashes;

    private MockObject $formatter;

    private MockObject $productConfig;

    public function testFilterRemovesUnchangedProductsWithoutSavingHashes(): void
    {
        $data = [1 => ['id' => 1, 'name' => 'A'], 2 => ['id' => 2, 'name' => 'B']];

        $this->productConfig->method('isHashCheckEnabled')->with(3)->willReturn(true);
        $this->getProductHashesByProductIds
            ->expects(self::once())
            ->method('execute')
            ->with([1, 2], 3)
            ->willReturn([1 => md5((string)json_encode($data[1])), 2 => 'old']);
        $this->updateProductHashes->expects(self::never())->method('execute');

        self::assertSame([2 => $data[2]], $this->object->filter($data, 3));
    }

    public function testFilterReturnsAllDataWhenHashCheckIsDisabled(): void
    {
        $data = [1 => ['id' => 1]];

        $this->productConfig->method('isHashCheckEnabled')->willReturn(false);
        $this->getProductHashesByProductIds->expects(self::never())->method('execute');

        self::assertSame($data, $this->object->filter($data, 3));
    }

    public function testCommitSavesHashes(): void
    {
        $data = [2 => ['id' => 2, 'name' => 'B']];
        $hashes = [2 => md5((string)json_encode($data[2]))];
        $formatted = [['product_id' => 2, 'store_id' => 3, 'hash' => $hashes[2]]];

        $this->productConfig->method('isHashCheckEnabled')->with(3)->willReturn(true);
        $this->formatter->expects(self::once())->method('format')->with($hashes, 3)->willReturn($formatted);
        $this->updateProductHashes->expects(self::once())->method('execute')->with($formatted);

        $this->object->commit($data, 3);
    }

    public function testCommitSkipsWhenHashCheckIsDisabled(): void
    {
        $this->productConfig->method('isHashCheckEnabled')->willReturn(false);
        $this->updateProductHashes->expects(self::never())->method('execute');

        $this->object->commit([2 => ['id' => 2]], 3);
    }

    protected function setUp(): void
    {
        $this->getProductHashesByProductIds = $this->createMock(GetProductHashesByProductIds::class);
        $this->updateProductHashes = $this->createMock(UpdateProductHashes::class);
        $this->formatter = $this->createMock(HashDataFormatterInterface::class);
        $this->productConfig = $this->createMock(ProductConfigInterface::class);

        $serializer = $this->createMock(SerializerInterface::class);
        $serializer->method('serialize')->willReturnCallback(static fn ($value) => json_encode($value));

        $this->object = new NonChangedProductsDataFilter(
            $this->getProductHashesByProductIds,
            $this->updateProductHashes,
            $this->formatter,
            $serializer,
            $this->productConfig,
        );
    }
}

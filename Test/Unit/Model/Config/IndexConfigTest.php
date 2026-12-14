<?php

declare(strict_types=1);

namespace LupaSearch\LupaSearchPlugin\Test\Unit\Model\Config;

use LupaSearch\LupaSearchPlugin\Model\Config\IndexConfig;
use Magento\Framework\App\Config\ScopeConfigInterface;
use PHPUnit\Framework\TestCase;

class IndexConfigTest extends TestCase
{
    public function testGetRetryDelay(): void
    {
        $scopeConfig = $this->createMock(ScopeConfigInterface::class);
        $scopeConfig
            ->expects(self::once())
            ->method('getValue')
            ->with('lupasearch/index/retry_delay')
            ->willReturn('7');

        self::assertSame(7, (new IndexConfig($scopeConfig))->getRetryDelay());
    }
}

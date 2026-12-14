<?php

namespace LupaSearch\LupaSearchPlugin\Model\Filter;

use Exception;

interface CommittableDataFilterInterface extends DataFilterInterface
{
    /**
     * @param array<array<string|int|float|array<string>>> $data
     * @throws Exception
     */
    public function commit(array $data, int $storeId): void;
}

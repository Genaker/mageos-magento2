<?php
/**
 * Copyright 2026 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\Catalog\Test\Unit\Model\Indexer\Category\Product;

use Magento\Catalog\Api\Data\ProductInterface;
use Magento\Catalog\Model\Config;
use Magento\Catalog\Model\Indexer\Category\Product\AbstractAction;
use Magento\Catalog\Model\Indexer\Category\Product\TableMaintainer;
use Magento\Catalog\Model\Product\Visibility;
use Magento\Eav\Model\Entity\Attribute\AbstractAttribute;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\DB\Adapter\AdapterInterface;
use Magento\Framework\DB\Select;
use Magento\Framework\EntityManager\EntityMetadataInterface;
use Magento\Framework\EntityManager\MetadataPool;
use Magento\Framework\DB\Query\Generator as QueryGenerator;
use Magento\Store\Model\Store;
use Magento\Store\Model\StoreManagerInterface;
use PHPUnit\Framework\TestCase;

class AbstractActionTest extends TestCase
{
    public function testAllProductsSelectUsesAggregatesForCategoryPosition(): void
    {
        $select = $this->createMock(Select::class);
        foreach (['from', 'joinInner', 'joinLeft', 'where'] as $method) {
            $select->method($method)->willReturnSelf();
        }

        $grouped = null;
        $columns = null;
        $select->expects($this->once())->method('group')->willReturnCallback(
            function ($group) use (&$grouped, $select) {
                $grouped = $group;
                return $select;
            }
        );
        $select->expects($this->once())->method('columns')->willReturnCallback(
            function ($cols) use (&$columns, $select) {
                $columns = $cols;
                return $select;
            }
        );

        $connection = $this->createMock(AdapterInterface::class);
        $connection->method('select')->willReturn($select);
        $connection->method('getIfNullSql')->willReturnCallback(
            static fn ($expression, $value) => 'IFNULL(' . $expression . ', ' . $value . ')'
        );
        $connection->method('getCheckSql')->willReturnCallback(
            static fn ($condition, $true, $false) => $condition . ' ? ' . $true . ' : ' . $false
        );

        $resource = $this->createMock(ResourceConnection::class);
        $resource->method('getConnection')->willReturn($connection);
        $resource->method('getTableName')->willReturnArgument(0);

        $status = $this->createMock(AbstractAttribute::class);
        $status->method('getId')->willReturn(97);
        $visibilityAttribute = $this->createMock(AbstractAttribute::class);
        $visibilityAttribute->method('getId')->willReturn(99);
        $config = $this->createMock(Config::class);
        $config->method('getAttribute')->willReturnMap([
            ['catalog_product', 'status', $status],
            ['catalog_product', 'visibility', $visibilityAttribute],
        ]);

        $metadata = $this->createMock(EntityMetadataInterface::class);
        $metadata->method('getLinkField')->willReturn('row_id');
        $metadataPool = $this->createMock(MetadataPool::class);
        $metadataPool->method('getMetadata')->with(ProductInterface::class)->willReturn($metadata);

        $visibility = $this->createMock(Visibility::class);
        $visibility->method('getVisibleInSiteIds')->willReturn([2, 3, 4]);

        $store = $this->createMock(Store::class);
        $store->method('getId')->willReturn(1);
        $store->method('getWebsiteId')->willReturn(1);
        $store->method('getRootCategoryId')->willReturn(2);

        $action = new class (
            $resource,
            $this->createMock(StoreManagerInterface::class),
            $config,
            $this->createMock(QueryGenerator::class),
            $metadataPool,
            $this->createMock(TableMaintainer::class),
            $visibility
        ) extends AbstractAction {
            public function products(Store $store): Select
            {
                return $this->getAllProducts($store);
            }

            public function execute()
            {
            }
        };

        $this->assertSame($select, $action->products($store));
        $this->assertSame('cp.entity_id', $grouped[0]);
        $this->assertSame('IFNULL(cpvs.value, cpvd.value)', (string) $grouped[1]);
        $this->assertStringContainsString('COUNT(ccp.product_id) > 0', (string) $columns['position']);
        $this->assertStringContainsString('MIN(ccp.position)', (string) $columns['position']);
        $this->assertStringContainsString('COUNT(ccp.product_id) > 0', (string) $columns['is_parent']);
    }
}

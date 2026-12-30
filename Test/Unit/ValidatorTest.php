<?php
declare(strict_types=1);

namespace Loki\AdminUrlRewrite\Test\Unit;

use Loki\AdminUrlRewrite\Model\Transfer\Csv;
use Loki\AdminUrlRewrite\Model\Transfer\RowValidator;
use Loki\AdminUrlRewrite\Model\Transfer\Validator;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\DB\Adapter\AdapterInterface;
use Magento\Framework\DB\Select;
use Magento\Framework\EntityManager\EntityMetadataInterface;
use Magento\Framework\EntityManager\MetadataPool;
use Magento\Framework\Module\Manager;
use PHPUnit\Framework\TestCase;

class ValidatorTest extends TestCase
{
    /** @var string[] */
    private array $tables = [];

    public function testProductAndCategoryRowsAreRejectedWithoutDatabaseAccessWhenCatalogIsDisabled(): void
    {
        $resource = $this->createMock(ResourceConnection::class);
        $resource->expects(self::never())->method('getConnection');
        $result = $this->validator($resource, false)->validate($this->csv([
            ['product', '4', 'loki-product', 'target', '0', '1', '', '1', ''],
            ['category', '5', 'loki-category', 'target', '0', '1', '', '1', '']
        ]));
        self::assertSame([2, 3], array_keys($result['errors']));
        foreach ($result['errors'] as $error) {
            self::assertStringStartsWith('entity_type', $error);
            self::assertStringContainsString('Magento_Catalog', $error);
            self::assertStringContainsString('not enabled', $error);
        }
    }

    public function testCatalogErrorIsReportedAlongsideOtherRowErrorsInRowOrder(): void
    {
        $resource = $this->createMock(ResourceConnection::class);
        $resource->expects(self::never())->method('getConnection');
        $result = $this->validator($resource, false)->validate($this->csv([
            ['custom', '0', '/invalid', 'target', '0', '1', '', '0', ''],
            ['product', '4', 'loki-product', 'target', '0', '1', '', '1', '']
        ]));
        self::assertSame([2, 3], array_keys($result['errors']));
        self::assertStringStartsWith('request_path', $result['errors'][2]);
        self::assertStringStartsWith('entity_type', $result['errors'][3]);
    }

    public function testProductRowsReachTheDatabaseWhenCatalogIsEnabled(): void
    {
        $resource = $this->createMock(ResourceConnection::class);
        $resource->expects(self::once())->method('getConnection')
            ->willThrowException(new \DomainException('reached'));
        $this->expectException(\DomainException::class);
        $this->validator($resource, true)->validate($this->csv([
            ['product', '4', 'loki-product', 'target', '0', '1', '', '1', '']
        ]));
    }

    public function testCatalogTablesAreNotQueriedForCmsPagesWhenCatalogIsDisabled(): void
    {
        $result = $this->validator($this->resourceRecordingTables(), false)->validate($this->csv([
            ['cms-page', '7', 'loki-page', 'cms/page/view/page_id/7', '0', '1', '', '1', '']
        ]));
        self::assertContains('cms_page', $this->tables);
        self::assertSame([], array_filter(
            $this->tables,
            fn (string $table): bool => str_starts_with($table, 'catalog_')
        ));
        self::assertStringStartsWith('entity_id', $result['errors'][2]);
    }

    public function testCatalogTablesAreQueriedForCmsPagesWhenCatalogIsEnabled(): void
    {
        $this->validator($this->resourceRecordingTables(), true)->validate($this->csv([
            ['cms-page', '7', 'loki-page', 'cms/page/view/page_id/7', '0', '1', '', '1', '']
        ]));
        self::assertContains('cms_page', $this->tables);
        self::assertContains('catalog_category_entity', $this->tables);
    }

    private function validator(ResourceConnection $resource, bool $catalogEnabled): Validator
    {
        $moduleManager = $this->createMock(Manager::class);
        $moduleManager->method('isEnabled')->willReturnCallback(
            fn (string $module): bool => $module !== 'Magento_Catalog' || $catalogEnabled
        );
        $metadata = $this->createMock(EntityMetadataInterface::class);
        $metadata->method('getLinkField')->willReturn('page_id');
        $metadataPool = $this->createMock(MetadataPool::class);
        $metadataPool->method('getMetadata')->willReturn($metadata);
        return new Validator(new Csv(), new RowValidator(), $resource, $metadataPool, $moduleManager);
    }

    private function resourceRecordingTables(): ResourceConnection
    {
        $this->tables = [];
        $select = $this->createMock(Select::class);
        $select->method('from')->willReturnCallback(function ($table) use ($select): Select {
            $this->tables[] = is_array($table) ? (string)current($table) : (string)$table;
            return $select;
        });
        $select->method('join')->willReturnCallback(function ($table) use ($select): Select {
            $this->tables[] = is_array($table) ? (string)current($table) : (string)$table;
            return $select;
        });
        $select->method('where')->willReturnSelf();
        $connection = $this->createMock(AdapterInterface::class);
        $connection->method('select')->willReturn($select);
        $connection->method('fetchAssoc')->willReturn([1 => ['website_id' => 1, 'root_category_id' => 2]]);
        $connection->method('fetchAll')->willReturn([]);
        $connection->method('fetchPairs')->willReturn([]);
        $connection->method('fetchOne')->willReturn('utf8mb3_general_ci');
        $resource = $this->createMock(ResourceConnection::class);
        $resource->method('getConnection')->willReturn($connection);
        $resource->method('getTableName')->willReturnArgument(0);
        return $resource;
    }

    private function csv(array $rows): string
    {
        $csv = new Csv();
        return $csv->line(Csv::FIELDS) . implode('', array_map([$csv, 'line'], $rows));
    }
}

<?php
declare(strict_types=1);

namespace Loki\AdminUrlRewrite\Test\Unit;

use Loki\AdminUrlRewrite\Model\Transfer\Importer;
use Loki\AdminUrlRewrite\Model\Transfer\Validator;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\DB\Adapter\AdapterInterface;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Module\Manager;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

class ImporterTest extends TestCase
{
    public function testInvalidPreviewNeverStartsTransaction(): void
    {
        $validator = $this->createMock(Validator::class);
        $validator->method('validate')->willReturn(['rows' => [], 'errors' => [2 => 'Invalid']]);
        $resource = $this->createMock(ResourceConnection::class);
        $resource->expects(self::never())->method('getConnection');
        $this->expectException(LocalizedException::class);
        $this->importer($validator, $resource)->execute('csv');
    }

    public function testInsertsWithoutGeneratedIdsStoresEmptyNullableColumnsAsNullAndCommits(): void
    {
        $validator = $this->createMock(Validator::class);
        $validator->expects(self::once())->method('validate')->with('csv')
            ->willReturn(['rows' => [2 => $this->row()], 'errors' => []]);
        $connection = $this->createMock(AdapterInterface::class);
        $connection->expects(self::once())->method('beginTransaction');
        $connection->expects(self::once())->method('insert')->with(
            'url_rewrite',
            self::identicalTo(array_replace($this->row(), ['description' => null, 'metadata' => null]))
        );
        $connection->expects(self::never())->method('insertOnDuplicate');
        $connection->expects(self::once())->method('commit');
        self::assertSame(1, $this->importer($validator, $this->resource($connection))->execute('csv'));
    }

    public function testKeepsNonEmptyNullableColumns(): void
    {
        $row = array_replace($this->row(), ['description' => '0', 'metadata' => '{}']);
        $validator = $this->createMock(Validator::class);
        $validator->method('validate')->willReturn(['rows' => [2 => $row], 'errors' => []]);
        $connection = $this->createMock(AdapterInterface::class);
        $connection->expects(self::once())->method('insert')->with('url_rewrite', self::identicalTo($row));
        $this->importer($validator, $this->resource($connection))->execute('csv');
    }

    public function testSkipsCategoryRelationWhenCatalogUrlRewriteIsDisabled(): void
    {
        $row = array_replace($this->row(), [
            'entity_type' => 'product', 'entity_id' => '4', 'metadata' => '{"category_id":"2"}'
        ]);
        $validator = $this->createMock(Validator::class);
        $validator->method('validate')->willReturn(['rows' => [2 => $row], 'errors' => []]);
        $connection = $this->createMock(AdapterInterface::class);
        $connection->expects(self::once())->method('insert')->with('url_rewrite', self::anything());
        $this->importer($validator, $this->resource($connection), false)->execute('csv');
    }

    public function testConcurrentConflictRollsBackEntireImportAndLogsCause(): void
    {
        $validator = $this->createMock(Validator::class);
        $validator->method('validate')->willReturn(['rows' => [
            2 => $this->row(), 3 => array_replace($this->row(), ['request_path' => 'second'])
        ], 'errors' => []]);
        $connection = $this->createMock(AdapterInterface::class);
        $connection->expects(self::once())->method('beginTransaction');
        $calls = 0;
        $connection->expects(self::exactly(2))->method('insert')->willReturnCallback(
            function () use (&$calls): int {
                if (++$calls === 2) {
                    throw new \RuntimeException('Duplicate');
                }
                return 1;
            }
        );
        $connection->expects(self::once())->method('rollBack');
        $connection->expects(self::never())->method('commit');
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects(self::once())->method('error')->with(
            self::anything(),
            self::callback(fn (array $context): bool => $context['exception']->getMessage() === 'Duplicate')
        );
        $this->expectException(LocalizedException::class);
        $this->importer($validator, $this->resource($connection), true, $logger)->execute('csv');
    }

    private function importer(
        Validator $validator,
        ResourceConnection $resource,
        bool $catalogUrlRewriteEnabled = true,
        ?LoggerInterface $logger = null
    ): Importer {
        $moduleManager = $this->createMock(Manager::class);
        $moduleManager->method('isEnabled')->willReturn($catalogUrlRewriteEnabled);
        return new Importer($validator, $resource, $moduleManager, $logger ?? $this->createMock(LoggerInterface::class));
    }

    private function resource(AdapterInterface $connection): ResourceConnection
    {
        $resource = $this->createMock(ResourceConnection::class);
        $resource->method('getConnection')->willReturn($connection);
        $resource->method('getTableName')->willReturnArgument(0);
        return $resource;
    }

    private function row(): array
    {
        return [
            'entity_type' => 'custom', 'entity_id' => '0', 'request_path' => 'old',
            'target_path' => 'new', 'redirect_type' => '301', 'store_id' => '1',
            'description' => '', 'is_autogenerated' => '0', 'metadata' => ''
        ];
    }
}

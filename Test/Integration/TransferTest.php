<?php
declare(strict_types=1);

namespace Loki\AdminUrlRewrite\Test\Integration;

use Loki\AdminUrlRewrite\Model\Transfer\Csv;
use Loki\AdminUrlRewrite\Model\Transfer\Exporter;
use Loki\AdminUrlRewrite\Model\Transfer\Importer;
use Loki\AdminUrlRewrite\Model\Transfer\Validator;
use Loki\AdminUrlRewrite\Test\Fixture\CmsPage;
use Magento\Catalog\Test\Fixture\Category;
use Magento\Catalog\Test\Fixture\Product;
use Magento\Cms\Api\PageRepositoryInterface;
use Magento\Framework\App\Filesystem\DirectoryList;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\App\ResourceConnection\ConnectionFactory;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Filesystem;
use Magento\Framework\Module\Manager;
use Magento\Store\Model\StoreManagerInterface;
use Magento\Store\Test\Fixture\Store;
use Magento\TestFramework\Fixture\AppArea;
use Magento\TestFramework\Fixture\Config;
use Magento\TestFramework\Fixture\DataFixture;
use Magento\TestFramework\Fixture\DataFixtureStorageManager;
use Magento\TestFramework\Fixture\DbIsolation;
use Magento\TestFramework\Helper\Bootstrap;
use Magento\Ui\Component\MassAction\Filter;
use PHPUnit\Framework\TestCase;

class TransferTest extends TestCase
{
    #[DbIsolation(true)]
    public function testNativeCreateOnlyRoundTripAndConflict(): void
    {
        $objectManager = Bootstrap::getObjectManager();
        $store = current($objectManager->get(StoreManagerInterface::class)->getStores());
        self::assertNotFalse($store);
        $path = 'loki-csv-' . bin2hex(random_bytes(12));
        $codec = $objectManager->get(Csv::class);
        $csv = $codec->line(Csv::FIELDS) . $codec->line([
            'custom', '0', $path, 'target', '301', (string)$store->getId(), '=formula', '0', ''
        ]);
        $validator = $objectManager->get(Validator::class);
        self::assertSame([], $validator->validate($csv)['errors']);
        self::assertSame(1, $objectManager->get(Importer::class)->execute($csv));
        $resource = $objectManager->get(ResourceConnection::class);
        $connection = $resource->getConnection();
        $saved = $connection->fetchRow($connection->select()->from($resource->getTableName('url_rewrite'))
            ->where('store_id = ?', $store->getId())->where('request_path = ?', $path));
        self::assertSame('=formula', $saved['description']);
        self::assertNull($saved['metadata']);
        self::assertNotEmpty($validator->validate($csv)['errors'][2]);
        $this->expectException(LocalizedException::class);
        $objectManager->get(Importer::class)->execute($csv);
    }

    #[DbIsolation(true)]
    public function testDuplicateRowsAreReportedForValidReferences(): void
    {
        $store = $this->store();
        $path = 'loki-duplicate-' . bin2hex(random_bytes(12));
        $rows = [
            ['custom', '0', $path, 'target', '301', (string)$store, '', '0', ''],
            ['custom', '0', strtoupper($path), 'other', '301', (string)$store, '', '0', '']
        ];
        $errors = $this->errors($rows);
        self::assertSame([2, 3], array_keys($errors));
        self::assertStringContainsString('duplicates record 3', $errors[2]);
        self::assertStringContainsString('duplicates record 2', $errors[3]);
    }

    public function testInvalidReferencesNameTheOffendingColumn(): void
    {
        $store = (string)$this->store();
        $errors = $this->errors([
            ['custom', '0', 'loki-a', 'target', '301', '65535', '', '0', ''],
            ['product', '4294967295', 'loki-b', 'target', '0', $store, '', '1', ''],
            ['category', '4294967295', 'loki-c', 'target', '0', $store, '', '1', ''],
            ['cms-page', '4294967295', 'loki-d', 'target', '0', $store, '', '1', '']
        ]);
        self::assertStringStartsWith('store_id', $errors[2]);
        self::assertStringStartsWith('entity_id', $errors[3]);
        self::assertStringStartsWith('entity_id', $errors[4]);
        self::assertStringStartsWith('entity_id', $errors[5]);
    }

    #[DbIsolation(true)]
    #[DataFixture(CmsPage::class, as: 'page')]
    public function testWithoutCatalogOnlyProductAndCategoryRowsAreRejected(): void
    {
        $page = (string)DataFixtureStorageManager::getStorage()->get('page')->getId();
        $store = (string)$this->store();
        $manager = $this->createMock(Manager::class);
        $manager->method('isEnabled')->willReturnCallback(
            fn (string $module): bool => $module !== 'Magento_Catalog'
        );
        $objectManager = Bootstrap::getObjectManager();
        $codec = $objectManager->get(Csv::class);
        $csv = $codec->line(Csv::FIELDS);
        foreach ([
            ['custom', '0', 'loki-custom-nocatalog', 'target', '301', $store, '', '0', ''],
            ['product', '1', 'loki-product-nocatalog', 'target', '0', $store, '', '1', ''],
            ['category', '2', 'loki-category-nocatalog', 'target', '0', $store, '', '1', ''],
            ['cms-page', $page, 'loki-page-nocatalog', 'cms/page/view/page_id/' . $page, '0', $store, '', '1', '']
        ] as $row) {
            $csv .= $codec->line($row);
        }
        $errors = $objectManager->create(Validator::class, ['moduleManager' => $manager])->validate($csv)['errors'];
        self::assertSame([3, 4], array_keys($errors));
        self::assertStringStartsWith('entity_type', $errors[3]);
        self::assertStringContainsString('Magento_Catalog', $errors[3]);
        self::assertStringStartsWith('entity_type', $errors[4]);
    }

    #[DataFixture(Store::class, as: 'store')]
    #[DataFixture(CmsPage::class, as: 'page')]
    public function testCmsPageMustBeAssignedToTheStore(): void
    {
        $fixtures = DataFixtureStorageManager::getStorage();
        $page = (string)$fixtures->get('page')->getId();
        $repository = Bootstrap::getObjectManager()->get(PageRepositoryInterface::class);
        $repository->save($repository->getById($page)->setData('store_id', [$fixtures->get('store')->getId()]));
        $target = 'cms/page/view/page_id/' . $page;
        $errors = $this->errors([
            ['cms-page', $page, 'loki-page-default', $target, '0', (string)$this->store(), '', '1', ''],
            ['cms-page', $page, 'loki-page-own', $target, '0', (string)$fixtures->get('store')->getId(), '', '1', '']
        ]);
        self::assertSame([2], array_keys($errors));
        self::assertStringContainsString('CMS page', $errors[2]);
    }

    #[AppArea('adminhtml')]
    #[DbIsolation(true)]
    #[Config('catalog/seo/generate_category_product_rewrites', 1)]
    #[DataFixture(Category::class, as: 'category')]
    #[DataFixture(Product::class, ['category_ids' => ['$category.id$']], as: 'product')]
    #[DataFixture(CmsPage::class, as: 'page')]
    public function testUnfilteredExportImportsAgainWithNativeValues(): void
    {
        $objectManager = Bootstrap::getObjectManager();
        $resource = $objectManager->get(ResourceConnection::class);
        $connection = $resource->getConnection();
        $custom = 'loki-null-' . bin2hex(random_bytes(12));
        $connection->insert($resource->getTableName('url_rewrite'), [
            'entity_type' => 'custom', 'entity_id' => 0, 'request_path' => $custom, 'target_path' => 'target',
            'redirect_type' => 301, 'store_id' => $this->store(), 'is_autogenerated' => 0
        ]);
        $before = $this->snapshot();
        self::assertContains('cms-page', array_column($before['rewrites'], 'entity_type'));
        self::assertContains('product', array_column($before['rewrites'], 'entity_type'));
        self::assertContains('category', array_column($before['rewrites'], 'entity_type'));
        self::assertNotEmpty($before['relations']);
        $csv = $this->export(['excluded' => 'false']);
        $connection->delete($resource->getTableName('url_rewrite'));
        self::assertSame([], $objectManager->get(Validator::class)->validate($csv)['errors']);
        $objectManager->get(Importer::class)->execute($csv);
        $after = $this->snapshot();
        self::assertSame($before, $after);
        $restored = array_values(array_filter(
            $after['rewrites'],
            fn (array $row): bool => $row['request_path'] === $custom
        ));
        self::assertNull($restored[0]['metadata']);
        self::assertNull($restored[0]['description']);
    }

    #[AppArea('adminhtml')]
    #[DbIsolation(true)]
    public function testExportOfTiedSortValuesContainsEveryRewriteExactlyOnce(): void
    {
        $objectManager = Bootstrap::getObjectManager();
        $resource = $objectManager->get(ResourceConnection::class);
        $connection = $resource->getConnection();
        $table = $resource->getTableName('url_rewrite');
        $prefix = 'loki-tied-' . bin2hex(random_bytes(12));
        $rows = [];
        foreach (range(1, 450) as $number) {
            $rows[] = [
                'entity_type' => 'custom', 'entity_id' => 0, 'request_path' => $prefix . '/' . $number,
                'target_path' => 'target', 'redirect_type' => 301, 'store_id' => $this->store(),
                'is_autogenerated' => 0
            ];
        }
        $connection->insertMultiple($table, $rows);
        $csv = $this->export([
            'excluded' => 'false',
            'filters' => ['request_path' => $prefix],
            'sorting' => ['field' => 'redirect_type', 'direction' => 'asc']
        ]);
        $exported = array_column($objectManager->get(Csv::class)->parse($csv)['rows'], 'request_path');
        self::assertCount(450, $exported);
        self::assertSame(array_column($rows, 'request_path'), $exported);
    }

    private function store(): int
    {
        $stores = Bootstrap::getObjectManager()->get(StoreManagerInterface::class)->getStores();
        return (int)current($stores)->getId();
    }

    private function errors(array $rows): array
    {
        $objectManager = Bootstrap::getObjectManager();
        $codec = $objectManager->get(Csv::class);
        $csv = $codec->line(Csv::FIELDS);
        foreach ($rows as $row) {
            $csv .= $codec->line($row);
        }
        return $objectManager->get(Validator::class)->validate($csv)['errors'];
    }

    private function export(array $params): string
    {
        $objectManager = Bootstrap::getObjectManager();
        $objectManager->get(RequestInterface::class)->setParams(['namespace' => 'url_rewrite_listing'] + $params);
        $filter = $objectManager->create(Filter::class);
        $file = $objectManager->create(Exporter::class, ['filter' => $filter])->file();
        $directory = $objectManager->get(Filesystem::class)->getDirectoryWrite(DirectoryList::VAR_DIR);
        $csv = $directory->readFile($file['value']);
        $directory->delete($file['value']);
        return $csv;
    }

    private function snapshot(): array
    {
        $resource = Bootstrap::getObjectManager()->get(ResourceConnection::class);
        $connection = $resource->getConnection();
        $rewrites = $connection->fetchAll($connection->select()
            ->from($resource->getTableName('url_rewrite'), Csv::FIELDS)
            ->order(['store_id', 'request_path']));
        $relations = $connection->fetchAll($connection->select()
            ->from(['r' => $resource->getTableName('url_rewrite')], ['store_id', 'request_path'])
            ->join(
                ['c' => $resource->getTableName('catalog_url_rewrite_product_category')],
                'r.url_rewrite_id = c.url_rewrite_id',
                ['product_id', 'category_id']
            )->order(['r.store_id', 'r.request_path']));
        return ['rewrites' => $rewrites, 'relations' => $relations];
    }

    #[DbIsolation(false)]
    public function testConcurrentUniqueConflictRollsBackEarlierInserts(): void
    {
        $objectManager = Bootstrap::getObjectManager();
        $resource = $objectManager->get(ResourceConnection::class);
        $connection = $resource->getConnection();
        $second = $objectManager->get(ConnectionFactory::class)->create($connection->getConfig());
        $table = $resource->getTableName('url_rewrite');
        $store = current($objectManager->get(StoreManagerInterface::class)->getStores());
        $prefix = 'loki-race-' . bin2hex(random_bytes(12));
        $codec = $objectManager->get(Csv::class);
        $rows = [
            ['custom', '0', $prefix . '/first', 'target', '301', (string)$store->getId(), '', '0', ''],
            ['custom', '0', $prefix . '/race', 'target', '301', (string)$store->getId(), '', '0', '']
        ];
        $csv = $codec->line(Csv::FIELDS) . $codec->line($rows[0]) . $codec->line($rows[1]);
        $validator = $this->createMock(Validator::class);
        $validator->method('validate')->willReturnCallback(
            function ($content) use ($objectManager, $second, $table, $rows): array {
                $result = $objectManager->get(Validator::class)->validate($content);
                self::assertSame([], $result['errors']);
                $second->insert($table, array_combine(Csv::FIELDS, $rows[1]));
                return $result;
            }
        );
        try {
            try {
                $objectManager->create(Importer::class, ['validator' => $validator])->execute($csv);
                self::fail('Concurrent uniqueness conflict must reject the entire import.');
            } catch (LocalizedException $exception) {
                self::assertStringContainsString('No rewrites were imported', $exception->getMessage());
            }
            $saved = $second->fetchCol($second->select()->from($table, ['request_path'])
                ->where('store_id = ?', $store->getId())->where('request_path IN (?)', array_column($rows, 2)));
            self::assertSame([$prefix . '/race'], $saved);
        } finally {
            $second->delete($table, [
                'store_id = ?' => $store->getId(),
                'request_path IN (?)' => array_column($rows, 2)
            ]);
            $second->closeConnection();
        }
    }

    #[DbIsolation(true)]
    #[DataFixture(Category::class, as: 'category')]
    #[DataFixture(Product::class, ['category_ids' => ['$category.id$']], as: 'product')]
    public function testProductMetadataCreatesNativeCategoryRelation(): void
    {
        $objectManager = Bootstrap::getObjectManager();
        $fixtures = DataFixtureStorageManager::getStorage();
        $category = $fixtures->get('category');
        $product = $fixtures->get('product');
        $store = current($objectManager->get(StoreManagerInterface::class)->getStores());
        $codec = $objectManager->get(Csv::class);
        $path = 'loki-product-' . bin2hex(random_bytes(12));
        $metadata = json_encode(['category_id' => (string)$category->getId()], JSON_THROW_ON_ERROR);
        $csv = $codec->line(Csv::FIELDS) . $codec->line([
            'product', (string)$product->getId(), $path, 'catalog/product/view/id/' . $product->getId(),
            '0', (string)$store->getId(), '', '1', $metadata
        ]);
        self::assertSame([], $objectManager->get(Validator::class)->validate($csv)['errors']);
        self::assertSame(1, $objectManager->get(Importer::class)->execute($csv));
        $resource = $objectManager->get(ResourceConnection::class);
        $relation = $resource->getConnection()->fetchRow($resource->getConnection()->select()
            ->from(['r' => $resource->getTableName('url_rewrite')], ['metadata'])
            ->join(
                ['c' => $resource->getTableName('catalog_url_rewrite_product_category')],
                'r.url_rewrite_id = c.url_rewrite_id',
                ['product_id', 'category_id']
            )->where('r.request_path = ?', $path)->where('r.store_id = ?', $store->getId()));
        self::assertSame((int)$product->getId(), (int)$relation['product_id']);
        self::assertSame((int)$category->getId(), (int)$relation['category_id']);
        self::assertSame($metadata, $relation['metadata']);
    }
}

<?php
declare(strict_types=1);

namespace Loki\AdminUrlRewrite\Model\Transfer;

use Magento\Cms\Api\Data\PageInterface;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\EntityManager\MetadataPool;
use Magento\Framework\Module\Manager;

class Validator
{
    public function __construct(
        private readonly Csv $csv,
        private readonly RowValidator $rowValidator,
        private readonly ResourceConnection $resource,
        private readonly MetadataPool $metadataPool,
        private readonly Manager $moduleManager
    ) {
    }

    public function validate(string $content): array
    {
        $result = $this->csv->parse($content);
        $valid = [];
        $catalogEnabled = $this->moduleManager->isEnabled('Magento_Catalog');
        foreach ($result['rows'] as $number => $row) {
            $errors = $this->rowValidator->validate($row);
            if ($errors === [] && !$catalogEnabled && in_array($row['entity_type'], ['product', 'category'], true)) {
                $errors['entity_type'] = (string)__(
                    'entity_type %1 cannot be validated because the Magento_Catalog module is not enabled.',
                    $row['entity_type']
                );
            }
            if ($errors !== []) {
                $result['errors'][$number] = implode(' ', $errors);
            } else {
                $valid[$number] = $row;
            }
        }
        if ($valid === []) {
            return $result;
        }
        $references = $this->references($valid, $catalogEnabled);
        foreach ($valid as $number => $row) {
            $error = $this->relationshipError($row, $references);
            if ($error !== '') {
                $result['errors'][$number] = $error;
            }
        }
        $result['errors'] += $this->conflicts($valid);
        ksort($result['errors']);
        return $result;
    }

    private function references(array $rows, bool $catalogEnabled): array
    {
        $connection = $this->resource->getConnection();
        $products = [];
        $relatedProducts = [];
        $categories = [];
        $pages = [];
        foreach ($rows as $row) {
            if ($row['entity_type'] === 'product') {
                $products[] = (int)$row['entity_id'];
            }
            if ($row['entity_type'] === 'category') {
                $categories[] = (int)$row['entity_id'];
            }
            if ($row['entity_type'] === 'cms-page') {
                $pages[] = (int)$row['entity_id'];
            }
            $metadata = json_decode($row['metadata'], true);
            if (isset($metadata['category_id'])) {
                $categories[] = (int)$metadata['category_id'];
                $relatedProducts[] = (int)$row['entity_id'];
            }
        }
        $stores = $connection->fetchAssoc($connection->select()
            ->from(['s' => $this->resource->getTableName('store')], ['store_id', 'website_id'])
            ->join(
                ['g' => $this->resource->getTableName('store_group')],
                's.group_id = g.group_id',
                ['root_category_id']
            )
            ->where('s.store_id IN (?)', array_unique(array_column($rows, 'store_id'))));
        $categoryRows = [];
        $websites = [];
        $assignments = [];
        if ($catalogEnabled) {
            [$categoryRows, $websites, $assignments] = $this->catalogReferences(
                $categories,
                $products,
                $relatedProducts
            );
        }
        $productWebsites = [];
        foreach ($websites as $website) {
            $productWebsites[$website['product_id']][$website['website_id']] = true;
        }
        $productCategories = [];
        foreach ($assignments as $assignment) {
            foreach (explode('/', $assignment['path']) as $categoryId) {
                $productCategories[$assignment['product_id']][$categoryId] = true;
            }
        }
        return [
            'stores' => $stores, 'categories' => $categoryRows,
            'websites' => $productWebsites, 'assignments' => $productCategories,
            'pages' => $this->pageStores($pages)
        ];
    }

    private function catalogReferences(array $categories, array $products, array $relatedProducts): array
    {
        $connection = $this->resource->getConnection();
        $categoryRows = $connection->fetchAssoc($connection->select()
            ->from($this->resource->getTableName('catalog_category_entity'), ['entity_id', 'path'])
            ->where('entity_id IN (?)', array_unique($categories ?: [0])));
        $websites = $connection->fetchAll($connection->select()
            ->from($this->resource->getTableName('catalog_product_website'), ['product_id', 'website_id'])
            ->where('product_id IN (?)', array_unique($products ?: [0])));
        $assignments = $connection->fetchAll($connection->select()
            ->from(['p' => $this->resource->getTableName('catalog_category_product')], ['product_id'])
            ->join(
                ['c' => $this->resource->getTableName('catalog_category_entity')],
                'p.category_id = c.entity_id',
                ['path']
            )
            ->where('p.product_id IN (?)', array_unique($relatedProducts ?: [0])));
        return [$categoryRows, $websites, $assignments];
    }

    private function pageStores(array $pageIds): array
    {
        if ($pageIds === []) {
            return [];
        }
        $connection = $this->resource->getConnection();
        $linkField = $this->metadataPool->getMetadata(PageInterface::class)->getLinkField();
        $assignments = $connection->fetchAll($connection->select()
            ->from(['p' => $this->resource->getTableName('cms_page')], ['page_id'])
            ->join(
                ['s' => $this->resource->getTableName('cms_page_store')],
                's.' . $linkField . ' = p.' . $linkField,
                ['store_id']
            )->where('p.page_id IN (?)', array_unique($pageIds)));
        $stores = [];
        foreach ($assignments as $assignment) {
            $stores[$assignment['page_id']][$assignment['store_id']] = true;
        }
        return $stores;
    }

    private function relationshipError(array $row, array $references): string
    {
        $store = $references['stores'][(int)$row['store_id']] ?? null;
        if (!$store) {
            return (string)__('store_id must be the ID of an existing store.');
        }
        $entityId = (int)$row['entity_id'];
        if ($row['entity_type'] === 'product'
            && empty($references['websites'][$entityId][$store['website_id']])
        ) {
            return (string)__('entity_id must be an existing product assigned to the website of store_id.');
        }
        if ($row['entity_type'] === 'cms-page'
            && empty($references['pages'][$entityId][0])
            && empty($references['pages'][$entityId][(int)$row['store_id']])
        ) {
            return (string)__('entity_id must be an existing CMS page assigned to store_id.');
        }
        $metadata = json_decode($row['metadata'], true);
        $categoryId = $row['entity_type'] === 'category' ? $entityId : (int)($metadata['category_id'] ?? 0);
        if ($categoryId > 0) {
            $category = $references['categories'][$categoryId] ?? null;
            if (!$category || !in_array((string)$store['root_category_id'], explode('/', $category['path']), true)) {
                return $row['entity_type'] === 'category'
                    ? (string)__('entity_id must be an existing category within the root category of store_id.')
                    : (string)__('metadata.category_id must be a category within the root category of store_id.');
            }
            if ($row['entity_type'] === 'product' && empty($references['assignments'][$entityId][$categoryId])) {
                return (string)__('metadata.category_id must be a category the product is assigned to.');
            }
        }
        return '';
    }

    private function conflicts(array $rows): array
    {
        $connection = $this->resource->getConnection();
        $table = $this->resource->getTableName('url_rewrite');
        $collation = (string)$connection->fetchOne(
            'SELECT COLLATION_NAME FROM information_schema.COLUMNS'
            . ' WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?',
            [$table, 'request_path']
        );
        if (!preg_match('/^[a-zA-Z0-9_]+$/D', $collation)) {
            throw new \RuntimeException('Cannot determine URL rewrite collation.');
        }
        $charset = explode('_', $collation)[0];
        $errors = [];
        $seen = [];
        foreach (array_chunk($rows, 200, true) as $chunk) {
            $queries = [];
            $bindings = [];
            foreach ($chunk as $number => $row) {
                $queries[] = 'SELECT ' . (int)$number . ' AS record_number, '
                    . 'HEX(WEIGHT_STRING(CONVERT(? USING ' . $charset . ') COLLATE '
                    . $collation . ' AS CHAR(255))) AS request_key';
                $bindings[] = $row['request_path'];
            }
            foreach ($connection->fetchPairs(implode(' UNION ALL ', $queries), $bindings) as $number => $key) {
                $key = (int)$chunk[$number]['store_id'] . ':' . $key;
                if (isset($seen[$key])) {
                    $errors[$number] = $this->duplicateError($seen[$key]);
                    $errors[$seen[$key]] = $this->duplicateError($number);
                }
                $seen[$key] = $number;
            }
            $existing = $connection->fetchAll($connection->select()->from(
                $table,
                ['store_id', 'request_key' => new \Zend_Db_Expr('HEX(WEIGHT_STRING(request_path AS CHAR(255)))')]
            )->where('store_id IN (?)', array_unique(array_column($chunk, 'store_id')))
                ->where('request_path IN (?)', array_column($chunk, 'request_path')));
            foreach ($existing as $rewrite) {
                $key = (int)$rewrite['store_id'] . ':' . $rewrite['request_key'];
                if (isset($seen[$key])) {
                    $errors[$seen[$key]] = (string)__(
                        'request_path already exists for this store_id; choose a path that is not in use.'
                    );
                }
            }
        }
        return $errors;
    }

    private function duplicateError(int $record): string
    {
        return (string)__('request_path must be unique per store_id; it duplicates record %1.', $record);
    }
}

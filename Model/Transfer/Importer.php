<?php
declare(strict_types=1);

namespace Loki\AdminUrlRewrite\Model\Transfer;

use Magento\Framework\App\ResourceConnection;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Module\Manager;
use Psr\Log\LoggerInterface;

class Importer
{
    public function __construct(
        private readonly Validator $validator,
        private readonly ResourceConnection $resource,
        private readonly Manager $moduleManager,
        private readonly LoggerInterface $logger
    ) {
    }

    public function execute(string $csv): int
    {
        $result = $this->validator->validate($csv);
        if ($result['errors'] !== []) {
            throw new LocalizedException(__('Import rejected. Preview the CSV again to see current row errors.'));
        }
        $connection = $this->resource->getConnection();
        $table = $this->resource->getTableName('url_rewrite');
        $relateCategories = $this->moduleManager->isEnabled('Magento_CatalogUrlRewrite');
        $connection->beginTransaction();
        try {
            foreach ($result['rows'] as $row) {
                $connection->insert($table, $this->nullEmptyColumns($row));
                $metadata = json_decode($row['metadata'], true);
                if ($relateCategories && $row['entity_type'] === 'product' && isset($metadata['category_id'])) {
                    $connection->insert($this->resource->getTableName('catalog_url_rewrite_product_category'), [
                        'url_rewrite_id' => (int)$connection->lastInsertId($table),
                        'product_id' => (int)$row['entity_id'],
                        'category_id' => (int)$metadata['category_id']
                    ]);
                }
            }
            $connection->commit();
        } catch (\Throwable $exception) {
            $connection->rollBack();
            $this->logger->error('URL rewrite import failed.', ['exception' => $exception]);
            throw new LocalizedException(
                __('No rewrites were imported. Data changed or a database conflict occurred; preview again.'),
                new \Exception('Import transaction failed.', 0, $exception)
            );
        }
        return count($result['rows']);
    }

    private function nullEmptyColumns(array $row): array
    {
        foreach (['description', 'metadata'] as $column) {
            if ($row[$column] === '') {
                $row[$column] = null;
            }
        }
        return $row;
    }
}

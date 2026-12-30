<?php
declare(strict_types=1);

namespace Loki\AdminUrlRewrite\Model\Transfer;

use Magento\Framework\Api\Search\SearchCriteriaInterface;
use Magento\Framework\Api\SortOrder;
use Magento\Framework\Api\SortOrderBuilder;
use Magento\Framework\App\Filesystem\DirectoryList;
use Magento\Framework\Filesystem;
use Magento\Ui\Component\MassAction\Filter;

class Exporter
{
    private const PAGE_SIZE = 200;

    public function __construct(
        private readonly Filter $filter,
        private readonly Csv $csv,
        private readonly Filesystem $filesystem,
        private readonly SortOrderBuilder $sortOrderBuilder
    ) {
    }

    public function file(): array
    {
        $component = $this->filter->getComponent();
        $this->filter->prepareComponent($component);
        $this->filter->applySelectionOnTargetProvider();
        $provider = $component->getContext()->getDataProvider();
        $directory = $this->filesystem->getDirectoryWrite(DirectoryList::VAR_DIR);
        $directory->create('loki_url_rewrite_export');
        $path = 'loki_url_rewrite_export/' . bin2hex(random_bytes(32)) . '.csv';
        $stream = $directory->openFile($path, 'x');
        $directory->changePermissions($path, 0600);
        try {
            $stream->write($this->csv->line(Csv::FIELDS));
            $page = 1;
            $total = null;
            $criteria = $provider->getSearchCriteria()->setPageSize(self::PAGE_SIZE)->setCurrentPage($page);
            $this->addUniqueSortOrder($criteria);
            do {
                $searchResult = $provider->getSearchResult();
                if ($total !== null) {
                    $searchResult->setTotalCount($total);
                }
                foreach ($searchResult->getItems() as $item) {
                    $row = [];
                    foreach (Csv::FIELDS as $field) {
                        $row[] = (string)$item->getData($field);
                    }
                    $stream->write($this->csv->line($row));
                }
                $total ??= (int)$searchResult->getTotalCount();
                $criteria->setCurrentPage(++$page);
            } while (($page - 1) * self::PAGE_SIZE < $total);
        } catch (\Throwable $exception) {
            $stream->close();
            $directory->delete($path);
            throw $exception;
        }
        $stream->close();
        return ['type' => 'filename', 'value' => $path, 'rm' => true];
    }

    private function addUniqueSortOrder(SearchCriteriaInterface $criteria): void
    {
        $sortOrders = $criteria->getSortOrders() ?? [];
        $fields = array_map(fn (SortOrder $sortOrder): string => (string)$sortOrder->getField(), $sortOrders);
        if (in_array('url_rewrite_id', $fields, true)) {
            return;
        }
        $sortOrders[] = $this->sortOrderBuilder->setField('url_rewrite_id')
            ->setDirection(SortOrder::SORT_ASC)
            ->create();
        $criteria->setSortOrders($sortOrders);
    }
}

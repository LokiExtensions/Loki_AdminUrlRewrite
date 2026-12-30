<?php
declare(strict_types=1);

namespace Loki\AdminUrlRewrite\Test\Unit;

use Loki\AdminUrlRewrite\Model\Transfer\Csv;
use Loki\AdminUrlRewrite\Model\Transfer\Exporter;
use Magento\Framework\Api\Search\SearchCriteria;
use Magento\Framework\Api\Search\SearchResultInterface;
use Magento\Framework\Api\SortOrder;
use Magento\Framework\Api\SortOrderBuilder;
use Magento\Framework\DataObject;
use Magento\Framework\Filesystem;
use Magento\Framework\Filesystem\Directory\WriteInterface;
use Magento\Framework\Filesystem\File\WriteInterface as FileWriteInterface;
use Magento\Framework\View\Element\UiComponent\ContextInterface;
use Magento\Framework\View\Element\UiComponent\DataProvider\DataProviderInterface;
use Magento\Framework\View\Element\UiComponentInterface;
use Magento\Ui\Component\MassAction\Filter;
use PHPUnit\Framework\TestCase;

class ExporterTest extends TestCase
{
    private string $written = '';

    public function testStreamsEveryPageAndCountsOnlyOnce(): void
    {
        $criteria = new SearchCriteria();
        $counted = 0;
        $totals = [];
        $this->exporter($criteria, 450, $counted, $totals)->file();
        $rows = (new Csv())->parse($this->written)['rows'];
        self::assertSame(range(1, 450), array_map('intval', array_column($rows, 'entity_id')));
        self::assertSame(3, $criteria->getCurrentPage() - 1);
        self::assertSame(1, $counted);
        self::assertSame([450, 450], $totals);
    }

    public function testStopsAfterAnExactPageMultiple(): void
    {
        $criteria = new SearchCriteria();
        $counted = 0;
        $totals = [];
        $this->exporter($criteria, 400, $counted, $totals)->file();
        self::assertCount(400, (new Csv())->parse($this->written)['rows']);
        self::assertSame(2, $criteria->getCurrentPage() - 1);
    }

    public function testAddsIdAsSecondarySortToKeepPagesStable(): void
    {
        $criteria = (new SearchCriteria())->setSortOrders([$this->sortOrder('redirect_type', 'DESC')]);
        $counted = 0;
        $totals = [];
        $this->exporter($criteria, 1, $counted, $totals)->file();
        self::assertSame(
            [['redirect_type', 'DESC'], ['url_rewrite_id', 'ASC']],
            array_map(
                fn (SortOrder $order): array => [$order->getField(), $order->getDirection()],
                $criteria->getSortOrders()
            )
        );
    }

    public function testKeepsDirectionWhenIdIsAlreadySorted(): void
    {
        $sortOrder = $this->sortOrder('url_rewrite_id', 'DESC');
        $criteria = (new SearchCriteria())->setSortOrders([$sortOrder]);
        $counted = 0;
        $totals = [];
        $this->exporter($criteria, 1, $counted, $totals)->file();
        self::assertSame([$sortOrder], $criteria->getSortOrders());
    }

    private function sortOrder(string $field, string $direction): SortOrder
    {
        return new SortOrder([SortOrder::FIELD => $field, SortOrder::DIRECTION => $direction]);
    }

    private function exporter(SearchCriteria $criteria, int $total, int &$counted, array &$totals): Exporter
    {
        $provider = $this->createMock(DataProviderInterface::class);
        $provider->method('getSearchCriteria')->willReturn($criteria);
        $provider->method('getSearchResult')->willReturnCallback(
            function () use ($criteria, $total, &$counted, &$totals) {
                $result = $this->createMock(SearchResultInterface::class);
                $first = ($criteria->getCurrentPage() - 1) * $criteria->getPageSize() + 1;
                $last = min($total, $first + $criteria->getPageSize() - 1);
                $items = [];
                for ($id = $first; $id <= $last; ++$id) {
                    $items[] = new DataObject(['entity_id' => (string)$id]);
                }
                $result->method('getItems')->willReturn($items);
                $result->method('getTotalCount')->willReturnCallback(function () use ($total, &$counted): int {
                    ++$counted;
                    return $total;
                });
                $result->method('setTotalCount')->willReturnCallback(function ($count) use ($result, &$totals) {
                    $totals[] = $count;
                    return $result;
                });
                return $result;
            }
        );
        $context = $this->createMock(ContextInterface::class);
        $context->method('getDataProvider')->willReturn($provider);
        $component = $this->createMock(UiComponentInterface::class);
        $component->method('getContext')->willReturn($context);
        $filter = $this->createMock(Filter::class);
        $filter->method('getComponent')->willReturn($component);
        $stream = $this->createMock(FileWriteInterface::class);
        $this->written = '';
        $stream->method('write')->willReturnCallback(function ($data): int {
            $this->written .= $data;
            return strlen($data);
        });
        $directory = $this->createMock(WriteInterface::class);
        $directory->method('openFile')->willReturn($stream);
        $filesystem = $this->createMock(Filesystem::class);
        $filesystem->method('getDirectoryWrite')->willReturn($directory);
        $builder = $this->createMock(SortOrderBuilder::class);
        $builder->method('setField')->willReturnSelf();
        $builder->method('setDirection')->willReturnSelf();
        $builder->method('create')->willReturn($this->sortOrder('url_rewrite_id', 'ASC'));
        return new Exporter($filter, new Csv(), $filesystem, $builder);
    }
}

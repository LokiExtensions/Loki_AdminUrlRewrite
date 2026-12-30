<?php declare(strict_types=1);

namespace Loki\AdminUrlRewrite\Test\Fixture;

use Magento\Cms\Api\Data\PageInterfaceFactory;
use Magento\Cms\Api\PageRepositoryInterface;
use Magento\Framework\DataObject;
use Magento\TestFramework\Fixture\Data\ProcessorInterface;
use Magento\TestFramework\Fixture\RevertibleDataFixtureInterface;

class CmsPage implements RevertibleDataFixtureInterface
{
    public function __construct(
        private readonly ProcessorInterface $dataProcessor,
        private readonly PageInterfaceFactory $pageFactory,
        private readonly PageRepositoryInterface $pageRepository
    ) {
    }

    public function apply(array $data = []): ?DataObject
    {
        $page = $this->pageFactory->create();
        $page->setData($this->dataProcessor->process($this, array_merge([
            'identifier' => 'page%uniqid%',
            'title' => 'Page%uniqid%',
            'content' => 'PageContent%uniqid%',
            'is_active' => 1,
            'store_id' => [0]
        ], $data)));

        return $this->pageRepository->save($page);
    }

    public function revert(DataObject $data): void
    {
        $this->pageRepository->delete($data);
    }
}

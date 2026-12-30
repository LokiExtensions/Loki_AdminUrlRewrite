<?php
declare(strict_types=1);

namespace Loki\AdminUrlRewrite\Test\Integration;

use Loki\AdminUrlRewrite\Model\Transfer\Csv;
use Loki\AdminUrlRewrite\Model\Transfer\Stage;
use Magento\Backend\Model\Auth\Session;
use Magento\Framework\App\Request\Http as HttpRequest;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\Data\Form\FormKey;
use Magento\Store\Model\StoreManagerInterface;
use Magento\TestFramework\TestCase\AbstractBackendController;

abstract class AbstractTransferController extends AbstractBackendController
{
    protected function postWithFormKey(array $values): void
    {
        $values['form_key'] = $this->_objectManager->get(FormKey::class)->getFormKey();
        $this->getRequest()->setMethod(HttpRequest::METHOD_POST)->setPostValue($values);
    }

    protected function assertRejectedForFormKey(): void
    {
        $this->assertRedirect(self::stringContains('/admin/dashboard/'));
    }

    protected function uniquePath(): string
    {
        return 'loki-controller-' . bin2hex(random_bytes(12));
    }

    protected function csv(array $paths): string
    {
        $codec = $this->_objectManager->get(Csv::class);
        $store = current($this->_objectManager->get(StoreManagerInterface::class)->getStores());
        $csv = $codec->line(Csv::FIELDS);
        foreach ($paths as $path) {
            $csv .= $codec->line(['custom', '0', $path, 'target', '301', (string)$store->getId(), '', '0', '']);
        }
        return $csv;
    }

    protected function adminId(): int
    {
        return (int)$this->_objectManager->get(Session::class)->getUser()->getId();
    }

    protected function stageRewrite(string $path): string
    {
        return $this->_objectManager->get(Stage::class)->save($this->csv([$path]), $this->adminId());
    }

    protected function countRewrites(string $path): int
    {
        $resource = $this->_objectManager->get(ResourceConnection::class);
        $connection = $resource->getConnection();
        return count($connection->fetchCol($connection->select()
            ->from($resource->getTableName('url_rewrite'), ['url_rewrite_id'])
            ->where('request_path LIKE ?', $path . '%')));
    }

    protected function deleteRewrites(string $path): void
    {
        $resource = $this->_objectManager->get(ResourceConnection::class);
        $resource->getConnection()->delete(
            $resource->getTableName('url_rewrite'),
            ['request_path LIKE ?' => $path . '%']
        );
    }
}

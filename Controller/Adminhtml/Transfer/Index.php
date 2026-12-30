<?php
declare(strict_types=1);

namespace Loki\AdminUrlRewrite\Controller\Adminhtml\Transfer;

use Magento\Backend\App\Action;
use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\View\Result\Page;

class Index extends Action implements HttpGetActionInterface
{
    public const ADMIN_RESOURCE = 'Loki_AdminUrlRewrite::import';

    public function execute(): Page
    {
        $page = $this->resultFactory->create('page');
        $page->setActiveMenu('Loki_AdminUrlRewrite::url_rewrites');
        $page->getConfig()->getTitle()->prepend(__('Import URL Rewrites'));
        return $page;
    }
}

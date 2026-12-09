<?php declare(strict_types=1);

namespace Loki\AdminUrlRewrite\Controller\Adminhtml\Index;

use Magento\Backend\App\Action;
use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\View\Result\Page;

class Index extends Action implements HttpGetActionInterface
{
    public const ADMIN_RESOURCE = 'Magento_UrlRewrite::urlrewrite';

    public function execute(): Page
    {
        /** @var Page $resultPage */
        $resultPage = $this->resultFactory->create('page');
        $resultPage->setActiveMenu('Loki_AdminUrlRewrite::url_rewrites');
        $resultPage->getConfig()->getTitle()->prepend((string)__('URL Rewrites'));

        return $resultPage;
    }
}

<?php
declare(strict_types=1);

namespace Loki\AdminUrlRewrite\Controller\Adminhtml\Transfer;

use Loki\AdminUrlRewrite\Model\Transfer\Exporter;
use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\App\Filesystem\DirectoryList;
use Magento\Framework\App\Response\Http\FileFactory;
use Magento\Framework\App\ResponseInterface;
use Magento\Framework\Controller\ResultInterface;

class Export extends Action implements HttpPostActionInterface
{
    public const ADMIN_RESOURCE = 'Loki_AdminUrlRewrite::export';

    public function __construct(
        Context $context,
        private readonly Exporter $exporter,
        private readonly FileFactory $fileFactory
    ) {
        parent::__construct($context);
    }

    public function execute(): ResponseInterface|ResultInterface
    {
        $this->getRequest()->setParam('namespace', 'url_rewrite_listing');
        try {
            return $this->fileFactory->create(
                'url-rewrites.csv',
                $this->exporter->file(),
                DirectoryList::VAR_DIR,
                'text/csv; charset=UTF-8'
            );
        } catch (\Exception $exception) {
            $this->messageManager->addExceptionMessage($exception, __('Could not export URL rewrites.'));
            return $this->resultRedirectFactory->create()->setPath('loki_url_rewrite/index/index');
        }
    }
}

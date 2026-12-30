<?php
declare(strict_types=1);

namespace Loki\AdminUrlRewrite\Controller\Adminhtml\Transfer;

use Loki\AdminUrlRewrite\Model\Transfer\Importer;
use Loki\AdminUrlRewrite\Model\Transfer\Stage;
use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\Controller\ResultInterface;
use Magento\Framework\Exception\LocalizedException;

class Commit extends Action implements HttpPostActionInterface
{
    public const ADMIN_RESOURCE = 'Loki_AdminUrlRewrite::import';

    public function __construct(
        Context $context,
        private readonly Stage $stage,
        private readonly Importer $importer
    ) {
        parent::__construct($context);
    }

    public function execute(): ResultInterface
    {
        try {
            $token = $this->getRequest()->getParam('token');
            if (!is_string($token)) {
                throw new LocalizedException(__('Invalid preview token.'));
            }
            $csv = $this->stage->load($token, (int)$this->_auth->getUser()->getId());
            $this->stage->remove($token);
            $count = $this->importer->execute($csv);
            $this->messageManager->addSuccessMessage(__('%1 rewrites imported.', $count));
            return $this->resultRedirectFactory->create()->setPath('loki_url_rewrite/index/index');
        } catch (LocalizedException $exception) {
            $this->messageManager->addErrorMessage($exception->getMessage());
        } catch (\Exception $exception) {
            $this->messageManager->addExceptionMessage($exception, __('Could not import URL rewrites.'));
        }
        return $this->resultRedirectFactory->create()->setPath('*/*/index');
    }
}

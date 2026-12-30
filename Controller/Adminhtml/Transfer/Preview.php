<?php
declare(strict_types=1);

namespace Loki\AdminUrlRewrite\Controller\Adminhtml\Transfer;

use Loki\AdminUrlRewrite\Model\Transfer\Csv;
use Loki\AdminUrlRewrite\Model\Transfer\Stage;
use Loki\AdminUrlRewrite\Model\Transfer\Validator;
use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\Controller\ResultInterface;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Filesystem\Driver\File;

class Preview extends Action implements HttpPostActionInterface
{
    public const ADMIN_RESOURCE = 'Loki_AdminUrlRewrite::import';

    public function __construct(
        Context $context,
        private readonly Validator $validator,
        private readonly Stage $stage,
        private readonly File $file
    ) {
        parent::__construct($context);
    }

    public function execute(): ResultInterface
    {
        try {
            $upload = $this->getRequest()->getFiles('csv_file');
            if (!is_array($upload) || (int)($upload['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK
                // phpcs:ignore Magento2.Functions.DiscouragedFunction
                || !is_string($upload['tmp_name'] ?? null) || !is_uploaded_file($upload['tmp_name'])
                || (int)($upload['size'] ?? 0) > Csv::MAX_BYTES
            ) {
                throw new LocalizedException(__('Upload a CSV file no larger than 10 MiB.'));
            }
            $stream = $this->file->fileOpen($upload['tmp_name'], 'rb');
            try {
                $csv = $this->file->fileRead($stream, Csv::MAX_BYTES + 1);
            } finally {
                $this->file->fileClose($stream);
            }
            $result = $this->validator->validate($csv);
            $token = '';
            if ($result['errors'] === []) {
                $token = $this->stage->save($csv, (int)$this->_auth->getUser()->getId());
            }
            $page = $this->resultFactory->create('page');
            $page->addHandle('loki_url_rewrite_transfer_index');
            $page->getConfig()->getTitle()->prepend(
                $result['errors'] === []
                    ? __('Preview URL Rewrite Import')
                    : __('Import Rejected: URL Rewrite Preview')
            );
            $page->getLayout()->getBlock('loki_url_rewrite.transfer')
                ->setData('preview', $result)->setData('token', $token);
            return $page;
        } catch (LocalizedException $exception) {
            $this->messageManager->addErrorMessage($exception->getMessage());
        } catch (\Exception $exception) {
            $this->messageManager->addExceptionMessage($exception, __('Could not prepare the import preview.'));
        }
        return $this->resultRedirectFactory->create()->setPath('*/*/index');
    }
}

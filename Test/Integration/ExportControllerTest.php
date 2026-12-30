<?php
declare(strict_types=1);

namespace Loki\AdminUrlRewrite\Test\Integration;

use Loki\AdminUrlRewrite\Controller\Adminhtml\Transfer\Export;
use Loki\AdminUrlRewrite\Model\Transfer\Csv;
use Magento\Backend\Model\Auth\Session;
use Magento\Framework\App\Request\Http as HttpRequest;
use Magento\TestFramework\Fixture\AppArea;

class ExportControllerTest extends AbstractTransferController
{
    protected $resource = 'Loki_AdminUrlRewrite::export';
    protected $uri = 'backend/loki_url_rewrite/transfer/export';
    protected $httpMethod = HttpRequest::METHOD_POST;

    protected function setUp(): void
    {
        parent::setUp();
        $this->postWithFormKey(['excluded' => 'false']);
    }

    #[AppArea('adminhtml')]
    public function testExportReturnsCsvAttachment(): void
    {
        $this->_objectManager->get(Session::class)->setIsFirstPageAfterLogin(false);
        $response = $this->_objectManager->create(Export::class)->execute();
        ob_start();
        $response->sendResponse();
        $body = (string)ob_get_clean();
        self::assertStringStartsWith($this->_objectManager->get(Csv::class)->line(Csv::FIELDS), $body);
        self::assertStringContainsString(
            'url-rewrites.csv',
            (string)$response->getHeader('Content-Disposition')->getFieldValue()
        );
        self::assertStringContainsString(
            'text/csv',
            (string)$response->getHeader('Content-Type')->getFieldValue()
        );
    }

    public function testExportRejectsInvalidFormKey(): void
    {
        $this->getRequest()->setPostValue(['form_key' => 'invalid', 'excluded' => 'false']);
        $this->dispatch($this->uri);
        $this->assertRejectedForFormKey();
    }
}

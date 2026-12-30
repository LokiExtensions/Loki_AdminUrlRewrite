<?php
declare(strict_types=1);

namespace Loki\AdminUrlRewrite\Test\Integration;

use Loki\AdminUrlRewrite\Model\Transfer\Stage;
use Magento\Framework\App\Request\Http as HttpRequest;
use Magento\Framework\Message\MessageInterface;

class TransferControllerTest extends AbstractTransferController
{
    protected $resource = 'Loki_AdminUrlRewrite::import';
    protected $uri = 'backend/loki_url_rewrite/transfer/index';

    public function testImportPageHasEscapedPostUploadForm(): void
    {
        $this->dispatch($this->uri);
        $body = $this->getResponse()->getBody();
        self::assertStringContainsString('name="csv_file"', $body);
        self::assertStringContainsString('name="form_key"', $body);
        self::assertStringContainsString('multipart/form-data', $body);
    }

    public function testCommitRejectsInvalidFormKeyWithoutImporting(): void
    {
        $path = $this->uniquePath();
        $token = $this->stageRewrite($path);
        $this->getRequest()->setMethod(HttpRequest::METHOD_POST)->setPostValue([
            'form_key' => 'invalid',
            'token' => $token
        ]);
        $this->dispatch('backend/loki_url_rewrite/transfer/commit');
        $this->assertRejectedForFormKey();
        self::assertSame(0, $this->countRewrites($path));
        self::assertNotEmpty($this->_objectManager->get(Stage::class)->load($token, $this->adminId()));
    }

    public function testCommitWithValidFormKeyImportsStagedRewrites(): void
    {
        $path = $this->uniquePath();
        $token = $this->stageRewrite($path);
        $this->postWithFormKey(['token' => $token]);
        $this->dispatch('backend/loki_url_rewrite/transfer/commit');
        $this->assertSessionMessages(
            self::containsEqual('1 rewrites imported.'),
            MessageInterface::TYPE_SUCCESS
        );
        $this->assertRedirect(self::stringContains('loki_url_rewrite/index/index'));
        self::assertSame(1, $this->countRewrites($path));
        $this->deleteRewrites($path);
    }
}

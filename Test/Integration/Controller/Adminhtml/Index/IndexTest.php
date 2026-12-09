<?php declare(strict_types=1);

namespace Loki\AdminUrlRewrite\Test\Integration\Controller\Adminhtml\Index;

use Magento\TestFramework\TestCase\AbstractBackendController;

/**
 * @magentoAppArea adminhtml
 */
class IndexTest extends AbstractBackendController
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->resource = 'Magento_UrlRewrite::urlrewrite';
        $this->uri = 'backend/loki_url_rewrite/index/index';
    }

    public function testGridRendersTheCoreListing(): void
    {
        $this->dispatch($this->uri);

        $this->assertSame(200, $this->getResponse()->getHttpResponseCode());
        $body = (string)$this->getResponse()->getBody();
        $this->assertStringContainsString('name="namespace" value="url_rewrite_listing"', $body);
        $this->assertStringContainsString('url_rewrite/massDelete', $body);
        $this->assertStringContainsString('url_rewrite/inlineEdit', $body);
        $this->assertStringNotContainsString('id="grid-search"', $body);
        $this->assertStringContainsString('data-column="request_path"', $body);
    }
}

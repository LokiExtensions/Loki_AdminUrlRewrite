<?php declare(strict_types=1);

namespace Loki\AdminUrlRewrite\Test\Integration\Controller\Adminhtml\Index;

use Magento\Framework\App\Response\Http as HttpResponse;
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

        /** @var HttpResponse $response */
        $response = $this->getResponse();
        $this->assertSame(200, $response->getHttpResponseCode());
        $body = (string)$response->getBody();
        $this->assertStringContainsString('name="namespace" value="url_rewrite_listing"', $body);
        $this->assertStringContainsString('url_rewrite/massDelete', $body);
        $this->assertStringContainsString('url_rewrite/inlineEdit', $body);
        $this->assertStringNotContainsString('id="grid-search"', $body);
        $this->assertStringContainsString('data-column="request_path"', $body);
    }
}

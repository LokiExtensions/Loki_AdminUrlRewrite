<?php declare(strict_types=1);

namespace Loki\AdminUrlRewrite\Test\Integration\Controller\Adminhtml;

use Loki\AdminUrlRewrite\Test\Integration\AbstractTransferController;
use Magento\Backend\Model\Session;
use Magento\Backend\Model\UrlInterface;
use Magento\Framework\Message\MessageInterface;
use Magento\Store\Model\StoreManagerInterface;
use Magento\UrlRewrite\Model\UrlFinderInterface;
use Magento\UrlRewrite\Model\UrlPersistInterface;
use Magento\UrlRewrite\Service\V1\Data\UrlRewriteFactory;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * @magentoAppArea adminhtml
 * @magentoDbIsolation enabled
 */
class NativeFormReturnTest extends AbstractTransferController
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->resource = 'Magento_UrlRewrite::urlrewrite';
        $this->uri = 'backend/admin/url_rewrite/edit';
        $this->session()->setLokiUrlRewriteFromGrid(null);
    }

    public function testEditOpenedFromLokiGridGoesBackToLokiGrid(): void
    {
        $this->referer($this->lokiGridUrl());
        $this->dispatch($this->uri);

        $body = (string)$this->getResponse()->getBody();
        $this->assertSame(200, $this->getResponse()->getHttpResponseCode());
        $this->assertTrue($this->session()->getLokiUrlRewriteFromGrid());
        $this->assertStringContainsString("setLocation('" . $this->lokiGridUrl() . "')", $body);
        $this->assertStringNotContainsString("setLocation('" . $this->coreGridUrl(), $body);
    }

    public function testEditOpenedFromTheCoreGridKeepsTheCoreBackButton(): void
    {
        $this->session()->setLokiUrlRewriteFromGrid(true);
        $this->referer($this->coreGridUrl());
        $this->dispatch($this->uri);

        $body = (string)$this->getResponse()->getBody();
        $this->assertNotTrue($this->session()->getLokiUrlRewriteFromGrid());
        $this->assertStringContainsString("setLocation('" . $this->coreGridUrl(), $body);
        $this->assertStringNotContainsString("setLocation('" . $this->lokiGridUrl(), $body);
    }

    public function testEditOpenedWithoutRefererKeepsTheCoreBackButton(): void
    {
        $this->session()->setLokiUrlRewriteFromGrid(true);
        $this->dispatch($this->uri);

        $this->assertNotTrue($this->session()->getLokiUrlRewriteFromGrid());
        $this->assertStringContainsString(
            "setLocation('" . $this->coreGridUrl(),
            (string)$this->getResponse()->getBody()
        );
    }

    public function testReloadedFormKeepsTheLokiOrigin(): void
    {
        $this->session()->setLokiUrlRewriteFromGrid(true);
        $this->referer($this->editUrl() . 'id/5/');
        $this->dispatch($this->uri);

        $this->assertTrue($this->session()->getLokiUrlRewriteFromGrid());
        $this->assertStringContainsString($this->lokiGridUrl(), (string)$this->getResponse()->getBody());
    }

    public function testSaveReturnsToLokiGridKeepingTheSuccessMessage(): void
    {
        $path = $this->uniquePath() . '.html';
        $this->session()->setLokiUrlRewriteFromGrid(true);
        $this->referer($this->editUrl());
        $this->postWithFormKey($this->formData($path));
        $this->dispatch('backend/admin/url_rewrite/save');

        $this->assertRedirect($this->stringStartsWith($this->lokiGridUrl()));
        $this->assertSessionMessages(
            $this->equalTo(['The URL Rewrite has been saved.']),
            MessageInterface::TYPE_SUCCESS
        );
        $this->assertSame(1, $this->countRewrites($path));
    }

    public function testSaveFromTheLokiGridRefererReturnsToLokiGrid(): void
    {
        $path = $this->uniquePath() . '.html';
        $this->referer($this->lokiGridUrl());
        $this->postWithFormKey($this->formData($path));
        $this->dispatch('backend/admin/url_rewrite/save');

        $this->assertRedirect($this->stringStartsWith($this->lokiGridUrl()));
    }

    public function testSaveOfAFormOpenedFromTheCoreGridReturnsToCoreGrid(): void
    {
        $path = $this->uniquePath() . '.html';
        $this->referer($this->coreGridUrl());
        $this->postWithFormKey($this->formData($path));
        $this->dispatch('backend/admin/url_rewrite/save');

        $this->assertRedirect($this->stringStartsWith($this->coreGridUrl()));
        $this->assertSame(1, $this->countRewrites($path));
    }

    public function testFailedSaveStaysOnTheNativeForm(): void
    {
        [, $path] = $this->createRewrite();
        $this->session()->setLokiUrlRewriteFromGrid(true);
        $this->referer($this->editUrl());
        $this->postWithFormKey($this->formData($path));
        $this->dispatch('backend/admin/url_rewrite/save');

        $this->assertRedirect($this->stringStartsWith((string)preg_replace('#key/[^/]+/$#', '', $this->editUrl())));
        $this->assertTrue($this->session()->getLokiUrlRewriteFromGrid());
    }

    #[DataProvider('forgedMarkers')]
    public function testForgedMarkersNeverReachTheLokiGrid(mixed $marker): void
    {
        $this->session()->setLokiUrlRewriteFromGrid($marker);
        $this->referer($this->editUrl());
        $this->postWithFormKey($this->formData($this->uniquePath() . '.html'));
        $this->dispatch('backend/admin/url_rewrite/save');

        $this->assertRedirect($this->stringStartsWith($this->coreGridUrl()));
    }

    public static function forgedMarkers(): array
    {
        return [['1'], [1], ['https://evil.test/'], ['yes'], [false]];
    }

    #[DataProvider('foreignReferers')]
    public function testForeignReferersResetTheLokiOrigin(string $referer): void
    {
        $this->session()->setLokiUrlRewriteFromGrid(true);
        $this->referer($referer);
        $this->postWithFormKey($this->formData($this->uniquePath() . '.html'));
        $this->dispatch('backend/admin/url_rewrite/save');

        $this->assertRedirect($this->stringStartsWith($this->coreGridUrl()));
        $this->assertNotTrue($this->session()->getLokiUrlRewriteFromGrid());
    }

    public static function foreignReferers(): array
    {
        return [['javascript:alert(1)'], ['https://evil.test/'], ['not a url'], ['//evil.test/admin/']];
    }

    public function testDeleteFromTheNativeFormReturnsToLokiGrid(): void
    {
        [$id, $path] = $this->createRewrite();
        $this->session()->setLokiUrlRewriteFromGrid(true);
        $this->referer($this->editUrl() . 'id/' . $id . '/');
        $this->getRequest()->setParam('id', $id);
        $this->postWithFormKey(['id' => $id]);
        $this->dispatch('backend/admin/url_rewrite/delete');

        $this->assertRedirect($this->stringStartsWith($this->lokiGridUrl()));
        $this->assertSessionMessages(
            $this->equalTo(['You deleted the URL rewrite.']),
            MessageInterface::TYPE_SUCCESS
        );
        $this->assertNull($this->findRewriteId($path));
    }

    public function testDeleteFromTheLokiRowActionReturnsToLokiGrid(): void
    {
        [$id, $path] = $this->createRewrite();
        $this->referer($this->lokiGridUrl());
        $this->getRequest()->setParam('id', $id);
        $this->postWithFormKey(['id' => $id]);
        $this->dispatch('backend/admin/url_rewrite/delete');

        $this->assertRedirect($this->stringStartsWith($this->lokiGridUrl()));
        $this->assertNull($this->findRewriteId($path));
    }

    public function testDeleteFromTheCoreGridReturnsToCoreGrid(): void
    {
        [$id, $path] = $this->createRewrite();
        $this->session()->setLokiUrlRewriteFromGrid(true);
        $this->referer($this->coreGridUrl());
        $this->getRequest()->setParam('id', $id);
        $this->postWithFormKey(['id' => $id]);
        $this->dispatch('backend/admin/url_rewrite/delete');

        $this->assertRedirect($this->stringStartsWith($this->coreGridUrl()));
    }

    private function session(): Session
    {
        return $this->_objectManager->get(Session::class);
    }

    private function urlBuilder(): UrlInterface
    {
        return $this->_objectManager->get(UrlInterface::class);
    }

    private function lokiGridUrl(): string
    {
        return $this->urlBuilder()->getUrl('loki_url_rewrite/index/index');
    }

    private function coreGridUrl(): string
    {
        return $this->urlBuilder()->getUrl('adminhtml/url_rewrite/');
    }

    private function editUrl(): string
    {
        return $this->urlBuilder()->getUrl('adminhtml/url_rewrite/edit');
    }

    private function referer(string $url): void
    {
        $this->getRequest()->getServer()->set('HTTP_REFERER', $url);
    }

    private function storeId(): int
    {
        return (int)current($this->_objectManager->get(StoreManagerInterface::class)->getStores())->getId();
    }

    private function formData(string $path): array
    {
        return [
            'request_path' => $path,
            'target_path' => 'target.html',
            'redirect_type' => 0,
            'store_id' => $this->storeId(),
            'description' => '',
        ];
    }

    private function createRewrite(): array
    {
        $path = $this->uniquePath() . '.html';
        $rewrite = $this->_objectManager->get(UrlRewriteFactory::class)->create()
            ->setEntityType('custom')
            ->setEntityId(0)
            ->setRequestPath($path)
            ->setTargetPath('target.html')
            ->setRedirectType(0)
            ->setStoreId($this->storeId());
        $this->_objectManager->get(UrlPersistInterface::class)->replace([$rewrite]);

        return [$this->findRewriteId($path), $path];
    }

    private function findRewriteId(string $path): ?int
    {
        $rewrite = $this->_objectManager->get(UrlFinderInterface::class)
            ->findOneByData(['request_path' => $path, 'store_id' => $this->storeId()]);

        return $rewrite === null ? null : (int)$rewrite->getUrlRewriteId();
    }
}

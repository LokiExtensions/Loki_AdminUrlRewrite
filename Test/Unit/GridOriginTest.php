<?php
declare(strict_types=1);

namespace Loki\AdminUrlRewrite\Test\Unit;

use Loki\AdminComponents\UiComponent\UiUrlRewriter;
use Loki\AdminUrlRewrite\Model\GridOrigin;
use Magento\Backend\Model\Session;
use Magento\Backend\Model\UrlInterface;
use Magento\Framework\App\Request\Http;
use PHPUnit\Framework\TestCase;

class GridOriginTest extends TestCase
{
    private const BASE = 'https://shop.test/admin/';

    private array $store = [];

    public function testLokiGridRefererActivatesTheOrigin(): void
    {
        $origin = $this->origin(self::BASE . 'loki_url_rewrite/index/index/key/abc/');
        $origin->remember();
        self::assertTrue($origin->isActive());
    }

    public function testLokiGridRefererWithoutTrailingIndexSegmentsActivatesTheOrigin(): void
    {
        $origin = $this->origin(self::BASE . 'loki_url_rewrite/');
        $origin->remember();
        self::assertTrue($origin->isActive());
    }

    public function testCoreGridRefererDeactivatesTheOrigin(): void
    {
        $this->store['active'] = true;
        $origin = $this->origin(self::BASE . 'admin/url_rewrite/index/key/abc/');
        $origin->remember();
        self::assertFalse($origin->isActive());
    }

    public function testMissingRefererDeactivatesTheOrigin(): void
    {
        $this->store['active'] = true;
        $origin = $this->origin('');
        $origin->remember();
        self::assertFalse($origin->isActive());
    }

    public function testOtherLokiPagesDoNotActivateTheOrigin(): void
    {
        $origin = $this->origin(self::BASE . 'loki_url_rewrite/transfer/index/key/abc/');
        $origin->remember();
        self::assertFalse($origin->isActive());
    }

    public function testNativeFormRefererKeepsTheRememberedOrigin(): void
    {
        $this->store['active'] = true;
        $origin = $this->origin(self::BASE . 'admin/url_rewrite/edit/id/5/key/abc/');
        $origin->remember();
        self::assertTrue($origin->isActive());
    }

    public function testNativeFormRefererDoesNotActivateAnInactiveOrigin(): void
    {
        $origin = $this->origin(self::BASE . 'admin/url_rewrite/edit/id/5/key/abc/');
        $origin->remember();
        self::assertFalse($origin->isActive());
    }

    public function testUnrelatedRefererWithRewriteLikePathDoesNotActivateTheOrigin(): void
    {
        $origin = $this->origin('https://evil.test/x/loki_url_rewrite_other/index/index/');
        $origin->remember();
        self::assertFalse($origin->isActive());
    }

    public function testCoreGridUrlIsRewrittenOnlyWhileActive(): void
    {
        $this->store['active'] = true;
        $origin = $this->origin('');
        self::assertSame(
            self::BASE . 'loki_url_rewrite/index/index/key/k2/',
            $origin->returnUrl(self::BASE . 'admin/url_rewrite/key/k1/')
        );
        self::assertSame(
            self::BASE . 'admin/url_rewrite/edit/id/5/',
            $origin->returnUrl(self::BASE . 'admin/url_rewrite/edit/id/5/')
        );
        $this->store['active'] = false;
        self::assertSame(
            self::BASE . 'admin/url_rewrite/key/k1/',
            $origin->returnUrl(self::BASE . 'admin/url_rewrite/key/k1/')
        );
    }

    public function testExternalUrlsAreNeverRewritten(): void
    {
        $this->store['active'] = true;
        $origin = $this->origin('');
        self::assertSame('https://evil.test/', $origin->returnUrl('https://evil.test/'));
    }

    public function testNothingIsRewrittenWithoutConfiguredLokiRoute(): void
    {
        $this->store['active'] = true;
        $origin = $this->origin(self::BASE . 'loki_url_rewrite/index/index/', null);
        $origin->remember();
        self::assertFalse($origin->isActive());
        self::assertSame(
            self::BASE . 'admin/url_rewrite/',
            $origin->returnUrl(self::BASE . 'admin/url_rewrite/')
        );
    }

    private function origin(string $referer, ?string $lokiRoute = 'loki_url_rewrite/index/index'): GridOrigin
    {
        $request = $this->createMock(Http::class);
        $request->method('getServer')->willReturn($referer);

        $session = $this->getMockBuilder(Session::class)
            ->disableOriginalConstructor()
            ->addMethods(['getLokiUrlRewriteFromGrid', 'setLokiUrlRewriteFromGrid'])
            ->getMock();
        $session->method('getLokiUrlRewriteFromGrid')->willReturnCallback(fn () => $this->store['active'] ?? null);
        $session->method('setLokiUrlRewriteFromGrid')->willReturnCallback(
            function (bool $active) use ($session) {
                $this->store['active'] = $active;
                return $session;
            }
        );

        $backendUrl = $this->createMock(UrlInterface::class);
        $backendUrl->method('getUrl')->willReturnCallback(
            function (...$arguments): string {
                self::assertSame([], array_filter($arguments, 'is_array'), 'Route params such as _nosecret stick to the shared URL model');
                return self::BASE . $this->path($arguments[0]) . 'key/k2/';
            }
        );

        $rewriter = $this->createMock(UiUrlRewriter::class);
        $rewriter->method('rewritePath')->willReturn($lokiRoute);

        return new GridOrigin($request, $session, $backendUrl, $rewriter);
    }

    private function path(string $route): string
    {
        return match (trim($route, '/')) {
            'adminhtml/url_rewrite/index', 'adminhtml/url_rewrite' => 'admin/url_rewrite/',
            'adminhtml/url_rewrite/edit' => 'admin/url_rewrite/edit/',
            default => trim($route, '/') . '/',
        };
    }
}

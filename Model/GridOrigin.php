<?php declare(strict_types=1);

namespace Loki\AdminUrlRewrite\Model;

use Loki\AdminComponents\UiComponent\UiUrlRewriter;
use Magento\Backend\Model\Session;
use Magento\Backend\Model\UrlInterface;
use Magento\Framework\App\Request\Http;

class GridOrigin
{
    private const CORE_GRID = 'adminhtml/url_rewrite/index';
    private const CORE_FORM = 'adminhtml/url_rewrite/edit';

    public function __construct(
        private readonly Http $request,
        private readonly Session $session,
        private readonly UrlInterface $backendUrl,
        private readonly UiUrlRewriter $uiUrlRewriter,
    ) {
    }

    public function remember(): void
    {
        $referer = $this->segments((string)$this->request->getServer('HTTP_REFERER'));
        $lokiGrid = $this->routeSegments($this->getLokiRoute());

        if ($lokiGrid !== [] && $referer === $lokiGrid) {
            $this->session->setLokiUrlRewriteFromGrid(true);
            return;
        }

        $form = $this->routeSegments(self::CORE_FORM);
        if (array_slice($referer, 0, count($form)) !== $form) {
            $this->session->setLokiUrlRewriteFromGrid(false);
        }
    }

    public function isActive(): bool
    {
        return $this->getLokiRoute() !== null && $this->session->getLokiUrlRewriteFromGrid() === true;
    }

    public function returnUrl(string $url): string
    {
        $lokiRoute = $this->getLokiRoute();
        if ($lokiRoute === null || !$this->isActive()) {
            return $url;
        }

        $coreGrid = $this->routeSegments(self::CORE_GRID);
        return $this->segments($url) === $coreGrid ? $this->backendUrl->getUrl($lokiRoute) : $url;
    }

    private function getLokiRoute(): ?string
    {
        return $this->uiUrlRewriter->rewritePath(self::CORE_GRID, '');
    }

    /**
     * @return string[]
     */
    private function routeSegments(?string $route): array
    {
        return $route === null ? [] : $this->segments($this->backendUrl->getUrl($route));
    }

    /**
     * @return string[]
     */
    private function segments(string $url): array
    {
        // phpcs:ignore Magento2.Functions.DiscouragedFunction
        $path = (string)parse_url($url, PHP_URL_PATH);
        $segments = array_values(array_filter(explode('/', $path), 'strlen'));
        $key = array_search('key', $segments, true);
        if ($key !== false) {
            $segments = array_slice($segments, 0, $key);
        }

        while ($segments !== [] && end($segments) === 'index') {
            array_pop($segments);
        }

        return $segments;
    }
}

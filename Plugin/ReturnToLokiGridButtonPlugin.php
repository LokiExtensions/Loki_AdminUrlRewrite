<?php declare(strict_types=1);

namespace Loki\AdminUrlRewrite\Plugin;

use Loki\AdminUrlRewrite\Model\GridOrigin;
use Magento\Backend\Block\Widget\Button\ButtonList;
use Magento\Backend\Block\Widget\Button\Toolbar;
use Magento\Framework\View\Element\AbstractBlock;
use Magento\UrlRewrite\Block\Edit;

class ReturnToLokiGridButtonPlugin
{
    public function __construct(
        private readonly GridOrigin $gridOrigin,
    ) {
    }

    public function beforePushButtons(Toolbar $subject, AbstractBlock $context, ButtonList $buttonList): void
    {
        if (!$context instanceof Edit) {
            return;
        }

        foreach ($buttonList->getItems() as $items) {
            foreach ($items as $item) {
                if ($item->getId() === 'back') {
                    $item->setData('onclick', $this->rewrite((string)$item->getData('onclick')));
                }
            }
        }
    }

    private function rewrite(string $onclick): string
    {
        return (string)preg_replace_callback(
            "#setLocation\('([^']*)'\)#",
            fn (array $match): string => "setLocation('" . $this->gridOrigin->returnUrl($match[1]) . "')",
            $onclick
        );
    }
}

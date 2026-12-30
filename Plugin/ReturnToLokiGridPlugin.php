<?php declare(strict_types=1);

namespace Loki\AdminUrlRewrite\Plugin;

use Loki\AdminUrlRewrite\Model\GridOrigin;
use Magento\Framework\App\Action\AbstractAction;
use Magento\Framework\App\Response\Http as HttpResponse;

class ReturnToLokiGridPlugin
{
    public function __construct(
        private readonly GridOrigin $gridOrigin,
    ) {
    }

    public function beforeExecute(AbstractAction $subject): void
    {
        $this->gridOrigin->remember();
    }

    public function afterExecute(AbstractAction $subject, mixed $result): mixed
    {
        $response = $subject->getResponse();
        if (!$response instanceof HttpResponse || !$response->isRedirect()) {
            return $result;
        }

        $location = $response->getHeader('Location');
        if ($location === false) {
            return $result;
        }

        $url = $location->getFieldValue();
        $returnUrl = $this->gridOrigin->returnUrl($url);
        if ($returnUrl !== $url) {
            $response->setRedirect($returnUrl);
        }

        return $result;
    }
}

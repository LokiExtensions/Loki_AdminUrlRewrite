<?php
declare(strict_types=1);

namespace Loki\AdminUrlRewrite\Controller\Adminhtml\Transfer;

function is_uploaded_file(string $path): bool
{
    return \is_file($path);
}

<?php
declare(strict_types=1);

namespace Loki\AdminUrlRewrite\Model\Transfer;

use Magento\Framework\App\Filesystem\DirectoryList;
use Magento\Framework\Filesystem;

class Cleanup
{
    public function __construct(private readonly Filesystem $filesystem)
    {
    }

    public function execute(): void
    {
        $directory = $this->filesystem->getDirectoryWrite(DirectoryList::VAR_DIR);
        if (!$directory->isExist('loki_url_rewrite_export')) {
            return;
        }
        foreach ($directory->read('loki_url_rewrite_export') as $path) {
            if (preg_match('#^loki_url_rewrite_export/[a-f0-9]{64}\.csv$#D', $path)
                && $directory->isFile($path)
                && (int)$directory->stat($path)['mtime'] < time() - 3600
            ) {
                $directory->delete($path);
            }
        }
    }
}

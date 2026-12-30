<?php
declare(strict_types=1);

namespace Loki\AdminUrlRewrite\Test\Unit;

use Loki\AdminUrlRewrite\Model\Transfer\Cleanup;
use Magento\Framework\Filesystem;
use Magento\Framework\Filesystem\Directory\WriteInterface;
use PHPUnit\Framework\TestCase;

class CleanupTest extends TestCase
{
    public function testRemovesOnlyExpiredExportFiles(): void
    {
        $directory = $this->createMock(WriteInterface::class);
        $old = 'loki_url_rewrite_export/' . str_repeat('a', 64) . '.csv';
        $recent = 'loki_url_rewrite_export/' . str_repeat('b', 64) . '.csv';
        $directory->method('isExist')->willReturn(true);
        $directory->method('read')->willReturn([$old, $recent, 'loki_url_rewrite_export/other']);
        $directory->method('isFile')->willReturn(true);
        $directory->method('stat')->willReturnCallback(
            fn ($path): array => ['mtime' => $path === $old ? time() - 7200 : time()]
        );
        $directory->expects(self::once())->method('delete')->with($old);
        $filesystem = $this->createMock(Filesystem::class);
        $filesystem->method('getDirectoryWrite')->willReturn($directory);
        (new Cleanup($filesystem))->execute();
    }
}

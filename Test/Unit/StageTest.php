<?php
declare(strict_types=1);

namespace Loki\AdminUrlRewrite\Test\Unit;

use Loki\AdminUrlRewrite\Model\Transfer\Stage;
use Magento\Framework\App\CacheInterface;
use Magento\Framework\Exception\LocalizedException;
use PHPUnit\Framework\TestCase;

class StageTest extends TestCase
{
    public function testStageUsesAnExpiringOpaqueToken(): void
    {
        $cache = $this->createMock(CacheInterface::class);
        $saved = '';
        $cache->expects(self::once())->method('save')->willReturnCallback(
            function ($data, $key, $tags, $lifetime) use (&$saved): bool {
                self::assertSame(72000, $lifetime);
                $saved = $data;
                return true;
            }
        );
        $stage = new Stage($cache);
        $token = $stage->save('csv', 12);
        self::assertMatchesRegularExpression('/^[a-f0-9]{64}$/', $token);
        $cache->method('load')->willReturn($saved);
        self::assertSame('csv', $stage->load($token, 12));
    }

    public function testStageDoesNotInflateMultibytePayloads(): void
    {
        $cache = $this->createMock(CacheInterface::class);
        $saved = '';
        $cache->method('save')->willReturnCallback(function ($data) use (&$saved): bool {
            $saved = $data;
            return true;
        });
        (new Stage($cache))->save('café/€', 12);
        self::assertStringContainsString('café/€', $saved);
    }

    public function testAnotherAdminCannotReadStage(): void
    {
        $cache = $this->createMock(CacheInterface::class);
        $cache->method('load')->willReturn(json_encode(['owner' => 12, 'expires' => time() + 100, 'csv' => 'csv']));
        $this->expectException(LocalizedException::class);
        (new Stage($cache))->load(str_repeat('a', 64), 13);
    }

    public function testExpiredStageIsRemovedAndRejected(): void
    {
        $cache = $this->createMock(CacheInterface::class);
        $cache->method('load')->willReturn(json_encode(['owner' => 12, 'expires' => time() - 1, 'csv' => 'csv']));
        $cache->expects(self::once())->method('remove');
        $this->expectException(LocalizedException::class);
        (new Stage($cache))->load(str_repeat('a', 64), 12);
    }

    public function testMalformedTokenNeverReachesStorage(): void
    {
        $cache = $this->createMock(CacheInterface::class);
        $cache->expects(self::never())->method('load');
        $this->expectException(LocalizedException::class);
        (new Stage($cache))->load('../../file', 12);
    }
}

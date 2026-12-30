<?php
declare(strict_types=1);

namespace Loki\AdminUrlRewrite\Model\Transfer;

use Magento\Framework\App\CacheInterface;
use Magento\Framework\Exception\LocalizedException;

class Stage
{
    public const LIFETIME = 72000;

    public function __construct(private readonly CacheInterface $cache)
    {
    }

    public function save(string $csv, int $owner): string
    {
        if ($owner < 1 || strlen($csv) > Csv::MAX_BYTES) {
            throw new LocalizedException(__('Cannot stage this import.'));
        }
        $token = bin2hex(random_bytes(32));
        $saved = $this->cache->save(
            json_encode(
                ['owner' => $owner, 'expires' => time() + self::LIFETIME, 'csv' => $csv],
                JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
            ),
            $this->key($token),
            [],
            self::LIFETIME
        );
        if (!$saved) {
            throw new LocalizedException(__('Could not store the preview. Please try again.'));
        }
        return $token;
    }

    public function load(string $token, int $owner): string
    {
        $key = $this->key($token);
        $data = json_decode((string)$this->cache->load($key), true);
        if (!is_array($data) || ($data['expires'] ?? 0) <= time()) {
            $this->cache->remove($key);
            throw new LocalizedException(__('The preview expired. Please upload the CSV again.'));
        }
        if ($owner < 1 || ($data['owner'] ?? 0) !== $owner || !is_string($data['csv'] ?? null)) {
            throw new LocalizedException(__('This preview does not belong to the current administrator.'));
        }
        return $data['csv'];
    }

    public function remove(string $token): void
    {
        $this->cache->remove($this->key($token));
    }

    private function key(string $token): string
    {
        if (strlen($token) !== 64 || !ctype_xdigit($token)) {
            throw new LocalizedException(__('Invalid preview token.'));
        }
        return 'loki_url_rewrite_import_' . $token;
    }
}

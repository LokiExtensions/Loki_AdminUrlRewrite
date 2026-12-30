<?php
declare(strict_types=1);

namespace Loki\AdminUrlRewrite\Test\Integration;

use Loki\AdminUrlRewrite\Model\Transfer\Stage;
use Magento\Framework\App\Request\Http as HttpRequest;
use Laminas\Stdlib\Parameters;

require_once __DIR__ . '/_files/is_uploaded_file.php';

class PreviewControllerTest extends AbstractTransferController
{
    protected $resource = 'Loki_AdminUrlRewrite::import';
    protected $uri = 'backend/loki_url_rewrite/transfer/preview';
    protected $httpMethod = HttpRequest::METHOD_POST;

    private string $upload = '';

    protected function setUp(): void
    {
        parent::setUp();
        $this->postWithFormKey([]);
    }

    protected function tearDown(): void
    {
        if ($this->upload !== '') {
            unlink($this->upload);
        }
        parent::tearDown();
    }

    public function testAcceptedPreviewStagesAllRowsButShowsOnlyTheFirstHundred(): void
    {
        $prefix = $this->uniquePath();
        $csv = $this->csv(array_map(fn (int $number): string => $prefix . '/' . $number, range(1, 105)));
        $this->uploadCsv($csv);
        $this->dispatch($this->uri);
        $body = $this->getResponse()->getBody();
        self::assertStringContainsString('Preview URL Rewrite Import', $body);
        self::assertStringNotContainsString('rewrite-import-errors', $body);
        self::assertStringContainsString('all 105 rows will be imported', $body);
        self::assertSame(100, substr_count($body, '<th scope="row">'));
        self::assertStringContainsString('Preview expires in 20 hours', $body);
        self::assertSame(1, preg_match('/name="token" value="([a-f0-9]{64})"/', $body, $matches));
        self::assertSame($csv, $this->_objectManager->get(Stage::class)->load($matches[1], $this->adminId()));
        self::assertSame(0, $this->countRewrites($prefix));
    }

    public function testRejectedPreviewHasDistinctTitleAndFocusedSummaryBeforeTheForm(): void
    {
        $prefix = $this->uniquePath();
        $this->uploadCsv($this->csv([$prefix . '/valid', '/' . $prefix . '/invalid']));
        $this->dispatch($this->uri);
        $body = $this->getResponse()->getBody();
        self::assertStringContainsString('Import Rejected: URL Rewrite Preview', $body);
        self::assertStringContainsString('tabindex="-1" autofocus', $body);
        self::assertStringContainsString('Import rejected: 1 records have errors', $body);
        self::assertStringContainsString('request_path must be', $body);
        self::assertLessThan(strpos($body, 'name="csv_file"'), strpos($body, 'data-role="rewrite-preview"'));
        self::assertStringNotContainsString('name="token"', $body);
        self::assertSame(1, substr_count($body, '<th scope="row">'));
    }

    public function testPreviewRejectsInvalidFormKey(): void
    {
        $this->uploadCsv($this->csv([$this->uniquePath()]));
        $this->getRequest()->setPostValue(['form_key' => 'invalid']);
        $this->dispatch($this->uri);
        $this->assertRejectedForFormKey();
    }

    private function uploadCsv(string $csv): void
    {
        $this->upload = (string)tempnam(sys_get_temp_dir(), 'loki');
        file_put_contents($this->upload, $csv);
        $this->getRequest()->setFiles(new Parameters([
            'csv_file' => [
                'name' => 'rewrites.csv', 'type' => 'text/csv', 'tmp_name' => $this->upload,
                'error' => UPLOAD_ERR_OK, 'size' => strlen($csv)
            ]
        ]));
    }
}

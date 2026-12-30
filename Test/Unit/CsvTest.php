<?php
declare(strict_types=1);

namespace Loki\AdminUrlRewrite\Test\Unit;

use Loki\AdminUrlRewrite\Model\Transfer\Csv;
use PHPUnit\Framework\TestCase;

class CsvTest extends TestCase
{
    public function testFormulaEscapingIsReversible(): void
    {
        $csv = new Csv();
        foreach (['=1+1', '+cmd', '-1', '@SUM(1)', "'literal", ' space', "\tcell", 'plain', ''] as $value) {
            $encoded = $csv->encode($value);
            self::assertSame($value, $csv->decode($encoded));
            if ($value !== '' && $value !== 'plain') {
                self::assertSame("'", $encoded[0]);
            }
        }
    }

    public function testParserPreservesQuotedCommasAndNewlines(): void
    {
        $csv = new Csv();
        $row = ['custom', '0', 'old', 'new', '301', '1', "line,\nnext", '0', ''];
        $result = $csv->parse($csv->line(Csv::FIELDS) . $csv->line($row));
        self::assertSame([], $result['errors']);
        self::assertSame("line,\nnext", $result['rows'][2]['description']);
    }

    public function testMalformedRecordIsReportedAtItsRecordNumber(): void
    {
        $csv = new Csv();
        $result = $csv->parse($csv->line(Csv::FIELDS) . "custom,0,old\n");
        self::assertArrayHasKey(2, $result['errors']);
        self::assertSame([], $result['rows']);
    }

    public function testRejectsUnknownHeader(): void
    {
        $result = (new Csv())->parse("url_rewrite_id,request_path\n1,old\n");
        self::assertArrayHasKey(1, $result['errors']);
    }

    public function testRejectsMoreThanTenThousandRecords(): void
    {
        $csv = new Csv();
        $result = $csv->parse(
            $csv->line(Csv::FIELDS)
            . str_repeat("custom,0,old,new,301,1,,0,\n", 10001)
        );
        self::assertArrayHasKey(10002, $result['errors']);
    }

    public function testAcceptsExactlyTenThousandRecordsWithUtf8Bom(): void
    {
        $csv = new Csv();
        $result = $csv->parse("\xEF\xBB\xBF" . $csv->line(Csv::FIELDS)
            . str_repeat("custom,0,old,new,301,1,,0,\n", 10000));
        self::assertSame([], $result['errors']);
        self::assertCount(10000, $result['rows']);
    }

    public function testRejectsUnclosedQuotesAndTextAfterClosingQuote(): void
    {
        $csv = new Csv();
        foreach (['"custom', '"custom"x,0,old,new,301,1,,0,'] as $record) {
            $result = $csv->parse($csv->line(Csv::FIELDS) . $record);
            self::assertArrayHasKey(2, $result['errors']);
        }
    }

    public function testRejectsInvalidUtf8AndOversizedUpload(): void
    {
        $csv = new Csv();
        foreach (["\xFF", str_repeat('a', Csv::MAX_BYTES + 1)] as $content) {
            self::assertNotEmpty($csv->parse($content)['errors']);
        }
    }
}

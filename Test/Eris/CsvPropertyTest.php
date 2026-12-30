<?php
declare(strict_types=1);

namespace Loki\AdminUrlRewrite\Test\Eris;

use Eris\Generator\StringGenerator;
use Eris\TestTrait;
use Loki\AdminUrlRewrite\Model\Transfer\Csv;
use PHPUnit\Framework\TestCase;

class CsvPropertyTest extends TestCase
{
    use TestTrait;

    public function testFormulaEscapingAlwaysRoundTrips(): void
    {
        $csv = new Csv();
        $this->forAll(new StringGenerator())->then(function (string $value) use ($csv): void {
            self::assertSame($value, $csv->decode($csv->encode($value)));
            $encoded = $csv->encode($value);
            if ($value !== '' && (str_contains("'=+-@ \t\r\n\v\f", $value[0]) || ord($value[0]) < 32)) {
                self::assertSame("'", $encoded[0]);
            }
        });
    }

    public function testCsvQuotedDescriptionsAlwaysRoundTrip(): void
    {
        $csv = new Csv();
        $this->forAll(new StringGenerator())->then(function (string $value) use ($csv): void {
            if (!mb_check_encoding($value, 'UTF-8')) {
                return;
            }
            $row = ['custom', '0', 'old', 'new', '301', '1', $value, '0', ''];
            $result = $csv->parse($csv->line(Csv::FIELDS) . $csv->line($row));
            self::assertSame([], $result['errors']);
            self::assertSame($value, $result['rows'][2]['description']);
        });
    }
}

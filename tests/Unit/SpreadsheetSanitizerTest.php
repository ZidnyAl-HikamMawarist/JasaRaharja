<?php

namespace Tests\Unit;

use App\Support\SpreadsheetSanitizer;
use PHPUnit\Framework\TestCase;

class SpreadsheetSanitizerTest extends TestCase
{
    public function test_neutralizes_formula_prefixes(): void
    {
        $this->assertSame("'=SUM(A1:A5)", SpreadsheetSanitizer::cell('=SUM(A1:A5)'));
        $this->assertSame("'+cmd|' /C calc'!A0", SpreadsheetSanitizer::cell("+cmd|' /C calc'!A0"));
        $this->assertSame("'-2+3", SpreadsheetSanitizer::cell('-2+3'));
        $this->assertSame("'@SUM(1+1)", SpreadsheetSanitizer::cell('@SUM(1+1)'));
        $this->assertSame("'\t=1+1", SpreadsheetSanitizer::cell("\t=1+1"));
        $this->assertSame("'\r=1+1", SpreadsheetSanitizer::cell("\r=1+1"));
    }

    public function test_preserves_safe_values_and_placeholder_dash(): void
    {
        $this->assertSame('', SpreadsheetSanitizer::cell(null));
        $this->assertSame('', SpreadsheetSanitizer::cell(''));
        $this->assertSame('-', SpreadsheetSanitizer::cell('-'));
        $this->assertSame('Laptop Dell Inspiron', SpreadsheetSanitizer::cell('Laptop Dell Inspiron'));
        $this->assertSame('12500000', SpreadsheetSanitizer::cell(12500000));
    }
}

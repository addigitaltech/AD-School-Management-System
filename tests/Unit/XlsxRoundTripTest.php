<?php

namespace Tests\Unit;

use App\Domain\Results\Services\XlsxReader;
use App\Domain\Results\Services\XlsxWriter;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use ZipArchive;

class XlsxRoundTripTest extends TestCase
{
    private array $temporaryFiles = [];

    protected function tearDown(): void
    {
        foreach ($this->temporaryFiles as $file) {
            @unlink($file);
        }
        parent::tearDown();
    }

    private function temporary(): string
    {
        $path = tempnam(sys_get_temp_dir(), 'xlsxtest');
        $this->temporaryFiles[] = $path;

        return $path;
    }

    #[Test]
    public function written_cells_read_back_exactly_and_formulas_stay_text(): void
    {
        $path = XlsxWriter::write('Scores', [
            [['Title & <More>', XlsxWriter::STYLE_TITLE]],
            ['Class', 'JSS 1 "A"', 12.5, 7, null, ''],
            [[null, XlsxWriter::STYLE_INPUT], [0, XlsxWriter::STYLE_INPUT], ['=SUM(A1:A2)', XlsxWriter::STYLE_BOX]],
        ], [1 => 10], [['range' => 'A3:B3', 'type' => 'decimal', 'max' => 10, 'message' => 'Enter 0 to 10.']], 1);
        $this->temporaryFiles[] = $path;

        $grid = XlsxReader::read($path);

        $this->assertSame('Title & <More>', $grid[1][1]);
        $this->assertSame('JSS 1 "A"', $grid[2][2]);
        $this->assertSame('12.5', $grid[2][3]);
        $this->assertSame('7', $grid[2][4]);
        $this->assertArrayNotHasKey(5, $grid[2]);
        $this->assertSame('0', $grid[3][2]);
        $this->assertSame('=SUM(A1:A2)', $grid[3][3]);
    }

    #[Test]
    public function a_file_that_is_not_a_workbook_is_rejected(): void
    {
        $path = $this->temporary();
        file_put_contents($path, 'this is not a zip file');

        $this->expectException(InvalidArgumentException::class);
        XlsxReader::read($path);
    }

    #[Test]
    public function macro_enabled_workbooks_are_rejected(): void
    {
        $path = $this->temporary();
        $zip = new ZipArchive();
        $zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE);
        $zip->addFromString('xl/vbaProject.bin', 'binary');
        $zip->addFromString('xl/workbook.xml', '<workbook/>');
        $zip->close();

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Macro-enabled');
        XlsxReader::read($path);
    }

    #[Test]
    public function xml_with_a_doctype_is_rejected(): void
    {
        $path = $this->temporary();
        $zip = new ZipArchive();
        $zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE);
        $zip->addFromString('xl/workbook.xml', '<!DOCTYPE x [<!ENTITY a "b">]><workbook/>');
        $zip->addFromString('xl/_rels/workbook.xml.rels', '<Relationships/>');
        $zip->close();

        $this->expectException(InvalidArgumentException::class);
        XlsxReader::read($path);
    }
}

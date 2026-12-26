<?php
declare(strict_types=1);

namespace App\Support;

use RuntimeException;
use ZipArchive;

/**
 * Penulis fail Excel (.xlsx) yang ringkas: beberapa helaian dengan baris tajuk, teks, nombor, peratus dan tarikh.
 * Ditulis sendiri supaya hosting tidak perlu memuat pakej PhpSpreadsheet yang besar.
 * Teks sentiasa ditulis sebagai teks (inlineStr), jadi kandungan yang bermula dengan "=" tidak menjadi formula.
 */
final class Xlsx
{
    private const NS = 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';
    private const REL = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';
    private const HEAD = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>' . "\n";

    /** @var array<int,array{string,string}> nama helaian dan XML */
    private array $sheets = [];

    /** Nilai peratus (0-100) dan tarikh (Y-m-d) untuk sel. */
    public static function pct(?int $v): ?array
    {
        return $v === null ? null : ['n', $v / 100, 2];
    }

    public static function date(string $d): array
    {
        return ['n', (int) round((strtotime("$d UTC") - strtotime('1899-12-30 UTC')) / 86400), 3];
    }

    /** @param array<int,string> $head @param array<int,array> $rows @param array<int,int> $widths lebar lajur dalam aksara */
    public function sheet(string $name, array $head, array $rows, array $widths): self
    {
        $cols = '';
        foreach ($widths as $i => $w) {
            $cols .= sprintf('<col min="%d" max="%d" width="%d" customWidth="1"/>', $i + 1, $i + 1, $w);
        }
        $xml = '';
        foreach (array_merge([$head], $rows) as $r => $row) {
            $xml .= '<row r="' . ($r + 1) . '">';
            foreach (array_values($row) as $c => $v) {
                $xml .= self::cell(chr(65 + $c) . ($r + 1), $v, $r === 0);
            }
            $xml .= '</row>';
        }
        $this->sheets[] = [mb_substr(preg_replace('#[\\\\/?*\[\]:]#u', ' ', $name), 0, 31), self::HEAD . '<worksheet xmlns="' . self::NS . '">'
            . '<sheetViews><sheetView workbookViewId="0"' . ($this->sheets ? '' : ' tabSelected="1"') . '><pane ySplit="1" topLeftCell="A2" activePane="bottomLeft" state="frozen"/></sheetView></sheetViews>'
            . "<cols>$cols</cols><sheetData>$xml</sheetData></worksheet>"];
        return $this;
    }

    private static function cell(string $ref, mixed $v, bool $head): string
    {
        if ($v === null || $v === '') {
            return '';
        }
        if (is_int($v) || is_float($v)) {
            $v = ['n', $v, 0];
        }
        if (is_array($v)) {
            return sprintf('<c r="%s" s="%d"><v>%s</v></c>', $ref, $v[2], json_encode($v[1]));
        }
        return sprintf('<c r="%s" s="%d" t="inlineStr"><is><t xml:space="preserve">%s</t></is></c>', $ref, $head ? 1 : 0, self::esc((string) $v));
    }

    private static function esc(string $s): string
    {
        return htmlspecialchars(preg_replace('/[^\x{9}\x{A}\x{D}\x{20}-\x{D7FF}\x{E000}-\x{FFFD}\x{10000}-\x{10FFFF}]/u', '', $s) ?? '', ENT_XML1 | ENT_QUOTES);
    }

    public function output(): string
    {
        if (!class_exists(ZipArchive::class)) {
            throw new RuntimeException('Pelayan ini tiada sambungan PHP zip, yang diperlukan untuk fail Excel.');
        }
        $types = $list = $rels = '';
        $zip = new ZipArchive();
        $tmp = tempnam(sys_get_temp_dir(), 'ghiras');
        $zip->open($tmp, ZipArchive::OVERWRITE);
        foreach ($this->sheets as $i => [$name, $xml]) {
            $n = $i + 1;
            $zip->addFromString("xl/worksheets/sheet$n.xml", $xml);
            $types .= "<Override PartName=\"/xl/worksheets/sheet$n.xml\" ContentType=\"application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml\"/>";
            $list .= '<sheet name="' . self::esc($name) . "\" sheetId=\"$n\" r:id=\"rId$n\"/>";
            $rels .= "<Relationship Id=\"rId$n\" Type=\"" . self::REL . "/worksheet\" Target=\"worksheets/sheet$n.xml\"/>";
        }
        $s = count($this->sheets) + 1;
        $zip->addFromString('[Content_Types].xml', self::HEAD . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/>'
            . '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
            . '<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>' . $types . '</Types>');
        $zip->addFromString('_rels/.rels', self::HEAD . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="' . self::REL . '/officeDocument" Target="xl/workbook.xml"/></Relationships>');
        $zip->addFromString('xl/workbook.xml', self::HEAD . '<workbook xmlns="' . self::NS . '" xmlns:r="' . self::REL . "\"><sheets>$list</sheets></workbook>");
        $zip->addFromString('xl/_rels/workbook.xml.rels', self::HEAD . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">' . $rels
            . "<Relationship Id=\"rId$s\" Type=\"" . self::REL . '/styles" Target="styles.xml"/></Relationships>');
        // Gaya: 0 biasa, 1 tajuk, 2 peratus, 3 tarikh
        $zip->addFromString('xl/styles.xml', self::HEAD . '<styleSheet xmlns="' . self::NS . '"><numFmts count="1"><numFmt numFmtId="164" formatCode="dd/mm/yyyy"/></numFmts>'
            . '<fonts count="2"><font><sz val="11"/><name val="Calibri"/></font><font><b/><color rgb="FFFFFFFF"/><sz val="11"/><name val="Calibri"/></font></fonts>'
            . '<fills count="3"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill><fill><patternFill patternType="solid"><fgColor rgb="FF047857"/></patternFill></fill></fills>'
            . '<borders count="1"><border><left/><right/><top/><bottom/><diagonal/></border></borders><cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
            . '<cellXfs count="4"><xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/><xf numFmtId="0" fontId="1" fillId="2" borderId="0" xfId="0" applyFont="1" applyFill="1"/>'
            . '<xf numFmtId="9" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1"/><xf numFmtId="164" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1"/></cellXfs><cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles></styleSheet>');
        $zip->close();
        $bin = (string) file_get_contents($tmp);
        @unlink($tmp);
        return $bin;
    }
}

<?php

namespace App\Support;

use RuntimeException;

/**
 * Generador mínimo de archivos Excel (.xlsx) sin librerías externas.
 * Un .xlsx es un ZIP con archivos XML: aquí se arman a mano.
 * Soporta varias hojas, encabezado en negrita con fondo, columnas de pesos ($ 1.234.567),
 * anchos de columna y encabezado fijo al desplazarse.
 *
 * Uso:
 *   $x = new ExcelSimple();
 *   $x->hoja('Cierres', [['Fecha', 'texto'], ['Contado', 'pesos']], $filas);
 *   return $x->descargar('cierres.xlsx');
 *
 * Tipos de columna: 'texto', 'numero', 'pesos', 'fecha' (texto ya formateado).
 * Si el servidor no tiene la extensión zip de PHP, descarga un CSV de la primera hoja.
 */
class ExcelSimple
{
    private array $hojas = [];

    /**
     * @param string $nombre   Nombre de la hoja (máx. 31 caracteres)
     * @param array  $columnas [[titulo, tipo], ...]
     * @param iterable $filas  Cada fila es un arreglo en el mismo orden de las columnas
     */
    public function hoja(string $nombre, array $columnas, iterable $filas): self
    {
        $nombre = mb_substr(preg_replace('/[\[\]\*\?\/\\\\:]/u', ' ', $nombre), 0, 31);
        $lista = [];
        foreach ($filas as $f) {
            $lista[] = array_values((array) $f);
        }
        $this->hojas[] = ['nombre' => $nombre, 'columnas' => $columnas, 'filas' => $lista];

        return $this;
    }

    public function descargar(string $archivo)
    {
        if (empty($this->hojas)) {
            throw new RuntimeException('No hay hojas para exportar.');
        }

        if (!class_exists(\ZipArchive::class)) {
            return $this->descargarCsv(preg_replace('/\.xlsx$/i', '.csv', $archivo));
        }

        $ruta = tempnam(sys_get_temp_dir(), 'xlsx');
        $this->guardar($ruta);

        return response()->download($ruta, $archivo, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ])->deleteFileAfterSend(true);
    }

    public function guardar(string $ruta): void
    {
        $zip = new \ZipArchive();
        if ($zip->open($ruta, \ZipArchive::CREATE | \ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('No se pudo crear el archivo de Excel.');
        }

        $n = count($this->hojas);
        $zip->addFromString('[Content_Types].xml', $this->contentTypes($n));
        $zip->addFromString('_rels/.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
            . '</Relationships>');
        $zip->addFromString('xl/workbook.xml', $this->workbook());
        $zip->addFromString('xl/_rels/workbook.xml.rels', $this->workbookRels($n));
        $zip->addFromString('xl/styles.xml', $this->estilos());

        foreach ($this->hojas as $i => $h) {
            $zip->addFromString('xl/worksheets/sheet' . ($i + 1) . '.xml', $this->hojaXml($h));
        }

        $zip->close();
    }

    // ---------------------------------------------------------------

    private function hojaXml(array $h): string
    {
        $cols = $h['columnas'];

        // Ancho de cada columna según el texto más largo (entre 10 y 50)
        $anchos = [];
        foreach ($cols as $c => [$titulo, $tipo]) {
            $max = mb_strlen($titulo);
            foreach ($h['filas'] as $f) {
                $v = $f[$c] ?? '';
                $largo = $tipo === 'pesos' ? mb_strlen(number_format((float) $v)) + 3 : mb_strlen((string) $v);
                $max = max($max, $largo);
            }
            $anchos[] = min(50, max(10, $max + 2));
        }

        $xml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            . '<sheetViews><sheetView workbookViewId="0"><pane ySplit="1" topLeftCell="A2" activePane="bottomLeft" state="frozen"/></sheetView></sheetViews>'
            . '<cols>';
        foreach ($anchos as $i => $w) {
            $xml .= '<col min="' . ($i + 1) . '" max="' . ($i + 1) . '" width="' . $w . '" customWidth="1"/>';
        }
        $xml .= '</cols><sheetData>';

        // Encabezado (estilo 1: negrita con fondo verde)
        $xml .= '<row r="1">';
        foreach ($cols as $c => [$titulo]) {
            $xml .= $this->celdaTexto($c, 1, $titulo, 1);
        }
        $xml .= '</row>';

        foreach ($h['filas'] as $i => $f) {
            $r = $i + 2;
            $xml .= '<row r="' . $r . '">';
            foreach ($cols as $c => [, $tipo]) {
                $v = $f[$c] ?? null;
                if ($v === null || $v === '') {
                    continue;
                }
                if ($tipo === 'pesos' || $tipo === 'numero') {
                    $estilo = $tipo === 'pesos' ? 2 : 3;
                    $xml .= '<c r="' . $this->ref($c, $r) . '" s="' . $estilo . '"><v>' . (0 + $v) . '</v></c>';
                } else {
                    $xml .= $this->celdaTexto($c, $r, (string) $v, 0);
                }
            }
            $xml .= '</row>';
        }

        $ultima = $this->ref(count($cols) - 1, max(1, count($h['filas']) + 1));

        return $xml . '</sheetData><autoFilter ref="A1:' . $ultima . '"/></worksheet>';
    }

    private function celdaTexto(int $c, int $r, string $v, int $estilo): string
    {
        // Evita que Excel ejecute fórmulas si un texto empieza con = + - @ (inyección de fórmulas)
        if ($v !== '' && in_array($v[0], ['=', '+', '-', '@'], true)) {
            $v = "'" . $v;
        }
        $v = htmlspecialchars($v, ENT_XML1 | ENT_QUOTES, 'UTF-8');

        return '<c r="' . $this->ref($c, $r) . '" t="inlineStr"' . ($estilo ? ' s="' . $estilo . '"' : '')
            . '><is><t xml:space="preserve">' . $v . '</t></is></c>';
    }

    // 0,1 -> A1 ; 27,5 -> AB5
    private function ref(int $c, int $r): string
    {
        $letras = '';
        for ($c++; $c > 0; $c = intdiv($c - 1, 26)) {
            $letras = chr(65 + ($c - 1) % 26) . $letras;
        }

        return $letras . $r;
    }

    private function estilos(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            . '<numFmts count="2"><numFmt numFmtId="164" formatCode="&quot;$&quot; #,##0"/><numFmt numFmtId="165" formatCode="#,##0"/></numFmts>'
            . '<fonts count="2"><font><sz val="11"/><name val="Calibri"/></font>'
            . '<font><b/><sz val="11"/><color rgb="FFFFFFFF"/><name val="Calibri"/></font></fonts>'
            . '<fills count="3"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill>'
            . '<fill><patternFill patternType="solid"><fgColor rgb="FF145A32"/><bgColor indexed="64"/></patternFill></fill></fills>'
            . '<borders count="1"><border><left/><right/><top/><bottom/><diagonal/></border></borders>'
            . '<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
            . '<cellXfs count="4">'
            . '<xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>'
            . '<xf numFmtId="0" fontId="1" fillId="2" borderId="0" xfId="0" applyFont="1" applyFill="1"/>'
            . '<xf numFmtId="164" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1"/>'
            . '<xf numFmtId="165" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1"/>'
            . '</cellXfs>'
            . '<cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles>'
            . '</styleSheet>';
    }

    private function workbook(): string
    {
        $xml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" '
            . 'xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets>';
        foreach ($this->hojas as $i => $h) {
            $xml .= '<sheet name="' . htmlspecialchars($h['nombre'], ENT_XML1 | ENT_QUOTES, 'UTF-8')
                . '" sheetId="' . ($i + 1) . '" r:id="rId' . ($i + 1) . '"/>';
        }
        $xml .= '</sheets><definedNames>';
        foreach ($this->hojas as $i => $h) {
            $ultima = $this->ref(count($h['columnas']) - 1, max(1, count($h['filas']) + 1));
            $xml .= '<definedName name="_xlnm._FilterDatabase" localSheetId="' . $i . '" hidden="1">\''
                . htmlspecialchars(str_replace("'", "''", $h['nombre']), ENT_XML1, 'UTF-8') . '\'!$A$1:$'
                . preg_replace('/(\d+)$/', '\$$1', $ultima) . '</definedName>';
        }

        return $xml . '</definedNames></workbook>';
    }

    private function workbookRels(int $n): string
    {
        $xml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">';
        for ($i = 1; $i <= $n; $i++) {
            $xml .= '<Relationship Id="rId' . $i . '" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet' . $i . '.xml"/>';
        }

        return $xml . '<Relationship Id="rId' . ($n + 1) . '" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/></Relationships>';
    }

    private function contentTypes(int $n): string
    {
        $xml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            . '<Default Extension="xml" ContentType="application/xml"/>'
            . '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
            . '<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>';
        for ($i = 1; $i <= $n; $i++) {
            $xml .= '<Override PartName="/xl/worksheets/sheet' . $i . '.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>';
        }

        return $xml . '</Types>';
    }

    // Plan B sin extensión zip: CSV con ; (Excel en Colombia lo abre bien) y BOM para tildes
    private function descargarCsv(string $archivo)
    {
        $h = $this->hojas[0];

        return response()->streamDownload(function () use ($h) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, array_column($h['columnas'], 0), ';');
            foreach ($h['filas'] as $f) {
                fputcsv($out, array_map(fn ($v) => is_string($v) && $v !== '' && in_array($v[0], ['=', '+', '-', '@'], true) ? "'" . $v : $v, $f), ';');
            }
            fclose($out);
        }, $archivo, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}

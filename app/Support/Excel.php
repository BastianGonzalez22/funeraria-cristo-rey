<?php

namespace App\Support;

use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Genera planillas .xlsx sin dependencias externas (solo la extensión zip de PHP).
 *
 * - Título del reporte y fecha de generación en las primeras filas.
 * - Encabezados en negrita con fondo de color, filtro y paneles inmovilizados.
 * - Ancho de columnas calculado según el contenido (adiós a los "#####").
 * - Fechas como fechas reales de Excel (dd/mm/aaaa) y montos con formato $ 1.234.
 */
class Excel
{
    // Índices de estilo (cellXfs en styles.xml)
    private const S_TEXTO = 0, S_TITULO = 1, S_SUB = 2, S_SECCION = 3, S_ENCAB = 4,
        S_FECHA = 5, S_FECHAHORA = 6, S_MONEDA = 7, S_ENTERO = 8, S_TOTAL = 9, S_TOTALMONEDA = 10;

    private const COLUMNAS_MONEDA = ['monto', 'total', 'abonado', 'saldo', 'precio', 'costo', 'neto', 'iva', 'pagado', 'comprado', 'valor', 'cuota', 'exento'];

    private array $filas = [];      // [ [celdas], estiloFila ]
    private array $anchos = [];
    private array $moneda = [];     // columnas con formato moneda de la tabla actual
    private ?int $filaEncabezado = null;
    private int $tablas = 0;
    private int $columnasEncabezado = 0;
    private string $ultimo = 'inicio';

    public function __construct(private string $titulo, ?string $subtitulo = null)
    {
        $this->filas[] = [[$titulo], 'titulo'];
        $this->filas[] = [[trim(($subtitulo ? $subtitulo.' · ' : '').'Generado el '.now()->format('d/m/Y H:i'))], 'sub'];
        $this->filas[] = [[], 'vacia'];
    }

    public function seccion(string $texto): static
    {
        $this->filas[] = [[$texto], 'seccion'];
        $this->ultimo = 'seccion';

        return $this;
    }

    public function encabezado(array $celdas): static
    {
        $this->moneda = [];
        foreach (array_values($celdas) as $i => $c) {
            $c = mb_strtolower((string) $c);
            foreach (self::COLUMNAS_MONEDA as $m) {
                if (str_contains($c, $m) && ! str_contains($c, 'n°') && ! str_contains($c, 'contratos')) {
                    $this->moneda[$i] = true;
                }
            }
        }
        $this->filas[] = [array_values($celdas), 'encabezado'];
        $this->tablas++;
        $this->filaEncabezado = count($this->filas);
        $this->columnasEncabezado = max($this->columnasEncabezado, count($celdas));
        $this->ultimo = 'encabezado';

        return $this;
    }

    public function fila(array $celdas): static
    {
        $this->filas[] = [array_values($celdas), 'dato', $this->moneda];
        $this->ultimo = 'dato';

        return $this;
    }

    public function total(array $celdas): static
    {
        $this->filas[] = [array_values($celdas), 'total', $this->moneda];
        $this->ultimo = 'total';

        return $this;
    }

    public function vacia(): static
    {
        $this->filas[] = [[], 'vacia'];
        $this->ultimo = 'vacia';

        return $this;
    }

    /**
     * Agrega una fila clasificándola sola (para reportes por secciones):
     * vacía → separación; una sola celda → título de sección; la fila siguiente a una sección → encabezado;
     * una fila cuya 1.ª o 2.ª celda dice TOTAL → total; el resto → datos.
     */
    public function agregar(array $celdas): static
    {
        $celdas = array_values($celdas);
        if (! array_filter($celdas, fn ($c) => $c !== null && $c !== '')) {
            return $this->vacia();
        }
        if (count($celdas) === 1) {
            return $this->seccion((string) $celdas[0]);
        }
        if (in_array($this->ultimo, ['seccion', 'inicio'], true)) {
            return $this->encabezado($celdas);
        }
        if (in_array('TOTAL', array_slice($celdas, 0, 2), true)) {
            return $this->total($celdas);
        }

        return $this->fila($celdas);
    }

    public function descargar(string $nombre): BinaryFileResponse
    {
        $ruta = tempnam(sys_get_temp_dir(), 'xlsx');
        $this->guardar($ruta);

        return response()->download($ruta, $nombre, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ])->deleteFileAfterSend(true);
    }

    public static function disponible(): bool
    {
        return class_exists(\ZipArchive::class);
    }

    // ------------------------------------------------------------------ internos

    public function guardar(string $ruta): void
    {
        $zip = new \ZipArchive();
        $zip->open($ruta, \ZipArchive::CREATE | \ZipArchive::OVERWRITE);
        $zip->addFromString('[Content_Types].xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            .'<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            .'<Default Extension="xml" ContentType="application/xml"/>'
            .'<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
            .'<Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>'
            .'<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'
            .'<Override PartName="/docProps/core.xml" ContentType="application/vnd.openxmlformats-package.core-properties+xml"/>'
            .'</Types>');
        $zip->addFromString('_rels/.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            .'<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
            .'<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/package/2006/relationships/metadata/core-properties" Target="docProps/core.xml"/>'
            .'</Relationships>');
        $zip->addFromString('docProps/core.xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<cp:coreProperties xmlns:cp="http://schemas.openxmlformats.org/package/2006/metadata/core-properties" xmlns:dc="http://purl.org/dc/elements/1.1/" xmlns:dcterms="http://purl.org/dc/terms/" xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance">'
            .'<dc:title>'.$this->x($this->titulo).'</dc:title><dc:creator>Funeraria Cristo Rey</dc:creator>'
            .'<dcterms:created xsi:type="dcterms:W3CDTF">'.now()->utc()->format('Y-m-d\TH:i:s\Z').'</dcterms:created>'
            .'</cp:coreProperties>');
        $hoja = mb_substr(preg_replace('/[\\\\\/\?\*\[\]:]/', '', $this->titulo), 0, 31) ?: 'Reporte';
        $zip->addFromString('xl/workbook.xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            .'<sheets><sheet name="'.$this->x($hoja).'" sheetId="1" r:id="rId1"/></sheets>'
            .($this->tablas === 1 ? '<definedNames><definedName name="_xlnm._FilterDatabase" localSheetId="0" hidden="1">'.$this->x("'".str_replace("'", "''", $hoja)."'").'!'.$this->rangoFiltro(true).'</definedName></definedNames>' : '')
            .'</workbook>');
        $zip->addFromString('xl/_rels/workbook.xml.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            .'<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>'
            .'<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>'
            .'</Relationships>');
        $zip->addFromString('xl/styles.xml', $this->estilos());
        $zip->addFromString('xl/worksheets/sheet1.xml', $this->hoja());
        $zip->close();
    }

    private function hoja(): string
    {
        $xml = '';
        $this->anchos = [];
        foreach ($this->filas as $n => $f) {
            [$celdas, $tipo] = $f;
            $moneda = $f[2] ?? [];
            $r = $n + 1;
            $alto = match ($tipo) { 'titulo' => ' ht="26" customHeight="1"', 'encabezado' => ' ht="30" customHeight="1"', 'seccion' => ' ht="20" customHeight="1"', default => '' };
            $xml .= '<row r="'.$r.'"'.$alto.'>';
            foreach ($celdas as $i => $v) {
                $ref = $this->col($i).$r;
                $xml .= $this->celda($ref, $v, $tipo, isset($moneda[$i]), $i);
            }
            $xml .= '</row>';
        }

        $cols = '';
        $nCols = max($this->columnasEncabezado, 1);
        for ($i = 0; $i < $nCols; $i++) {
            $w = min(max(($this->anchos[$i] ?? 8) + 3, 10), 55);
            $cols .= '<col min="'.($i + 1).'" max="'.($i + 1).'" width="'.$w.'" customWidth="1"/>';
        }

        $vista = '<sheetViews><sheetView workbookViewId="0" showGridLines="0">'
            .($this->tablas === 1 && $this->filaEncabezado
                ? '<pane ySplit="'.$this->filaEncabezado.'" topLeftCell="A'.($this->filaEncabezado + 1).'" activePane="bottomLeft" state="frozen"/>'
                : '')
            .'</sheetView></sheetViews>';
        $ultimaCol = $this->col($nCols - 1);
        $merges = '<mergeCells count="2"><mergeCell ref="A1:'.$ultimaCol.'1"/><mergeCell ref="A2:'.$ultimaCol.'2"/></mergeCells>';
        $filtro = $this->tablas === 1 ? '<autoFilter ref="'.$this->rangoFiltro(false).'"/>' : '';

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            .$vista.'<sheetFormatPr defaultRowHeight="16"/><cols>'.$cols.'</cols><sheetData>'.$xml.'</sheetData>'
            .$filtro.($nCols > 1 ? $merges : '')
            .'<pageMargins left="0.5" right="0.5" top="0.6" bottom="0.6" header="0.3" footer="0.3"/>'
            .'<pageSetup orientation="landscape" fitToWidth="1" fitToHeight="0"/>'
            .'</worksheet>';
    }

    private function celda(string $ref, mixed $v, string $tipo, bool $esMoneda, int $i): string
    {
        if ($v === null || $v === '') {
            return in_array($tipo, ['encabezado', 'total'], true)
                ? '<c r="'.$ref.'" s="'.($tipo === 'total' ? self::S_TOTAL : self::S_ENCAB).'"/>' : '';
        }
        $medir = fn (int $largo) => in_array($tipo, ['titulo', 'sub', 'seccion'], true) ? null : ($this->anchos[$i] = max($this->anchos[$i] ?? 0, $largo));

        $estiloTexto = match ($tipo) {
            'titulo' => self::S_TITULO, 'sub' => self::S_SUB, 'seccion' => self::S_SECCION,
            'encabezado' => self::S_ENCAB, 'total' => self::S_TOTAL, default => self::S_TEXTO,
        };

        if ($tipo === 'dato' || $tipo === 'total') {
            // Fecha (dd/mm/aaaa) o fecha y hora (dd/mm/aaaa hh:mm) → fecha real de Excel
            if (is_string($v) && preg_match('#^(\d{2})/(\d{2})/(\d{4})(?: (\d{2}):(\d{2}))?$#', $v, $m)) {
                if (! checkdate((int) $m[2], (int) $m[1], (int) $m[3])) {
                    goto texto;
                }
                $dias = (new \DateTimeImmutable('1899-12-30', new \DateTimeZone('UTC')))
                    ->diff(new \DateTimeImmutable(sprintf('%04d-%02d-%02d', $m[3], $m[2], $m[1]), new \DateTimeZone('UTC')))->days;
                $serial = $dias + (isset($m[4]) ? ((int) $m[4] * 60 + (int) $m[5]) / 1440 : 0);
                $medir(isset($m[4]) ? 16 : 10);

                return '<c r="'.$ref.'" s="'.(isset($m[4]) ? self::S_FECHAHORA : self::S_FECHA).'"><v>'.$serial.'</v></c>';
            }
            if (is_int($v) || is_float($v) || (is_string($v) && $esMoneda && is_numeric($v))) {
                $num = $v + 0;
                $s = $esMoneda ? ($tipo === 'total' ? self::S_TOTALMONEDA : self::S_MONEDA) : ($tipo === 'total' ? self::S_TOTAL : self::S_ENTERO);
                $medir(mb_strlen(number_format($num, 0, ',', '.')) + ($esMoneda ? 2 : 0));

                return '<c r="'.$ref.'" s="'.$s.'"><v>'.$num.'</v></c>';
            }
        }
        texto:
        $texto = (string) $v;
        $medir($tipo === 'encabezado' ? min(mb_strlen($texto), 22) : mb_strlen($texto));

        return '<c r="'.$ref.'" s="'.$estiloTexto.'" t="inlineStr"><is><t xml:space="preserve">'.$this->x($texto).'</t></is></c>';
    }

    private function estilos(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            .'<numFmts count="3">'
            .'<numFmt numFmtId="164" formatCode="dd/mm/yyyy"/>'
            .'<numFmt numFmtId="165" formatCode="dd/mm/yyyy hh:mm"/>'
            .'<numFmt numFmtId="166" formatCode="&quot;$&quot;\ #,##0"/>'
            .'</numFmts>'
            .'<fonts count="5">'
            .'<font><sz val="11"/><color rgb="FF2A2420"/><name val="Calibri"/><family val="2"/></font>'
            .'<font><b/><sz val="16"/><color rgb="FF1F1B18"/><name val="Calibri"/><family val="2"/></font>'
            .'<font><i/><sz val="10"/><color rgb="FF857B71"/><name val="Calibri"/><family val="2"/></font>'
            .'<font><b/><sz val="12"/><color rgb="FF8A6D4B"/><name val="Calibri"/><family val="2"/></font>'
            .'<font><b/><sz val="11"/><color rgb="FFFFFFFF"/><name val="Calibri"/><family val="2"/></font>'
            .'</fonts>'
            .'<fills count="4"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill>'
            .'<fill><patternFill patternType="solid"><fgColor rgb="FF1F1B18"/><bgColor indexed="64"/></patternFill></fill>'
            .'<fill><patternFill patternType="solid"><fgColor rgb="FFF3ECE2"/><bgColor indexed="64"/></patternFill></fill>'
            .'</fills>'
            .'<borders count="3"><border><left/><right/><top/><bottom/><diagonal/></border>'
            .'<border><left/><right/><top/><bottom style="thin"><color rgb="FFE7E1D8"/></bottom><diagonal/></border>'
            .'<border><left/><right/><top style="medium"><color rgb="FF8A6D4B"/></top><bottom/><diagonal/></border>'
            .'</borders>'
            .'<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
            .'<cellXfs count="11">'
            .'<xf numFmtId="0" fontId="0" fillId="0" borderId="1" applyBorder="1"><alignment vertical="center"/></xf>'                                   // 0 texto
            .'<xf numFmtId="0" fontId="1" fillId="0" borderId="0" applyFont="1"><alignment vertical="center"/></xf>'                                   // 1 título
            .'<xf numFmtId="0" fontId="2" fillId="0" borderId="0" applyFont="1"/>'                                                                    // 2 subtítulo
            .'<xf numFmtId="0" fontId="3" fillId="0" borderId="0" applyFont="1"><alignment vertical="bottom"/></xf>'                                   // 3 sección
            .'<xf numFmtId="0" fontId="4" fillId="2" borderId="0" applyFont="1" applyFill="1" applyAlignment="1"><alignment vertical="center" wrapText="1"/></xf>' // 4 encabezado
            .'<xf numFmtId="164" fontId="0" fillId="0" borderId="1" applyNumberFormat="1" applyBorder="1" applyAlignment="1"><alignment horizontal="center" vertical="center"/></xf>' // 5 fecha
            .'<xf numFmtId="165" fontId="0" fillId="0" borderId="1" applyNumberFormat="1" applyBorder="1" applyAlignment="1"><alignment horizontal="center" vertical="center"/></xf>' // 6 fecha y hora
            .'<xf numFmtId="166" fontId="0" fillId="0" borderId="1" applyNumberFormat="1" applyBorder="1"><alignment vertical="center"/></xf>'         // 7 moneda
            .'<xf numFmtId="3" fontId="0" fillId="0" borderId="1" applyNumberFormat="1" applyBorder="1" applyAlignment="1"><alignment horizontal="center" vertical="center"/></xf>' // 8 entero
            .'<xf numFmtId="0" fontId="3" fillId="3" borderId="2" applyFont="1" applyFill="1" applyBorder="1"/>'                                     // 9 total
            .'<xf numFmtId="166" fontId="3" fillId="3" borderId="2" applyNumberFormat="1" applyFont="1" applyFill="1" applyBorder="1"/>'             // 10 total moneda
            .'</cellXfs>'
            .'<cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles>'
            .'</styleSheet>';
    }

    private function rangoFiltro(bool $absoluto): string
    {
        $ini = $this->filaEncabezado ?? 4;
        $fin = max(count($this->filas), $ini);
        $ultima = $this->col(max($this->columnasEncabezado, 1) - 1);

        return $absoluto ? '$A$'.$ini.':$'.$ultima.'$'.$fin : 'A'.$ini.':'.$ultima.$fin;
    }

    private function col(int $i): string
    {
        $s = '';
        for ($i++; $i > 0; $i = intdiv($i - 1, 26)) {
            $s = chr(65 + ($i - 1) % 26).$s;
        }

        return $s;
    }

    private function x(string $s): string
    {
        // quita caracteres de control no válidos en XML
        $s = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/u', '', $s) ?? '';

        return htmlspecialchars($s, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }
}

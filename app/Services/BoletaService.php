<?php

namespace App\Services;

use App\Models\Abono;
use App\Models\Ajuste;
use App\Models\Boleta;
use DOMDocument;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Boleta electrónica de cada pago, con el formato del SII (DTE 39 afecta o 41 exenta).
 *
 * SIMULACIÓN: un envío real al SII requiere el certificado digital de la empresa,
 * los folios autorizados (CAF) y la firma del timbre (TED). Aquí se generan el folio
 * correlativo, los montos, el XML con la estructura del DTE y un timbre de prueba,
 * y el "envío" devuelve un track id simulado. Para pasar a producción se reemplaza
 * enviarAlSii() por la API de un proveedor de facturación electrónica.
 */
class BoletaService
{
    public const IVA = 0.19;

    /** Último error al emitir (para mostrarlo en pantalla). */
    public ?string $ultimoError = null;

    public static function activa(): bool
    {
        return Ajuste::valor('sii_activo', '1') === '1';
    }

    /** Datos del emisor configurados en Configuración → Boleta electrónica. */
    public static function emisor(): array
    {
        return [
            'rut' => Ajuste::valor('sii_rut') ?: config('funeraria.cuenta_bancaria.rut'),
            'razon_social' => Ajuste::valor('sii_razon_social') ?: config('funeraria.nombre'),
            'giro' => Ajuste::valor('sii_giro') ?: 'Servicios funerarios',
            'direccion' => Ajuste::valor('sii_direccion') ?: config('funeraria.direccion'),
            'comuna' => Ajuste::valor('sii_comuna') ?: 'Temuco',
            'acteco' => Ajuste::valor('sii_acteco') ?: '960310',
            'resolucion' => Ajuste::valor('sii_resolucion') ?: '0 de 2026',
            'oficina' => Ajuste::valor('sii_oficina') ?: 'Temuco',
            'tipo' => Ajuste::valor('sii_tipo') === 'exenta' ? 'exenta' : 'afecta',
        ];
    }

    /** Emite la boleta de un abono registrado (si no la tiene). Nunca impide registrar el pago. */
    public function emitirPara(Abono $abono): ?Boleta
    {
        if ($abono->estado !== 'registrado' || ! self::activa()) {
            return null;
        }
        try {
            return DB::transaction(function () use ($abono) {
                if ($existente = Boleta::where('abono_id', $abono->id)->first()) {
                    return $existente;
                }
                $e = self::emisor();
                $tipo = $e['tipo'] === 'exenta' ? 41 : 39;
                $folio = (int) Boleta::where('tipo_dte', $tipo)->lockForUpdate()->max('folio') + 1;
                $folio = max($folio, (int) Ajuste::valor("sii_folio_inicial_{$tipo}", 1));

                $total = (int) $abono->monto;
                $neto = $tipo === 39 ? (int) round($total / (1 + self::IVA)) : 0;
                $iva = $tipo === 39 ? $total - $neto : 0;
                $abono->loadMissing('contrato.solicitud.cliente');
                $cliente = $abono->contrato->solicitud->cliente;

                $boleta = Boleta::create([
                    'abono_id' => $abono->id,
                    'tipo_dte' => $tipo,
                    'folio' => $folio,
                    'fecha_emision' => now(),
                    'rut_receptor' => $cliente->rut_contratante ? $cliente->rutFormateado() : '66.666.666-6',
                    'nombre_receptor' => $cliente->nombre_contratante,
                    'detalle' => mb_substr('Servicio funerario · abono contrato N° '.$abono->contrato->numero.' · '.$abono->contrato->solicitud->nombre_fallecido, 0, 255),
                    'neto' => $neto,
                    'iva' => $iva,
                    'exento' => $tipo === 41 ? $total : 0,
                    'total' => $total,
                    'estado' => 'emitida',
                    'ambiente' => 'simulado',
                ]);
                $boleta->update(['xml' => $this->xml($boleta, $e)]);
                $this->enviarAlSii($boleta);

                return $boleta;
            });
        } catch (\Throwable $ex) {
            $this->ultimoError = mb_substr($ex->getMessage(), 0, 180).(mb_strlen($ex->getMessage()) > 180 ? '…' : '');
            Log::error('No se pudo emitir la boleta del abono '.$abono->id, ['error' => $ex->getMessage(), 'archivo' => $ex->getFile().':'.$ex->getLine()]);

            return null;
        }
    }

    /** Si se anula el pago, la boleta queda anulada (en el SII se emitiría una nota de crédito). */
    public function anularPara(Abono $abono, ?string $motivo = null): void
    {
        Boleta::where('abono_id', $abono->id)->where('estado', '!=', 'anulada')->update([
            'estado' => 'anulada',
            'nota' => mb_substr('Anulada: '.($motivo ?: 'pago anulado').'. En el SII corresponde emitir una nota de crédito electrónica (DTE 61).', 0, 255),
        ]);
    }

    /** Simulación del envío: el SII responde con un track id y luego acepta el documento. */
    private function enviarAlSii(Boleta $b): void
    {
        $b->update([
            'track_id' => (string) random_int(1000000000, 9999999999),
            'estado' => 'aceptada',
            'nota' => 'Envío simulado: aceptada (no tiene validez tributaria).',
        ]);
    }

    /** XML con la estructura del DTE de boleta electrónica (sin firma real). */
    public function xml(Boleta $b, array $e): string
    {
        $rut = fn (string $r) => str_replace('.', '', $r);
        $doc = new DOMDocument('1.0', 'ISO-8859-1');
        $doc->formatOutput = true;
        $dte = $doc->appendChild($doc->createElement('DTE'));
        $dte->setAttribute('version', '1.0');
        $docu = $dte->appendChild($doc->createElement('Documento'));
        $docu->setAttribute('ID', "B{$b->tipo_dte}F{$b->folio}");
        $add = function ($padre, string $nombre, $valor = null) use ($doc) {
            $nodo = $doc->createElement($nombre);
            if ($valor !== null) {
                $nodo->appendChild($doc->createTextNode((string) $valor));
            }

            return $padre->appendChild($nodo);
        };

        $enc = $add($docu, 'Encabezado');
        $id = $add($enc, 'IdDoc');
        $add($id, 'TipoDTE', $b->tipo_dte);
        $add($id, 'Folio', $b->folio);
        $add($id, 'FchEmis', $b->fecha_emision->format('Y-m-d'));
        $add($id, 'IndServicio', 3);
        $em = $add($enc, 'Emisor');
        $add($em, 'RUTEmisor', $rut($e['rut']));
        $add($em, 'RznSocEmisor', $e['razon_social']);
        $add($em, 'GiroEmisor', $e['giro']);
        $add($em, 'DirOrigen', $e['direccion']);
        $add($em, 'CmnaOrigen', $e['comuna']);
        $re = $add($enc, 'Receptor');
        $add($re, 'RUTRecep', $rut($b->rut_receptor ?: '66666666-6'));
        $add($re, 'RznSocRecep', $b->nombre_receptor);
        $tot = $add($enc, 'Totales');
        if ($b->tipo_dte === 39) {
            $add($tot, 'MntNeto', $b->neto);
            $add($tot, 'IVA', $b->iva);
        } else {
            $add($tot, 'MntExe', $b->exento);
        }
        $add($tot, 'MntTotal', $b->total);

        $det = $add($docu, 'Detalle');
        $add($det, 'NroLinDet', 1);
        if ($b->tipo_dte === 41) {
            $add($det, 'IndExe', 1);
        }
        $add($det, 'NmbItem', mb_substr($b->detalle, 0, 80));
        $add($det, 'QtyItem', 1);
        $add($det, 'PrcItem', $b->total);
        $add($det, 'MontoItem', $b->total);

        $ted = $add($docu, 'TED');
        $ted->setAttribute('version', '1.0');
        $dd = $add($ted, 'DD');
        $add($dd, 'RE', $rut($e['rut']));
        $add($dd, 'TD', $b->tipo_dte);
        $add($dd, 'F', $b->folio);
        $add($dd, 'FE', $b->fecha_emision->format('Y-m-d'));
        $add($dd, 'RR', $rut($b->rut_receptor ?: '66666666-6'));
        $add($dd, 'RSR', mb_substr($b->nombre_receptor, 0, 40));
        $add($dd, 'MNT', $b->total);
        $add($dd, 'IT1', mb_substr($b->detalle, 0, 40));
        $add($dd, 'TSTED', $b->fecha_emision->format('Y-m-d\TH:i:s'));
        $frmt = $add($ted, 'FRMT', 'SIMULADO-SIN-CAF');
        $frmt->setAttribute('algoritmo', 'SHA1withRSA');
        $add($docu, 'TmstFirma', $b->fecha_emision->format('Y-m-d\TH:i:s'));

        // El SII exige ISO-8859-1; en la base se guarda en UTF-8 y se convierte al descargar
        return mb_convert_encoding($doc->saveXML(), 'UTF-8', 'ISO-8859-1');
    }

    /** XML listo para descargar, en la codificación ISO-8859-1 que exige el SII. */
    public static function xmlParaDescarga(Boleta $b): string
    {
        return mb_convert_encoding((string) $b->xml, 'ISO-8859-1', 'UTF-8');
    }

    /** Imagen PNG (base64) que imita el timbre PDF417 del SII, generada a partir de los datos del documento. */
    public function timbrePng(Boleta $b): ?string
    {
        if (! function_exists('imagecreatetruecolor')) {
            return null;
        }
        $semilla = hash('sha256', $b->tipo_dte.'|'.$b->folio.'|'.$b->total.'|'.$b->fecha_emision?->timestamp);
        $w = 460;
        $h = 120;
        $img = imagecreatetruecolor($w, $h);
        $blanco = imagecolorallocate($img, 255, 255, 255);
        $negro = imagecolorallocate($img, 0, 0, 0);
        imagefill($img, 0, 0, $blanco);
        $bits = '';
        for ($i = 0; strlen($bits) < 4000; $i++) {
            foreach (str_split(hash('sha256', $semilla.$i)) as $c) {
                $bits .= str_pad(base_convert($c, 16, 2), 4, '0', STR_PAD_LEFT);
            }
        }
        $modulo = 3;
        $k = 0;
        for ($y = 6; $y < $h - 6; $y += $modulo * 2) {
            imagefilledrectangle($img, 6, $y, 6 + $modulo * 3, $y + $modulo * 2 - 1, $negro);
            imagefilledrectangle($img, $w - 6 - $modulo * 3, $y, $w - 7, $y + $modulo * 2 - 1, $negro);
            for ($x = 6 + $modulo * 5; $x < $w - 6 - $modulo * 5; $x += $modulo) {
                if ($bits[$k++ % strlen($bits)] === '1') {
                    imagefilledrectangle($img, $x, $y, $x + $modulo - 1, $y + $modulo * 2 - 1, $negro);
                }
            }
        }
        ob_start();
        imagepng($img);
        imagedestroy($img);

        return base64_encode(ob_get_clean());
    }
}

<?php

namespace App\Services;

use App\Models\Solicitud;
use Illuminate\Support\Facades\Storage;

/**
 * Tarjeta recordatorio del difunto (PNG 1080×1350, formato vertical de Instagram),
 * generada con GD. Se descarga para redes sociales y sirve como vista previa
 * (og:image) cuando se comparte el enlace de la página pública del servicio.
 */
class TarjetaService
{
    private const ANCHO = 1080;
    private const ALTO = 1350;

    private array $fuentes = [];

    public function png(Solicitud $s): string
    {
        $this->fuentes = $this->buscarFuentes();
        $img = imagecreatetruecolor(self::ANCHO, self::ALTO);
        imagealphablending($img, true);
        imagesavealpha($img, true);

        $fondo = imagecolorallocate($img, 247, 242, 234);
        $dorado = imagecolorallocate($img, 181, 154, 119);
        $oscuro = imagecolorallocate($img, 44, 50, 58);
        $gris = imagecolorallocate($img, 110, 106, 100);
        imagefill($img, 0, 0, $fondo);

        // Marco doble
        imagesetthickness($img, 3);
        imagerectangle($img, 36, 36, self::ANCHO - 37, self::ALTO - 37, $dorado);
        imagesetthickness($img, 1);
        imagerectangle($img, 50, 50, self::ANCHO - 51, self::ALTO - 51, $dorado);

        $y = 120;
        $this->centrado($img, 'EN MEMORIA DE', 'sans', 22, $y, $dorado, 6);

        // Foto circular (o iniciales si no hay foto)
        $diametro = 320;
        $cx = intdiv(self::ANCHO, 2);
        $cy = $y + 45 + intdiv($diametro, 2);
        $this->foto($img, $s, $cx, $cy, $diametro, $dorado, $oscuro);

        $y = $cy + intdiv($diametro, 2) + 85;
        foreach (array_slice($this->envolver($s->nombre_fallecido, 'serif-bold', 48, 900), 0, 3) as $linea) {
            $this->centrado($img, $linea, 'serif-bold', 48, $y, $oscuro);
            $y += 62;
        }
        if ($anos = $s->anosDeVida()) {
            $this->centrado($img, $anos, 'serif', 28, $y + 5, $gris);
            $y += 55;
        }
        if ($s->frase_recuerdo) {
            $y += 15;
            foreach (array_slice($this->envolver('«'.$s->frase_recuerdo.'»', 'serif-italic', 26, 820), 0, 3) as $linea) {
                $this->centrado($img, $linea, 'serif-italic', 26, $y, $gris);
                $y += 40;
            }
        }

        // Separador
        $y += 15;
        imageline($img, $cx - 120, $y, $cx + 120, $y, $dorado);
        $y += 50;

        foreach ($this->detalles($s) as [$titulo, $texto]) {
            if ($y > self::ALTO - 200) {
                break;
            }
            $this->centrado($img, mb_strtoupper($titulo), 'sans-bold', 18, $y, $dorado);
            $y += 36;
            foreach (array_slice($this->envolver($texto, 'sans', 24, 900), 0, 2) as $linea) {
                $this->centrado($img, $linea, 'sans', 24, $y, $oscuro);
                $y += 34;
            }
            $y += 20;
        }

        $this->centrado($img, config('funeraria.nombre'), 'serif-bold', 24, self::ALTO - 100, $oscuro);
        $this->centrado($img, 'Deje sus condolencias: '.preg_replace('#^https?://#', '', route('publico.servicio', $s->token_publico)), 'sans', 17, self::ALTO - 68, $gris);

        ob_start();
        imagepng($img, null, 6);
        imagedestroy($img);

        return ob_get_clean();
    }

    /** @return array<int, array{0: string, 1: string}> */
    private function detalles(Solicitud $s): array
    {
        $d = [];
        if ($s->lugar_velatorio) {
            $d[] = ['Velatorio'.($s->sala_desde ? ' · desde el '.fecha($s->sala_desde, 'l d/m, H:i') : ''), $s->lugar_velatorio];
        }
        if ($s->misa_hora || $s->misa_lugar) {
            $d[] = ['Misa', trim(($s->misa_hora ? fecha($s->misa_hora, 'l d/m, H:i') : '').($s->misa_hora && $s->misa_lugar ? ' · ' : '').($s->misa_lugar ?? ''))];
        }
        if ($s->fecha_hora) {
            $d[] = ['Cortejo', fecha($s->fecha_hora, 'l d/m, H:i').($s->cementerio_crematorio ? ' → '.$s->cementerio_crematorio : '')];
        }

        return array_map(fn ($x) => [$x[0], ucfirst($x[1])], $d);
    }

    private function foto($img, Solicitud $s, int $cx, int $cy, int $diam, int $borde, int $oscuro): void
    {
        $foto = null;
        if ($s->foto_difunto_path && Storage::disk('public')->exists($s->foto_difunto_path)) {
            $foto = @imagecreatefromstring(Storage::disk('public')->get($s->foto_difunto_path)) ?: null;
        }

        if ($foto) {
            // Recorte cuadrado centrado y máscara circular
            $w = imagesx($foto);
            $h = imagesy($foto);
            $lado = min($w, $h);
            $cuadro = imagecreatetruecolor($diam, $diam);
            imagecopyresampled($cuadro, $foto, 0, 0, intdiv($w - $lado, 2), intdiv($h - $lado, 2), $diam, $diam, $lado, $lado);
            $r = $diam / 2;
            for ($x = 0; $x < $diam; $x++) {
                for ($y = 0; $y < $diam; $y++) {
                    if (($x - $r + 0.5) ** 2 + ($y - $r + 0.5) ** 2 <= $r * $r) {
                        imagesetpixel($img, $cx - (int) $r + $x, $cy - (int) $r + $y, imagecolorat($cuadro, $x, $y));
                    }
                }
            }
            imagedestroy($cuadro);
            imagedestroy($foto);
        } else {
            $suave = imagecolorallocate($img, 232, 223, 208);
            imagefilledellipse($img, $cx, $cy, $diam, $diam, $suave);
            $partes = array_slice(array_values(array_filter(preg_split('/\s+/', trim($s->nombre_fallecido)))), 0, 2);
            $iniciales = implode('', array_map(fn ($p) => mb_strtoupper(mb_substr($p, 0, 1)), $partes));
            $this->centrado($img, $iniciales ?: '+', 'serif-bold', 120, $cy + 45, $oscuro);
        }
        imagesetthickness($img, 6);
        imageellipse($img, $cx, $cy, $diam + 10, $diam + 10, $borde);
        imagesetthickness($img, 1);
    }

    private function centrado($img, string $texto, string $fuente, int $tam, int $y, int $color, int $espaciado = 0): void
    {
        if ($espaciado) {
            $texto = implode(str_repeat(' ', 1), mb_str_split($texto));
        }
        $archivo = $this->fuentes[$fuente] ?? null;
        if (! $archivo) {
            $ancho = imagefontwidth(5) * strlen($texto);
            imagestring($img, 5, (int) ((self::ANCHO - $ancho) / 2), $y - 15, $this->ascii($texto), $color);

            return;
        }
        $caja = imagettfbbox($tam, 0, $archivo, $texto);
        $ancho = $caja[2] - $caja[0];
        imagettftext($img, $tam, 0, (int) ((self::ANCHO - $ancho) / 2), $y, $color, $archivo, $texto);
    }

    /** Divide el texto en líneas que caben en el ancho indicado. */
    private function envolver(string $texto, string $fuente, int $tam, int $max): array
    {
        $archivo = $this->fuentes[$fuente] ?? null;
        $lineas = [];
        $actual = '';
        foreach (preg_split('/\s+/', trim($texto)) as $palabra) {
            $prueba = trim($actual.' '.$palabra);
            $ancho = $archivo ? (imagettfbbox($tam, 0, $archivo, $prueba)[2] - imagettfbbox($tam, 0, $archivo, $prueba)[0]) : strlen($prueba) * 10;
            if ($ancho > $max && $actual !== '') {
                $lineas[] = $actual;
                $actual = $palabra;
            } else {
                $actual = $prueba;
            }
        }
        if ($actual !== '') {
            $lineas[] = $actual;
        }

        return $lineas;
    }

    private function ascii(string $t): string
    {
        return iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $t) ?: $t;
    }

    /** Fuentes DejaVu: las que trae dompdf o las del sistema (Ubuntu). */
    private function buscarFuentes(): array
    {
        $dirs = [
            base_path('vendor/dompdf/dompdf/lib/fonts'),
            '/usr/share/fonts/truetype/dejavu',
            'C:/Windows/Fonts',
        ];
        $nombres = [
            'serif' => ['DejaVuSerif.ttf', 'georgia.ttf'],
            'serif-bold' => ['DejaVuSerif-Bold.ttf', 'georgiab.ttf'],
            'serif-italic' => ['DejaVuSerif-Italic.ttf', 'georgiai.ttf'],
            'sans' => ['DejaVuSans.ttf', 'arial.ttf'],
            'sans-bold' => ['DejaVuSans-Bold.ttf', 'arialbd.ttf'],
        ];
        $f = [];
        foreach ($nombres as $clave => $opciones) {
            foreach ($opciones as $nombre) {
                foreach ($dirs as $dir) {
                    if (is_file("{$dir}/{$nombre}")) {
                        $f[$clave] = "{$dir}/{$nombre}";
                        continue 3;
                    }
                }
            }
        }
        $f['serif-italic'] ??= $f['serif'] ?? null;
        $f['serif-bold'] ??= $f['serif'] ?? null;
        $f['sans-bold'] ??= $f['sans'] ?? null;

        return array_filter($f);
    }
}

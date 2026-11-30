<?php

namespace App\Http\Controllers;

use DomainException;
use Illuminate\Http\RedirectResponse;

abstract class Controller
{
    /**
     * Ejecuta una operación de negocio y convierte las reglas incumplidas
     * (DomainException) en un mensaje de error en la misma pantalla.
     */
    protected function intentar(callable $operacion, string $exito, string|\Closure|null $redireccion = null): RedirectResponse
    {
        try {
            $resultado = $operacion();
        } catch (DomainException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        $destino = $redireccion instanceof \Closure ? $redireccion($resultado) : $redireccion;

        return ($destino ? redirect($destino) : back())->with('ok', $exito);
    }

    /**
     * Descarga CSV con BOM y separador ";" para que Excel lo abra con tildes.
     * @param  array  $encabezados
     * @param  iterable  $filas  arreglos de valores
     */
    protected function csv(string $nombre, array $encabezados, iterable $filas): \Symfony\Component\HttpFoundation\StreamedResponse
    {
        return response()->streamDownload(function () use ($encabezados, $filas) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, $encabezados, ';');
            foreach ($filas as $fila) {
                fputcsv($out, $fila, ';');
            }
            fclose($out);
        }, $nombre, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /**
     * Rango de fechas "desde"/"hasta" (AAAA-MM-DD) desde la URL. Si faltan o no son
     * válidas se usa el rango por defecto; si vienen al revés se intercambian.
     *
     * @return array{0: \Carbon\Carbon, 1: \Carbon\Carbon}
     */
    protected function rangoFechas(\Illuminate\Http\Request $request, \Carbon\Carbon $desdeDefecto, ?\Carbon\Carbon $hastaDefecto = null): array
    {
        $leer = function (?string $v) {
            if (! $v || ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $v)) {
                return null;
            }
            try {
                return \Carbon\Carbon::createFromFormat('Y-m-d', $v);
            } catch (\Throwable) {
                return null;
            }
        };
        $desde = ($leer($request->query('desde')) ?? $desdeDefecto)->copy()->startOfDay();
        $hasta = ($leer($request->query('hasta')) ?? $hastaDefecto ?? now())->copy()->endOfDay();
        if ($desde->gt($hasta)) {
            [$desde, $hasta] = [$hasta->copy()->startOfDay(), $desde->copy()->endOfDay()];
        }

        return [$desde, $hasta];
    }

    /** Mes "AAAA-MM" válido desde la URL, o null. */
    protected function mesValido(?string $mes): ?string
    {
        return $mes && preg_match('/^\d{4}-\d{2}$/', $mes) ? $mes : null;
    }
}

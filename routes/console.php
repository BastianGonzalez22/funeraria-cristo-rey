<?php

use App\Models\AusenciaChofer;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

// Actualiza el estado de las ausencias de choferes (programada -> vigente -> finalizada).
Artisan::command('funeraria:actualizar-ausencias', function () {
    $n = AusenciaChofer::sincronizarEstados();
    $this->info("Ausencias actualizadas: {$n}");
})->purpose('Sincroniza el estado de vacaciones y permisos de los choferes');

Schedule::command('funeraria:actualizar-ausencias')->dailyAt('00:05');

// Carga las imágenes del catálogo (database/seeders/fotos-urnas/U-101.jpg …) en la galería de cada modelo.
// Sin opciones: solo completa los modelos sin imagen o cuya imagen ya no existe en el disco.
// Con --reemplazar: deja esta imagen como la única de cada modelo encontrado.
Artisan::command('funeraria:fotos-urnas {--reemplazar}', function () {
    $disco = \Illuminate\Support\Facades\Storage::disk('public');
    $cargadas = 0; $omitidas = 0;
    foreach (\App\Models\Urna::with('imagenes')->get() as $urna) {
        $archivo = database_path("seeders/fotos-urnas/{$urna->codigo}.jpg");
        if (! is_file($archivo)) {
            continue;
        }
        // Limpia referencias a archivos que ya no existen (o todas, con --reemplazar)
        foreach ($urna->imagenes as $img) {
            if ($this->option('reemplazar') || ! $disco->exists($img->path)) {
                if ($this->option('reemplazar')) { $disco->delete($img->path); }
                $img->delete();
            }
        }
        if ($urna->imagen && ($this->option('reemplazar') || ! $disco->exists($urna->imagen))) {
            $urna->update(['imagen' => null]);
        }
        if (! $this->option('reemplazar') && $urna->imagenes()->exists()) {
            $omitidas++;
            continue;
        }
        $destino = 'urnas/catalogo-'.$urna->codigo.'.jpg';
        $disco->put($destino, file_get_contents($archivo));
        $urna->imagenes()->create(['path' => $destino, 'orden' => 1, 'titulo' => 'Vista frontal']);
        $cargadas++;
    }
    $this->info("Imágenes cargadas: {$cargadas}. Modelos que ya tenían imagen: {$omitidas}.");
})->purpose('Carga las imágenes del catálogo de urnas');

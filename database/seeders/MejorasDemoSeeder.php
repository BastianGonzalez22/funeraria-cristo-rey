<?php

namespace Database\Seeders;

use App\Models\Proveedor;
use App\Models\Urna;
use App\Models\User;
use App\Services\StockService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Auth;

/**
 * Datos de ejemplo de la segunda ronda de mejoras. Se puede ejecutar sobre una base
 * con datos (no duplica nada):
 *   php artisan db:seed --class=MejorasDemoSeeder --force
 *
 *  - Completa el catálogo hasta ~50 modelos de urna con precios distintos
 *    (el dueño maneja un stock de aproximadamente 50 urnas).
 */
class MejorasDemoSeeder extends Seeder
{
    public function run(): void
    {
        $admin = User::whereHas('rol', fn ($r) => $r->where('nombre', 'administrador'))->orderBy('id')->first()
            ?? User::orderBy('id')->first();
        if (! $admin) {
            $this->command?->warn('No hay usuarios: ejecute primero el seeder principal.');

            return;
        }
        Auth::setUser($admin);

        $this->urnas($admin);
    }

    private function urnas(User $admin): void
    {
        $stgo = Proveedor::firstOrCreate(['nombre' => 'Santiago'], ['ciudad' => 'Santiago', 'modalidad' => 'Camión mensual - 24 urnas', 'periodicidad' => 'Fin de mes']);
        $sj = Proveedor::firstOrCreate(['nombre' => 'San Javier'], ['ciudad' => 'San Javier', 'modalidad' => 'Reparto semanal - 5 a 8 urnas', 'periodicidad' => 'Lunes de cada semana']);
        $std = '195 x 58 x 42 cm';

        // código, modelo, categoría, material, color, acabado, precio, unidades, stock mínimo, proveedor, medidas, manillas
        $catalogo = [
            ['U-111', 'Económica pino natural', 'estandar', 'Pino', 'Natural', 'lisa', 150000, 4, 3, $sj, $std, 'Plásticas, 4'],
            ['U-112', 'Económica café claro', 'estandar', 'Pino', 'Café claro', 'lisa', 165000, 4, 3, $sj, $std, 'Plásticas, 4'],
            ['U-113', 'Básica nogal', 'estandar', 'Aglomerado enchapado', 'Nogal', 'lisa', 210000, 3, 2, $sj, $std, 'Metálicas, 6'],
            ['U-114', 'Básica caoba', 'estandar', 'Aglomerado enchapado', 'Caoba', 'lisa', 225000, 3, 2, $sj, $std, 'Metálicas, 6'],
            ['U-115', 'Lisa gris perla', 'estandar', 'Madera', 'Gris perla', 'lacada', 290000, 2, 1, $sj, $std, 'Plateadas, 6'],
            ['U-116', 'Lisa negra', 'estandar', 'Madera', 'Negro', 'lacada', 310000, 2, 1, $sj, $std, 'Plateadas, 6'],
            ['U-117', 'Lisa champaña', 'estandar', 'Madera', 'Champaña', 'lacada', 340000, 2, 1, $sj, $std, 'Doradas, 6'],
            ['U-118', 'Lisa celeste', 'estandar', 'Madera', 'Celeste', 'lacada', 340000, 1, 1, $sj, $std, 'Plateadas, 6'],
            ['U-119', 'Tallada cruz', 'estandar', 'Madera de raulí', 'Raulí', 'tallada', 420000, 2, 1, $stgo, '198 x 60 x 45 cm', 'Bronce, 6'],
            ['U-120', 'Tallada última cena', 'estandar', 'Madera de raulí', 'Raulí oscuro', 'tallada', 520000, 1, 1, $stgo, '198 x 60 x 45 cm', 'Bronce, 6'],
            ['U-121', 'Tallada rosas', 'estandar', 'Madera de coigüe', 'Miel', 'tallada', 480000, 2, 1, $stgo, '198 x 60 x 45 cm', 'Doradas, 6'],
            ['U-122', 'Tallada espigas', 'estandar', 'Madera de roble', 'Roble claro', 'tallada', 460000, 1, 1, $stgo, '198 x 60 x 45 cm', 'Bronce, 6'],
            ['U-123', 'Ejecutiva roble', 'estandar', 'Roble americano', 'Roble', 'lisa', 690000, 1, 1, $stgo, '200 x 62 x 46 cm', 'Barra lateral dorada'],
            ['U-124', 'Ejecutiva cerezo', 'estandar', 'Cerezo', 'Cerezo', 'lisa', 750000, 1, 1, $stgo, '200 x 62 x 46 cm', 'Barra lateral dorada'],
            ['U-125', 'Presidencial caoba', 'estandar', 'Caoba maciza', 'Caoba', 'tallada', 980000, 1, 0, $stgo, '205 x 65 x 48 cm', 'Barra completa bronce'],
            ['U-126', 'Presidencial nogal', 'estandar', 'Nogal macizo', 'Nogal', 'tallada', 1150000, 0, 0, $stgo, '205 x 65 x 48 cm', 'Barra completa bronce', true],
            ['U-127', 'Metálica plata', 'estandar', 'Acero', 'Plata', 'metalica', 410000, 2, 1, $stgo, '200 x 62 x 46 cm', 'Barra lateral'],
            ['U-128', 'Metálica bronce', 'estandar', 'Acero', 'Bronce', 'metalica', 460000, 1, 1, $stgo, '200 x 62 x 46 cm', 'Barra lateral'],
            ['U-129', 'Metálica azul', 'estandar', 'Acero', 'Azul', 'metalica', 430000, 1, 1, $stgo, '200 x 62 x 46 cm', 'Barra lateral'],
            ['U-130', 'Metálica blanca', 'estandar', 'Acero', 'Blanco', 'metalica', 430000, 1, 1, $stgo, '200 x 62 x 46 cm', 'Barra lateral'],
            ['U-131', 'Infantil celeste', 'infantil', 'Madera', 'Celeste', 'lisa', 170000, 2, 1, $sj, '120 x 45 x 35 cm', 'Plateadas, 4'],
            ['U-132', 'Infantil rosada', 'infantil', 'Madera', 'Rosado', 'lisa', 170000, 2, 1, $sj, '120 x 45 x 35 cm', 'Plateadas, 4'],
            ['U-133', 'Infantil pequeña blanca', 'infantil', 'Madera', 'Blanco', 'lacada', 140000, 1, 1, $sj, '90 x 38 x 30 cm', 'Plateadas, 4'],
            ['U-134', 'Infantil ángel', 'infantil', 'Madera', 'Blanco', 'tallada', 220000, 1, 1, $sj, '140 x 48 x 38 cm', 'Doradas, 4'],
            ['U-135', 'Juvenil blanca', 'infantil', 'Madera', 'Blanco', 'lisa', 240000, 1, 1, $sj, '160 x 52 x 40 cm', 'Plateadas, 6'],
            ['U-136', 'Sobredimensionada café', 'sobredimensionada', 'Madera reforzada', 'Café', 'lisa', 460000, 1, 1, $stgo, '215 x 75 x 55 cm', 'Reforzadas, 8'],
            ['U-137', 'Sobredimensionada XL', 'sobredimensionada', 'Madera reforzada', 'Nogal', 'lisa', 560000, 1, 1, $stgo, '225 x 85 x 60 cm', 'Reforzadas, 8'],
            ['U-138', 'Sobredimensionada metálica', 'sobredimensionada', 'Acero reforzado', 'Gris', 'metalica', 620000, 0, 0, $stgo, '215 x 80 x 58 cm', 'Barra reforzada', true],
            ['U-139', 'Cremación ecológica', 'cremacion', 'Cartón prensado', 'Natural', 'lisa', 120000, 3, 2, $sj, '190 x 55 x 40 cm', 'Sin manillas metálicas'],
            ['U-140', 'Cremación pino', 'cremacion', 'Pino', 'Natural', 'lisa', 150000, 3, 2, $sj, '190 x 55 x 40 cm', 'Cuerdas'],
            ['U-141', 'Cremación blanca', 'cremacion', 'Madera liviana', 'Blanco', 'lacada', 185000, 2, 1, $sj, '190 x 55 x 40 cm', 'Sin manillas metálicas'],
            ['U-142', 'Cremación nogal', 'cremacion', 'Madera liviana', 'Nogal', 'lisa', 195000, 2, 1, $sj, '190 x 55 x 40 cm', 'Sin manillas metálicas'],
            ['U-143', 'Personalizada Bomberos', 'personalizada', 'Madera, institucional', 'Rojo', 'lacada', 680000, 0, 0, $stgo, '198 x 60 x 45 cm', 'Doradas, 6', true],
            ['U-144', 'Personalizada Ejército', 'personalizada', 'Madera, institucional', 'Verde oliva', 'lacada', 680000, 0, 0, $stgo, '198 x 60 x 45 cm', 'Doradas, 6', true],
            ['U-145', 'Personalizada Armada', 'personalizada', 'Madera, institucional', 'Azul marino', 'lacada', 680000, 0, 0, $stgo, '198 x 60 x 45 cm', 'Doradas, 6', true],
            ['U-146', 'Personalizada club de fútbol', 'personalizada', 'Madera', 'Colores del club', 'lacada', 640000, 0, 0, $stgo, '198 x 60 x 45 cm', 'Doradas, 6', true],
            ['U-147', 'Personalizada mapuche', 'personalizada', 'Madera nativa', 'Natural con grabado', 'tallada', 720000, 0, 0, $stgo, '198 x 60 x 45 cm', 'Madera, 6', true],
            ['U-148', 'Personalizada con fotografía', 'personalizada', 'Madera', 'A elección', 'lacada', 590000, 0, 0, $stgo, '195 x 58 x 42 cm', 'Plateadas, 6', true],
            ['U-149', 'Lisa verde musgo', 'estandar', 'Madera', 'Verde', 'lacada', 330000, 1, 1, $sj, $std, 'Plateadas, 6'],
            ['U-150', 'Lisa burdeos', 'estandar', 'Madera', 'Burdeos', 'lacada', 350000, 1, 1, $sj, $std, 'Doradas, 6'],
        ];

        $stock = app(StockService::class);
        // El dueño maneja ~50 urnas: la bodega debe tener espacio para el catálogo completo
        if (StockService::capacidad() < 60) {
            \App\Models\Ajuste::guardar('bodega_capacidad', '60');
            $this->command?->info('Capacidad de la bodega ajustada a 60 urnas (se cambia en Configuración).');
        }
        $nuevas = 0;
        foreach ($catalogo as $u) {
            if ($existente = Urna::where('codigo', $u[0])->first()) {
                // Si una ejecución anterior creó el modelo sin unidades, se completa su stock
                if ($u[7] > 0 && ! $existente->unidades()->exists()) {
                    $this->comprar($stock, $existente, $u, $admin);
                }
                continue;
            }
            [$largo, $ancho, $alto] = array_map('intval', explode(' x ', str_replace(' cm', '', $u[10])));
            $urna = Urna::create([
                'codigo' => $u[0], 'modelo' => $u[1], 'categoria' => $u[2], 'material' => $u[3], 'color' => $u[4], 'acabado' => $u[5],
                'precio' => $u[6], 'stock_minimo' => $u[8], 'proveedor_id' => $u[9]->id,
                'medidas' => $u[10], 'largo_cm' => $largo, 'ancho_cm' => $ancho, 'alto_cm' => $alto,
                'manillas' => $u[11], 'bajo_pedido' => $u[12] ?? false, 'publica' => true,
                'descripcion' => 'Modelo '.$u[1].'. Incluye acolchado interior y crucifijo.',
            ]);
            if ($u[7] > 0) {
                $this->comprar($stock, $urna, $u, $admin);
            }
            $nuevas++;
        }
        $this->command?->info("Catálogo de urnas: {$nuevas} modelos nuevos (total ".Urna::count().').');
    }

    private function comprar(StockService $stock, Urna $urna, array $u, User $admin): void
    {
        try {
            $stock->registrarCompra($urna->id, $u[9]->id, $u[7], (int) round($u[6] * 0.55) * $u[7], $admin);
        } catch (\DomainException $e) {
            $this->command?->warn("{$u[0]}: {$e->getMessage()}");
        }
    }
}

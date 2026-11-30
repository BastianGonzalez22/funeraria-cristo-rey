<?php

namespace App\Http\Controllers;

use App\Models\Ajuste;
use App\Models\LugarDestino;
use App\Services\AuditService;
use App\Services\WebpayService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Storage;

/** Imagen del login, imagen de portada, textos del sitio, lugares de destino y cuenta Webpay. */
class ConfiguracionController extends Controller
{
    private const IMAGENES = [
        'login_imagen' => 'Imagen del ingreso al sistema',
        'portada_imagen' => 'Imagen de portada del sitio',
        'firma_imagen' => 'Firma y timbre de los documentos PDF',
    ];

    public function index()
    {
        return view('configuracion.index', [
            'imagenes' => collect(self::IMAGENES)->map(fn ($t, $k) => ['titulo' => $t, 'url' => Ajuste::imagen($k)]),
            'login_texto' => Ajuste::valor('login_texto', config('funeraria.lema')),
            'portada_titulo' => Ajuste::valor('portada_titulo', config('funeraria.lema')),
            'lugares' => LugarDestino::orderBy('tipo')->orderBy('orden')->orderBy('nombre')->get(),
            'capacidad' => \App\Services\StockService::capacidad(),
            'enBodega' => app(\App\Services\StockService::class)->totalEnBodega(),
            'webpay' => [
                'activo' => WebpayService::activo(),
                'ambiente' => WebpayService::ambiente(),
                'codigo' => Ajuste::valor('webpay_codigo_comercio'),
                'tiene_llave' => WebpayService::llaveGuardada() !== '',
                'prueba' => WebpayService::usaCredencialesDePrueba(),
            ],
        ]);
    }

    public function guardar(Request $request)
    {
        $request->validate([
            'login_imagen' => ['nullable', 'image', 'max:4096'],
            'portada_imagen' => ['nullable', 'image', 'max:4096'],
            'firma_imagen' => ['nullable', 'image', 'max:2048'],
            'login_texto' => ['nullable', 'string', 'max:200'],
            'portada_titulo' => ['nullable', 'string', 'max:150'],
            'quitar' => ['nullable', 'array'],
            'quitar.*' => ['in:login_imagen,portada_imagen,firma_imagen'],
        ]);

        foreach (array_keys(self::IMAGENES) as $clave) {
            $quitar = in_array($clave, $request->input('quitar', []), true);
            if ($request->hasFile($clave) || $quitar) {
                if ($anterior = Ajuste::valor($clave)) {
                    Storage::disk('public')->delete($anterior);
                }
                Ajuste::guardar($clave, $quitar ? null : $request->file($clave)->store('sitio', 'public'));
            }
        }
        if ($request->filled('quitar')) {
            AuditService::registrar('configuracion', 'Se eliminó la imagen: '.implode(', ', $request->input('quitar')));

            return back()->with('ok', 'Imagen eliminada.');
        }
        Ajuste::guardar('login_texto', $request->input('login_texto'));
        Ajuste::guardar('portada_titulo', $request->input('portada_titulo'));
        AuditService::registrar('configuracion', 'Actualización de la configuración del sitio');

        return back()->with('ok', 'Configuración guardada.');
    }

    /**
     * Asocia la cuenta Webpay Plus de la funeraria: código de comercio y llave secreta
     * (la entrega Transbank al contratar). La llave se guarda cifrada y nunca se muestra.
     */
    public function guardarWebpay(Request $request)
    {
        $d = $request->validate([
            'webpay_ambiente' => ['required', 'in:integracion,produccion'],
            'webpay_codigo_comercio' => ['nullable', 'digits_between:8,12'],
            'webpay_llave' => ['nullable', 'string', 'max:200'],
        ], [], ['webpay_codigo_comercio' => 'código de comercio', 'webpay_llave' => 'llave secreta']);

        $activo = $request->boolean('webpay_activo');
        $codigo = $d['webpay_codigo_comercio'] ?? null;
        $tieneLlave = filled($d['webpay_llave'] ?? null) || WebpayService::llaveGuardada() !== '';
        if ($activo && $d['webpay_ambiente'] === 'produccion' && (! $codigo || ! $tieneLlave)) {
            return back()->withInput()->with('error', 'Para cobrar en producción ingrese el código de comercio y la llave secreta que entrega Transbank.');
        }

        Ajuste::guardar('webpay_activo', $activo ? '1' : '0');
        Ajuste::guardar('webpay_ambiente', $d['webpay_ambiente']);
        Ajuste::guardar('webpay_codigo_comercio', $codigo);
        if (filled($d['webpay_llave'] ?? null)) {
            Ajuste::guardar('webpay_llave', Crypt::encryptString(trim($d['webpay_llave'])));
        }
        if ($request->boolean('webpay_quitar_llave')) {
            Ajuste::guardar('webpay_llave', null);
        }
        AuditService::registrar('configuracion', 'Webpay: '.($activo ? 'activado' : 'desactivado').", ambiente {$d['webpay_ambiente']}".($codigo ? ", comercio {$codigo}" : ''));

        return redirect()->to(route('configuracion.index').'#webpay')->with('ok', 'Configuración de Webpay guardada.');
    }

    /** Crea una transacción de prueba (no cobra nada) para comprobar que las credenciales funcionan. */
    public function probarWebpay(WebpayService $webpay)
    {
        try {
            $webpay->crear('PRUEBA'.now()->format('ymdHis'), 'prueba-conexion', 1000, route('webpay.retorno'));
        } catch (\DomainException $e) {
            return redirect()->to(route('configuracion.index').'#webpay')->with('error', $e->getMessage());
        }
        $c = WebpayService::credenciales();

        return redirect()->to(route('configuracion.index').'#webpay')
            ->with('ok', "Conexión con Webpay correcta (ambiente {$c['ambiente']}, comercio {$c['codigo']}). No se realizó ningún cobro.");
    }

    /** Capacidad física de la bodega de urnas (limita las compras y la reposición). */
    public function guardarBodega(Request $request, \App\Services\StockService $stock)
    {
        $enBodega = $stock->totalEnBodega();
        $d = $request->validate(['bodega_capacidad' => ['required', 'integer', 'min:'.max(1, $enBodega), 'max:1000']],
            ['bodega_capacidad.min' => "No puede ser menor a las {$enBodega} urnas que hay hoy en bodega."]);
        Ajuste::guardar('bodega_capacidad', (string) $d['bodega_capacidad']);
        AuditService::registrar('configuracion', "Capacidad de la bodega: {$d['bodega_capacidad']} urnas");

        return redirect()->to(route('configuracion.index').'#bodega')->with('ok', 'Capacidad de la bodega actualizada.');
    }

    /** Agrega un cementerio o crematorio a la lista que se ofrece en las solicitudes. */
    public function guardarLugar(Request $request)
    {
        $d = $request->validate([
            'tipo' => ['required', 'in:cementerio,crematorio'],
            'nombre' => ['required', 'string', 'max:120'],
            'direccion' => ['nullable', 'string', 'max:120'],
            'comuna' => ['required', 'string', 'max:60'],
            'telefono' => ['nullable', 'string', 'max:30'],
            'orden' => ['nullable', 'integer', 'min:0', 'max:999'],
        ], [], ['orden' => 'cercanía']);
        $lugar = LugarDestino::create($d + ['orden' => $d['orden'] ?? 50, 'activo' => true]);
        AuditService::registrar('configuracion', "Nuevo lugar de destino: {$lugar->nombre}");

        return back()->with('ok', LugarDestino::TIPOS[$lugar->tipo].' agregado a la lista.');
    }

    public function alternarLugar(LugarDestino $lugar)
    {
        $lugar->update(['activo' => ! $lugar->activo]);

        return back()->with('ok', $lugar->activo ? 'Lugar visible en las solicitudes.' : 'Lugar oculto de las solicitudes.');
    }

    public function eliminarLugar(LugarDestino $lugar)
    {
        AuditService::registrar('configuracion', "Lugar de destino eliminado: {$lugar->nombre}");
        $lugar->delete();

        return back()->with('ok', 'Lugar eliminado de la lista. Las solicitudes que ya lo usaban no cambian.');
    }
}

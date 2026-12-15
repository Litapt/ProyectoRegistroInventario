<?php

namespace App\Support;

use App\Mail\CorreoStockBajo;
use App\Models\Configuracion;
use App\Models\Producto;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

/*
    Avisos de stock por CORREO (Configuración → Notificaciones; cambios del sistema, parte ocho).

    Cuándo llega un correo (sólo productos activos):
      - STOCK BAJO: la existencia baja y llega a su mínimo (o se lo suben al mínimo y ya quedó abajo);
      - AGOTADO: la existencia llega a 0.
    Una vez por bajada: no se repite mientras siga abajo. Si se repone arriba del mínimo y vuelve a
    bajar, llega otro. Pasa al cobrar, al editar o ajustar el stock, al cancelar, etc. (cualquier
    cambio de existencia o de mínimo: lo avisa el modelo Producto).

    Sólo si "Alertas de stock bajo" y "Notificaciones por correo" están Activadas y hay correo.
    Los productos que bajan en una misma operación (ej. una venta de 5 productos) van en UN correo.
    El correo sale al terminar la operación, cuando la persona ya recibió su pantalla: no la hace esperar.
    Si el correo no se puede mandar, la venta (o el ajuste) NO se afecta: sólo se anota en storage/logs/laravel.log.
*/
class AvisoStock
{
    public const BAJO = 'BAJO';
    public const AGOTADO = 'AGOTADO';

    /** @var array<int, array{tipo: string, existencia: int, stockMinimo: ?int}> por idProducto */
    private array $pendientes = [];

    /* ¿Están prendidos los avisos por correo y hay a quién mandarlos? Regresa el correo o null */
    public static function correoDestino(): ?string
    {
        if (Configuracion::valor('alertasStockBajo', '1') !== '1' || Configuracion::valor('notificacionesCorreo', '0') !== '1') {
            return null;
        }
        $correo = trim((string) Configuracion::valor('correoNotificaciones', ''));

        return filter_var($correo, FILTER_VALIDATE_EMAIL) ? $correo : null;
    }

    /*
        Lo llama el modelo Producto después de guardar un cambio. Si el producto CRUZÓ hacia abajo
        (llegó a su mínimo o a 0), queda anotado para el correo. Nunca lanza errores.
    */
    public static function revisar(Producto $producto): void
    {
        try {
            if (!$producto->wasChanged(['existencia', 'stockMinimo', 'activo']) || !$producto->activo) {
                return;
            }
            $tipo = self::queCruzo($producto);
            if ($tipo === null || self::correoDestino() === null) {
                return;
            }

            $yo = self::delMomento();
            $anterior = $yo->pendientes[$producto->idProducto]['tipo'] ?? null;
            $yo->pendientes[$producto->idProducto] = [
                // Si en la misma operación primero quedó bajo y luego se agotó, cuenta como agotado
                'tipo' => $anterior === self::AGOTADO ? self::AGOTADO : $tipo,
                'existencia' => (int) $producto->existencia,
                'stockMinimo' => $producto->stockMinimo,
            ];
        } catch (\Throwable $e) {
            Log::warning('Aviso de stock: no se pudo revisar el producto.', ['producto' => $producto->idProducto ?? null, 'error' => $e->getMessage()]);
        }
    }

    /* BAJO / AGOTADO si cruzó hacia abajo con este cambio; null si no */
    public static function queCruzo(Producto $producto): ?string
    {
        $porDefecto = Producto::stockMinimoPorDefecto();
        $antes = (int) $producto->getOriginal('existencia');
        $ahora = (int) $producto->existencia;
        $minimoAntes = $producto->getOriginal('stockMinimo') ?? $porDefecto;
        $minimoAhora = $producto->stockMinimo ?? $porDefecto;
        $activoAntes = (bool) $producto->getOriginal('activo');

        $estabaAbajo = $activoAntes && $antes <= $minimoAntes;
        if ($ahora === 0 && ($antes > 0 || !$activoAntes)) {
            return self::AGOTADO;
        }
        if ($ahora <= $minimoAhora && !$estabaAbajo) {
            return $ahora === 0 ? self::AGOTADO : self::BAJO;
        }

        return null;
    }

    /*
        Al terminar la operación: vuelve a leer cada producto (si la operación se deshizo, su existencia
        regresó y ya no se avisa) y manda UN correo con los que sí bajaron.
    */
    public function enviar(): void
    {
        $pendientes = $this->pendientes;
        $this->pendientes = [];
        if ($pendientes === []) {
            return;
        }

        try {
            $correo = self::correoDestino();
            if ($correo === null) {
                return;
            }

            $productos = Producto::with(['ubicacion', 'unidad'])->whereKey(array_keys($pendientes))->get()
                ->filter(function (Producto $p) use ($pendientes) {
                    $anotado = $pendientes[$p->idProducto];

                    return $p->activo
                        && (int) $p->existencia === $anotado['existencia']
                        && $p->stockMinimo === $anotado['stockMinimo']
                        && $p->existencia <= $p->stockMinimoEfectivo();
                });
            if ($productos->isEmpty()) {
                return;
            }

            Mail::to($correo)->send(new CorreoStockBajo(self::renglones($productos)));
        } catch (\Throwable $e) {
            Log::error('Aviso de stock: no se pudo mandar el correo. Revisa MAIL_... en el .env.', ['error' => $e->getMessage()]);
        }
    }

    /* Lo que va en el correo, agotados primero */
    public static function renglones(iterable $productos): array
    {
        return collect($productos)->map(fn (Producto $p) => [
            'nombre' => $p->nombre,
            'codigo' => $p->codigoInterno,
            'quedan' => $p->conUnidad((int) $p->existencia),
            'minimo' => $p->conUnidad($p->stockMinimoEfectivo()),
            'ubicacion' => $p->ubicacion?->texto() ?: 'Sin lugar asignado',
            'agotado' => (int) $p->existencia === 0,
        ])->sortBy(fn ($r) => [$r['agotado'] ? 0 : 1, $r['nombre']])->values()->all();
    }

    /* Uno por petición: se crea la primera vez y se manda solo al terminar */
    private static function delMomento(): self
    {
        if (!app()->bound(self::class)) {
            $nuevo = new self();
            app()->instance(self::class, $nuevo);
            app()->terminating(fn () => $nuevo->enviar());
        }

        return app(self::class);
    }
}

<?php

use App\Http\Controllers\Administrador\AjusteStockController;
use App\Http\Controllers\Administrador\AlertaController;
use App\Http\Controllers\Administrador\ClienteController;
use App\Http\Controllers\Administrador\CatalogoController;
use App\Http\Controllers\Administrador\ConfiguracionController;
use App\Http\Controllers\Administrador\DevolucionVentaController;
use App\Http\Controllers\Administrador\InicioController as InicioAdministrador;
use App\Http\Controllers\Administrador\ProductoController;
use App\Http\Controllers\Administrador\SolicitudInventarioController;
use App\Http\Controllers\Administrador\SolicitudVentaController;
use App\Http\Controllers\Administrador\UsuarioController;
use App\Http\Controllers\Administrador\VentaController;
use App\Http\Controllers\Almacenista\AjusteStockController as AjusteAlmacenista;
use App\Http\Controllers\Almacenista\IncidenciaController as IncidenciaAlmacenista;
use App\Http\Controllers\Almacenista\InicioController as InicioAlmacenista;
use App\Http\Controllers\Almacenista\PedidoController as PedidoAlmacenista;
use App\Http\Controllers\Almacenista\ProductoController as ProductoAlmacenista;
use App\Http\Controllers\Almacenista\SolicitudController as SolicitudAlmacenista;
use App\Http\Controllers\Cajero\ClienteController as ClienteCajero;
use App\Http\Controllers\Cajero\CorteController as CorteCajero;
use App\Http\Controllers\Cajero\DevolucionController as DevolucionCajero;
use App\Http\Controllers\Cajero\DevolucionPendienteController as DevolucionPendienteCajero;
use App\Http\Controllers\Cajero\VentaController as VentaCajero;
use App\Http\Controllers\Cajero\InicioController as InicioCajero;
use App\Http\Controllers\Cajero\PedidoController as PedidoCajero;
use App\Http\Controllers\Cajero\ProductoController as ProductoCajero;
use App\Http\Controllers\Cajero\TurnoController as TurnoCajero;
use App\Http\Controllers\Login\LoginController;
use App\Http\Controllers\Login\RecuperarContrasenaController;
use App\Http\Controllers\Ayuda\AyudaController;
use App\Http\Controllers\Perfil\PerfilController;
use App\Http\Controllers\Vendedor\ClienteController as ClienteVendedor;
use App\Http\Controllers\Vendedor\InicioController as InicioVendedor;
use App\Http\Controllers\Vendedor\PedidoController as PedidoVendedor;
use App\Http\Controllers\Vendedor\ProductoController as ProductoVendedor;
use App\Http\Controllers\Vendedor\SolicitudController as SolicitudVendedor;
use App\Http\Controllers\Vendedor\VentaController as VentaVendedor;
use App\Models\Trabajador;
use Illuminate\Support\Facades\Route;

/*
    Rutas: cada dirección de la aplicación y qué código la atiende.
    Para ver la lista completa: php artisan route:list

    Cada rol tiene su propia carpeta (/administrador, /gerente...),
    sus propios controladores (app/Http/Controllers/<Rol>) y sus propias vistas
    (resources/views/<rol>). Un rol no entra a la carpeta de otro.
*/

// Inicio de sesión: el mismo para todos los roles
Route::middleware('guest')->group(function () {
    Route::get('/', [LoginController::class, 'index'])->name('login');
    Route::post('/login', [LoginController::class, 'login'])
        ->middleware('throttle:10,1')
        ->name('login.entrar');
    Route::view('/ayuda-acceso', 'ayuda.acceso')->name('ayuda.acceso');

    // ¿Olvidaste tu contraseña? (3 pasos: correo → código → nueva contraseña)
    // El tercer dato de throttle separa la cuenta de intentos de cada paso
    Route::controller(RecuperarContrasenaController::class)->prefix('recuperar')->name('recuperar.')->group(function () {
        Route::get('/', 'correo')->name('correo');
        Route::post('/', 'enviar')->middleware('throttle:5,1,recuperar-envio')->name('enviar');
        Route::get('/codigo', 'codigo')->name('codigo');
        Route::post('/codigo', 'verificar')->middleware('throttle:10,1,recuperar-codigo')->name('verificar');
        Route::post('/reenviar', 'reenviar')->middleware('throttle:5,1,recuperar-reenvio')->name('reenviar');
        Route::get('/nueva', 'nueva')->name('nueva');
        Route::put('/nueva', 'guardar')->middleware('throttle:10,1,recuperar-nueva')->name('guardar');
        Route::get('/listo', 'listo')->name('listo');
    });
});

// Cerrar sesión: es POST (formulario con @csrf) para que otra página no pueda cerrarla a escondidas
Route::post('/logout', [LoginController::class, 'logout'])->name('logout');

// Mi perfil: igual para todos los roles (cada quien sólo ve y cambia lo suyo)
Route::middleware('auth')->group(function () {
    Route::get('/perfil', [PerfilController::class, 'index'])->name('perfil');
    Route::put('/perfil/datos', [PerfilController::class, 'datos'])->name('perfil.datos');
    Route::put('/perfil/contrasena', [PerfilController::class, 'contrasena'])->name('perfil.contrasena');
    Route::post('/perfil/foto', [PerfilController::class, 'foto'])->name('perfil.foto');
    Route::delete('/perfil/foto', [PerfilController::class, 'quitarFoto'])->name('perfil.foto.quitar');

    // Ayuda: guías y preguntas frecuentes de cada rol (App\Support\Ayuda)
    Route::get('/ayuda', [AyudaController::class, 'index'])->name('ayuda');
});

// ---------- Administrador y Gerente: las MISMAS pantallas con menú lateral ----------
/*
    Se registran dos veces: /administrador/... (rutas "administrador.*") y /gerente/... ("gerente.*").
    Lo que cada rol puede hacer lo decide su permiso (tabla rolPermisos): por ejemplo, el gerente
    no tiene "usuarios.gestionar" ni "configuracion.editar", así que esas pantallas no le abren.
    Las vistas arman sus enlaces con App\Support\Ruta::a('ventas.index'), que usa la carpeta actual.
*/
$pantallasConMenuLateral = function () {
    Route::get('/', [InicioAdministrador::class, 'index'])->name('inicio');

    // Productos: cada acción revisa además el permiso del rol (tabla rolPermisos)
    // Solicitudes del almacenista (ediciones y eliminaciones que guardó sin autorización)
    Route::middleware('permiso:solicitudes.autorizar')->group(function () {
        Route::get('/productos/solicitudes', [SolicitudInventarioController::class, 'index'])->name('productos.solicitudes');
        Route::patch('/productos/solicitudes/{solicitud}/aprobar', [SolicitudInventarioController::class, 'aprobar'])->name('productos.solicitudes.aprobar');
        Route::patch('/productos/solicitudes/{solicitud}/rechazar', [SolicitudInventarioController::class, 'rechazar'])->name('productos.solicitudes.rechazar');
    });
    Route::get('/productos', [ProductoController::class, 'index'])
        ->middleware('permiso:productos.consultar')->name('productos.index');
    Route::post('/productos', [ProductoController::class, 'store'])
        ->middleware('permiso:productos.gestionar')->name('productos.store');
    Route::put('/productos/{producto}', [ProductoController::class, 'update'])
        ->middleware('permiso:productos.gestionar')->name('productos.update');
    Route::patch('/productos/{producto}/desactivar', [ProductoController::class, 'desactivar'])
        ->middleware('permiso:productos.desactivar')->name('productos.desactivar');
    Route::patch('/productos/{producto}/reactivar', [ProductoController::class, 'reactivar'])
        ->middleware('permiso:productos.desactivar')->name('productos.reactivar');

    // Ajuste de stock (entrada / egreso) de un producto
    Route::get('/productos/{producto}/ajuste', [AjusteStockController::class, 'create'])
        ->middleware('permiso:inventario.ajustar')->name('productos.ajuste');
    Route::post('/productos/{producto}/ajuste', [AjusteStockController::class, 'store'])
        ->middleware('permiso:inventario.ajustar')->name('productos.ajuste.store');

    // Ventas: registrar, ticket y cotizaciones
    Route::middleware('permiso:ventas.registrar')->group(function () {
        Route::get('/ventas', [VentaController::class, 'index'])->name('ventas.index');
        Route::post('/ventas', [VentaController::class, 'store'])->name('ventas.store');
        Route::get('/ventas/buscar-clientes', [VentaController::class, 'buscarClientes'])->name('ventas.buscarClientes');
        Route::get('/ventas/buscar-productos', [VentaController::class, 'buscarProductos'])->name('ventas.buscarProductos');
        Route::post('/ventas/cotizacion/vista', [VentaController::class, 'vistaCotizacion'])->name('ventas.cotizacion.vista');
        // Cotizar: sin límite de existencias, sólo con los botones de cotización
        Route::get('/ventas/cotizar', [VentaController::class, 'cotizar'])->name('ventas.cotizar');
    });
    Route::get('/ventas/consultar', [VentaController::class, 'consultar'])
        ->middleware('permiso:ventas.consultar')->name('ventas.consultar');
    // Imprimir mis ventas del día (para el corte; lo autoriza un gerente o administrador)
    Route::post('/ventas/del-dia', [VentaController::class, 'ventasDelDia'])
        ->middleware('permiso:ventas.consultar')->name('ventas.delDia');
    Route::post('/ventas/{venta}/abono', [VentaController::class, 'abonar'])
        ->middleware('permiso:pagos.registrar')->name('ventas.abono');
    Route::get('/ventas/cotizaciones', [VentaController::class, 'cotizaciones'])
        ->middleware('permiso:pedidos.gestionar')->name('ventas.cotizaciones');
    // Cortes de caja de todas las cajas: las abiertas ahora y los cortes hechos (sólo consulta)
    Route::get('/ventas/cortes', [\App\Http\Controllers\Administrador\CorteCajaController::class, 'index'])
        ->middleware('permiso:solicitudes.autorizar')->name('ventas.cortes');
    Route::get('/ventas/cortes/{turno}/comprobante', [\App\Http\Controllers\Administrador\CorteCajaController::class, 'comprobante'])
        ->middleware('permiso:solicitudes.autorizar')->name('ventas.cortes.comprobante');
    // Pedidos que mandan los vendedores a caja: cobrarlos aquí mismo o cancelarlos
    Route::get('/ventas/pedidos', [VentaController::class, 'pedidos'])
        ->middleware('permiso:pedidos.gestionar')->name('ventas.pedidos');
    Route::patch('/ventas/pedidos/{pedido}/cancelar', [VentaController::class, 'cancelarPedido'])
        ->middleware('permiso:pedidos.gestionar')->name('ventas.pedidos.cancelar');
    Route::patch('/ventas/{venta}/cancelar', [VentaController::class, 'cancelar'])
        ->middleware('permiso:ventas.cancelar')->name('ventas.cancelar');
    // Devoluciones (regresan dinero: piden autorización y el permiso de cancelar ventas)
    Route::post('/ventas/{venta}/devolucion', [DevolucionVentaController::class, 'store'])
        ->middleware('permiso:ventas.cancelar')->name('ventas.devolucion');
    Route::get('/ventas/devoluciones/{solicitud}/comprobante', [DevolucionVentaController::class, 'comprobante'])
        ->middleware('permiso:ventas.consultar')->name('ventas.devolucion.comprobante');

    // Editar una venta por solicitud (la acepta un gerente o administrador)
    Route::put('/ventas/{venta}/editar', [SolicitudVentaController::class, 'editar'])
        ->middleware('permiso:ventas.solicitarEdicion')->name('ventas.editar');
    Route::middleware('permiso:solicitudes.autorizar')->group(function () {
        Route::get('/ventas/solicitudes', [SolicitudVentaController::class, 'index'])->name('ventas.solicitudes');
        Route::patch('/ventas/solicitudes/{solicitud}/aprobar', [SolicitudVentaController::class, 'aprobar'])->name('ventas.solicitudes.aprobar');
        Route::patch('/ventas/solicitudes/{solicitud}/rechazar', [SolicitudVentaController::class, 'rechazar'])->name('ventas.solicitudes.rechazar');
    });
    Route::get('/ventas/{venta}/ticket', [VentaController::class, 'ticket'])
        ->middleware('permiso:ventas.consultar')->name('ventas.ticket');
    Route::post('/ventas/cotizaciones', [VentaController::class, 'guardarCotizacion'])
        ->middleware('permiso:pedidos.gestionar')->name('ventas.cotizacion.store');
    Route::get('/ventas/cotizaciones/{pedido}', [VentaController::class, 'cotizacion'])
        ->middleware('permiso:pedidos.gestionar')->name('ventas.cotizacion');

    // Alertas: stock bajo e incidencias
    Route::middleware('permiso:solicitudes.autorizar')->group(function () {
        Route::get('/alertas', [AlertaController::class, 'stock'])->name('alertas.index');
        Route::get('/alertas/incidencias', [AlertaController::class, 'incidencias'])->name('alertas.incidencias');
        Route::patch('/alertas/incidencias/{incidencia}/revision', [AlertaController::class, 'enRevision'])->name('alertas.incidencias.revision');
        Route::patch('/alertas/incidencias/{incidencia}/resolver', [AlertaController::class, 'resolver'])->name('alertas.incidencias.resolver');
    });
    Route::post('/alertas/incidencias', [AlertaController::class, 'registrar'])
        ->middleware('permiso:incidencias.reportar')->name('alertas.incidencias.store');

    // Configuración: cada sección se guarda aparte
    Route::middleware('permiso:configuracion.editar')->group(function () {
        Route::get('/configuracion', [ConfiguracionController::class, 'index'])->name('configuracion.index');
        Route::put('/configuracion/tienda', [ConfiguracionController::class, 'tienda'])->name('configuracion.tienda');
        Route::put('/configuracion/inventario', [ConfiguracionController::class, 'inventario'])->name('configuracion.inventario');
        Route::put('/configuracion/ventas', [ConfiguracionController::class, 'ventas'])->name('configuracion.ventas');
        // Permisos de descuento: hasta qué % da descuento cada tipo de usuario sin pedir autorización
        Route::get('/configuracion/descuentos', [ConfiguracionController::class, 'descuentos'])->name('configuracion.descuentos');
        Route::put('/configuracion/descuentos', [ConfiguracionController::class, 'guardarDescuentos'])->name('configuracion.descuentos.guardar');
        Route::put('/configuracion/notificaciones', [ConfiguracionController::class, 'notificaciones'])->name('configuracion.notificaciones');
        Route::post('/configuracion/notificaciones/prueba', [ConfiguracionController::class, 'pruebaNotificaciones'])
            ->middleware('throttle:5,1')->name('configuracion.notificaciones.prueba');
        Route::put('/configuracion/seguridad', [ConfiguracionController::class, 'seguridad'])->name('configuracion.seguridad');

        // Catálogos: categorías, marcas, unidades de medida, vehículos y motivos (se agregan, renombran, desactivan)
        Route::get('/configuracion/catalogos', [CatalogoController::class, 'index'])->name('configuracion.catalogos');
        Route::post('/configuracion/catalogos/{catalogo}', [CatalogoController::class, 'store'])->name('configuracion.catalogos.store');
        Route::put('/configuracion/catalogos/{catalogo}/{id}', [CatalogoController::class, 'update'])->whereNumber('id')->name('configuracion.catalogos.update');
        Route::patch('/configuracion/catalogos/{catalogo}/{id}/estado', [CatalogoController::class, 'estado'])->whereNumber('id')->name('configuracion.catalogos.estado');
    });

    // Clientes
    Route::get('/clientes', [ClienteController::class, 'index'])
        ->middleware('permiso:clientes.gestionar')->name('clientes.index');
    Route::post('/clientes', [ClienteController::class, 'store'])
        ->middleware('permiso:clientes.gestionar')->name('clientes.store');
    Route::put('/clientes/{cliente}', [ClienteController::class, 'update'])
        ->middleware('permiso:clientes.gestionar')->name('clientes.update');
    Route::patch('/clientes/{cliente}/desactivar', [ClienteController::class, 'desactivar'])
        ->middleware('permiso:clientes.desactivar')->name('clientes.desactivar');
    Route::patch('/clientes/{cliente}/reactivar', [ClienteController::class, 'reactivar'])
        ->middleware('permiso:clientes.desactivar')->name('clientes.reactivar');

    // Usuarios (trabajadores que inician sesión)
    Route::get('/usuarios', [UsuarioController::class, 'index'])
        ->middleware('permiso:usuarios.gestionar')->name('usuarios.index');
    Route::post('/usuarios', [UsuarioController::class, 'store'])
        ->middleware('permiso:usuarios.gestionar')->name('usuarios.store');
    Route::put('/usuarios/{usuario}', [UsuarioController::class, 'update'])
        ->middleware('permiso:usuarios.gestionar')->name('usuarios.update');
    Route::patch('/usuarios/{usuario}/desactivar', [UsuarioController::class, 'desactivar'])
        ->middleware('permiso:usuarios.gestionar')->name('usuarios.desactivar');
    Route::patch('/usuarios/{usuario}/reactivar', [UsuarioController::class, 'reactivar'])
        ->middleware('permiso:usuarios.gestionar')->name('usuarios.reactivar');
};

Route::middleware('rol:' . Trabajador::ROL_ADMINISTRADOR)
    ->prefix('administrador')->name('administrador.')
    ->group($pantallasConMenuLateral);

Route::middleware('rol:' . Trabajador::ROL_GERENTE)
    ->prefix('gerente')->name('gerente.')
    ->group($pantallasConMenuLateral);

// ---------- Cajero ----------
/*
    Pantallas con barra superior (sin menú lateral). Ya NO vende directo ni cotiza (cambios del
    sistema, parte cinco): sólo cobra los pedidos de los vendedores. Para cobrar
    primero abre su turno de caja (middleware "turno"). Sólo hace pagos directos:
    descuentos, saldo pendiente, abonos, devoluciones y cancelaciones los autoriza un gerente
    o administrador. Algunas rutas se llaman igual que las del administrador (cajero.ventas.abono...)
    para reusar sus ventanas (App\Support\Ruta).
*/
Route::middleware('rol:' . Trabajador::ROL_CAJERO)
    ->prefix('cajero')->name('cajero.')
    ->group(function () {
        // Inicio: "Abrir turno" si no lo ha abierto; si ya lo abrió, lo manda a «Pedidos» (su pantalla principal)
        Route::get('/', [InicioCajero::class, 'index'])->name('inicio');
        Route::post('/turno', [TurnoCajero::class, 'abrir'])->name('turno.abrir');

        Route::middleware('turno')->group(function () {
            // Corte de caja: cuenta, compara con lo esperado y cierra el turno
            Route::get('/corte', [CorteCajero::class, 'index'])->name('corte.index');
            Route::post('/corte', [CorteCajero::class, 'store'])->name('corte.store');

            // Ventas: consultar, abonar (con autorización), devolución y cancelar (con autorización)
            Route::get('/ventas', [VentaCajero::class, 'consultar'])->name('ventas.consultar');
            Route::post('/ventas/{venta}/abono', [VentaCajero::class, 'abonar'])->name('ventas.abono');
            Route::post('/ventas/{venta}/devolucion', [DevolucionCajero::class, 'store'])->name('ventas.devolucion');

            // Devoluciones que mandan los vendedores: el cajero las termina (con autorización) o las rechaza
            Route::get('/devoluciones', [DevolucionPendienteCajero::class, 'index'])->name('devoluciones.index');
            Route::post('/devoluciones/{solicitud}/registrar', [DevolucionPendienteCajero::class, 'registrar'])->name('devoluciones.registrar');
            Route::post('/devoluciones/{solicitud}/rechazar', [DevolucionPendienteCajero::class, 'rechazar'])->name('devoluciones.rechazar');
            Route::patch('/ventas/{venta}/cancelar', [VentaCajero::class, 'cancelar'])->name('ventas.cancelar');

            // Pedidos que arman los vendedores: ver, editar antes de cobrar, cobrar o cancelar
            Route::get('/pedidos', [PedidoCajero::class, 'index'])->name('pedidos.index');
            Route::get('/pedidos/{pedido}/editar', [PedidoCajero::class, 'edit'])->name('pedidos.edit');
            Route::put('/pedidos/{pedido}', [PedidoCajero::class, 'update'])->name('pedidos.update');
            Route::get('/pedidos/{pedido}/cobrar', [PedidoCajero::class, 'cobrar'])->name('pedidos.cobrar');
            Route::post('/pedidos/{pedido}/cobrar', [PedidoCajero::class, 'pagar'])->name('pedidos.pagar');
            Route::patch('/pedidos/{pedido}/cancelar', [PedidoCajero::class, 'cancelar'])->name('pedidos.cancelar');

            Route::get('/buscar-clientes', [PedidoCajero::class, 'buscarClientes'])->name('buscarClientes');
            Route::get('/buscar-productos', [PedidoCajero::class, 'buscarProductos'])->name('buscarProductos');
            Route::post('/clientes', [ClienteCajero::class, 'store'])->name('clientes.store');
        });

        // Imprimir mis ventas del día (con autorización; no necesita turno abierto)
        Route::post('/ventas/del-dia', [VentaCajero::class, 'ventasDelDia'])->name('ventas.delDia');

        // Consultar productos (sólo ver; la ventana lo pide sin salir de la pantalla)
        Route::get('/productos', [ProductoCajero::class, 'consultar'])->name('productos.consultar');

        // Reimprimir (no necesitan turno abierto)
        Route::get('/cortes/{turno}', [CorteCajero::class, 'comprobante'])->name('corte.comprobante');
        Route::get('/ventas/{venta}/ticket', [PedidoCajero::class, 'ticket'])->name('ventas.ticket');
        Route::get('/ventas/devoluciones/{solicitud}/comprobante', [DevolucionCajero::class, 'comprobante'])->name('ventas.devolucion.comprobante');
        Route::get('/pedidos/{pedido}/cancelacion', [PedidoCajero::class, 'comprobanteCancelacion'])->name('pedidos.cancelacion');
    });

// ---------- Vendedor ----------
/*
    El vendedor NO cobra: arma pedidos y los manda a caja, y hace cotizaciones.
    Descuentos: con autorización de un gerente o administrador. Sólo ve lo suyo.
    Algunas rutas se llaman igual que las del administrador (vendedor.ventas.cotizacion...) para
    reusar sus pantallas de impresión (App\Support\Ruta).
*/
Route::middleware('rol:' . Trabajador::ROL_VENDEDOR)
    ->prefix('vendedor')->name('vendedor.')
    ->group(function () {
        // Menú principal: sus pedidos
        Route::get('/', [InicioVendedor::class, 'index'])->name('inicio');

        // Registrar / editar / cancelar pedidos (se mandan a caja)
        Route::get('/pedidos/nuevo', [PedidoVendedor::class, 'create'])->name('pedidos.create');
        Route::post('/pedidos', [PedidoVendedor::class, 'store'])->name('pedidos.store');
        Route::get('/pedidos/{pedido}/editar', [PedidoVendedor::class, 'edit'])->name('pedidos.edit');
        Route::put('/pedidos/{pedido}', [PedidoVendedor::class, 'update'])->name('pedidos.update');
        Route::patch('/pedidos/{pedido}/cancelar', [PedidoVendedor::class, 'cancelar'])->name('pedidos.cancelar');

        // Solicitudes sobre pedidos ya cobrados (las decide un gerente o administrador)
        Route::get('/solicitudes', [SolicitudVendedor::class, 'index'])->name('solicitudes.index');
        Route::post('/ventas/{venta}/devolucion', [SolicitudVendedor::class, 'devolucion'])->name('ventas.devolucion');
        Route::patch('/ventas/{venta}/cancelar', [SolicitudVendedor::class, 'cancelacion'])->name('ventas.cancelar');

        // Cotizaciones (sin permiso; con descuento, con autorización)
        Route::get('/cotizaciones', [VentaVendedor::class, 'cotizaciones'])->name('ventas.cotizaciones');
        Route::get('/cotizar', [VentaVendedor::class, 'cotizar'])->name('ventas.cotizar');
        Route::post('/cotizaciones', [VentaVendedor::class, 'guardarCotizacion'])->name('ventas.cotizacion.store');
        Route::post('/cotizaciones/vista', [VentaVendedor::class, 'vistaCotizacion'])->name('ventas.cotizacion.vista');
        Route::get('/cotizaciones/{pedido}', [VentaVendedor::class, 'cotizacion'])->name('ventas.cotizacion');

        // Buscadores, cliente rápido y consultar productos
        Route::get('/buscar-clientes', [PedidoVendedor::class, 'buscarClientes'])->name('buscarClientes');
        Route::get('/buscar-productos', [PedidoVendedor::class, 'buscarProductos'])->name('buscarProductos');
        Route::post('/clientes', [ClienteVendedor::class, 'store'])->name('clientes.store');
        Route::get('/productos', [ProductoVendedor::class, 'consultar'])->name('productos.consultar');
    });

// ---------- Almacenista ----------
/*
    Su menú principal es el inventario. Registra productos nuevos (el mismo código del
    administrador guarda). Editar y eliminar piden motivo y autorización, o quedan como solicitud.
    "productos.index" es el mismo inventario: así el código compartido regresa aquí con
    App\Support\Ruta::a('productos.index').
*/
Route::middleware('rol:' . Trabajador::ROL_ALMACENISTA)
    ->prefix('almacenista')->name('almacenista.')
    ->group(function () {
        Route::get('/', [InicioAlmacenista::class, 'index'])->name('inicio');
        Route::get('/inventario', [InicioAlmacenista::class, 'index'])->name('productos.index');

        Route::get('/productos/nuevo', [ProductoAlmacenista::class, 'create'])->name('productos.create');
        Route::post('/productos', [ProductoAlmacenista::class, 'store'])->name('productos.store');

        // Editar (3 pasos) y eliminar (3 pasos): con autorización en el momento o como solicitud
        Route::get('/productos/{producto}/editar', [ProductoAlmacenista::class, 'edit'])->name('productos.edit');
        Route::put('/productos/{producto}', [ProductoAlmacenista::class, 'cambiar'])->name('productos.update');
        Route::patch('/productos/{producto}/eliminar', [ProductoAlmacenista::class, 'eliminar'])->name('productos.eliminar');

        // Ajuste de stock: la pantalla del administrador; los egresos piden autorización
        Route::get('/ajustes', [AjusteAlmacenista::class, 'elegir'])->name('ajustes.index');
        Route::get('/productos/{producto}/ajuste', [AjusteAlmacenista::class, 'create'])->name('productos.ajuste');
        Route::post('/productos/{producto}/ajuste', [AjusteAlmacenista::class, 'store'])->name('productos.ajuste.store');

        // Incidencias: desde el inventario (con autorización o como solicitud) y la lista de Alertas (sólo ver)
        Route::post('/productos/{producto}/incidencia', [IncidenciaAlmacenista::class, 'store'])->name('productos.incidencia');
        Route::get('/incidencias', [AlertaController::class, 'incidencias'])->name('alertas.incidencias');
        Route::post('/incidencias', [AlertaController::class, 'registrar'])->name('alertas.incidencias.store');
        Route::patch('/incidencias/{incidencia}/resolver', [IncidenciaAlmacenista::class, 'resolver'])->name('alertas.incidencias.resolver');
        Route::get('/buscar-productos', [VentaController::class, 'buscarProductos'])->name('ventas.buscarProductos');

        // Pedidos pendientes de surtir: vendedor → almacén (aquí) → caja
        Route::get('/pedidos', [PedidoAlmacenista::class, 'index'])->name('pedidos.index');
        // Cuántos pedidos esperan y cuál es el último (lo pregunta avisoPedidos.js cada 20 segundos)
        Route::get('/pedidos/pendientes', [PedidoAlmacenista::class, 'pendientes'])->name('pedidos.pendientes');
        Route::patch('/pedidos/{pedido}/surtir', [PedidoAlmacenista::class, 'surtir'])->name('pedidos.surtir');
        Route::patch('/pedidos/{pedido}/cancelar', [PedidoAlmacenista::class, 'cancelar'])->name('pedidos.cancelar');

        // Consultar solicitudes: las suyas; un gerente o administrador puede autorizarlas aquí
        Route::get('/solicitudes', [SolicitudAlmacenista::class, 'index'])->name('solicitudes.index');
        Route::patch('/solicitudes/{solicitud}/autorizar', [SolicitudAlmacenista::class, 'autorizar'])->name('solicitudes.autorizar');
    });

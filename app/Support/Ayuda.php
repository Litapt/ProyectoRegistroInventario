<?php

namespace App\Support;

use App\Models\Trabajador;

/*
    Textos de la página "Ayuda" (botón "Ayuda" de la barra de arriba). Cada rol ve SUS guías
    (paso a paso de lo que hace todos los días) y sus preguntas frecuentes, más las que son
    iguales para todos. Para cambiar un texto, se cambia aquí; no está en la base de datos.

    Cada guía: ['titulo' => ..., 'resumen' => ..., 'pasos' => [...]]
    Cada pregunta: ['pregunta' => ..., 'respuesta' => ...]
*/
class Ayuda
{
    public static function paraRol(string $rol): array
    {
        $deRol = match ($rol) {
            Trabajador::ROL_ADMINISTRADOR => self::administrador(),
            Trabajador::ROL_GERENTE => self::gerente(),
            Trabajador::ROL_CAJERO => self::cajero(),
            Trabajador::ROL_VENDEDOR => self::vendedor(),
            Trabajador::ROL_ALMACENISTA => self::almacenista(),
            default => ['intro' => '', 'guias' => [], 'preguntas' => []],
        };

        $deRol['preguntas'] = array_merge($deRol['preguntas'], self::preguntasDeTodos());

        return $deRol;
    }

    /* El camino de un pedido: lo ven el vendedor, el almacenista, el cajero y los jefes */
    private const CAMINO_PEDIDO = [
        'titulo' => 'El camino de un pedido',
        'resumen' => 'Vendedor → almacén → caja.',
        'pasos' => [
            'El vendedor arma el pedido con lo que pide el cliente y lo manda al almacén.',
            'El almacenista lo ve en «Pedidos», junta las piezas (el detalle dice dónde están) y lo entrega a caja.',
            'El cajero lo ve en «Pendientes de cobrar», con el nombre de quien lo surtió, y lo cobra.',
            'El inventario se descuenta hasta que se cobra.',
        ],
    ];

    private static function administrador(): array
    {
        return [
            'intro' => 'Tienes acceso a todo: ventas, clientes, productos e inventario, alertas, usuarios y configuración.',
            'guias' => [
                [
                    'titulo' => 'Dar de alta a un trabajador',
                    'resumen' => 'Usuarios → Registrar usuario.',
                    'pasos' => [
                        'Entra a Usuarios y presiona «Registrar usuario».',
                        'Escribe sus datos y elige su rol (gerente, cajero, vendedor o almacenista).',
                        'Dale su correo y su contraseña; la puede cambiar después en «Mi perfil».',
                        'Si deja de trabajar, desactívalo: no se borra su historial.',
                    ],
                ],
                [
                    'titulo' => 'Registrar o editar un producto',
                    'resumen' => 'Productos → Registrar nuevo / Editar.',
                    'pasos' => [
                        'En Productos, «Registrar nuevo» pide código, nombre, categoría, marca, precios, stock inicial, unidad de medida y ubicación (en tres partes: zona, anaquel y rack).',
                        'La unidad dice en qué se cuenta: pieza (pza), juego (jgo), par, litro (L)… Si no eliges, queda como pieza.',
                        'Agrega los vehículos compatibles (si no tiene, se muestra como «Universal») y la foto.',
                        'Para cambiar el stock no edites el producto: usa «Ajuste de stock» (entrada o egreso con motivo).',
                    ],
                ],
                [
                    'titulo' => 'Buscar un producto',
                    'resumen' => 'Productos o Ventas → Registrar venta.',
                    'pasos' => [
                        'En Productos busca por nombre o código y filtra por categoría, marca, vehículo o estado del stock.',
                        'Para venderlo, en Ventas → Registrar venta escribe en «Buscar producto» y agrégalo al carrito.',
                    ],
                ],
                [
                    'titulo' => 'Autorizar lo que te piden',
                    'resumen' => 'Solicitudes de ventas, de inventario e incidencias.',
                    'pasos' => [
                        '«Solicitudes» (menú lateral): cancelaciones y ediciones de ventas que piden otros trabajadores; arriba, «Productos» muestra las ediciones y eliminaciones de productos que guardó el almacenista. Las devoluciones que piden los vendedores las termina el cajero en caja (con tu autorización).',
                        'Productos → Solicitudes: ediciones y eliminaciones de productos que guardó el almacenista.',
                        'Alertas → Incidencias: piezas dañadas o con problemas. Al resolver decides cuántas dar de baja.',
                        'Si estás junto a alguien, también puedes autorizar en su pantalla con tu correo y contraseña.',
                    ],
                ],
                self::CAMINO_PEDIDO,
                [
                    'titulo' => 'Datos de la tienda y del ticket',
                    'resumen' => 'Configuración.',
                    'pasos' => [
                        'En Configuración pon el nombre, RFC, dirección, teléfono y logo: salen en los tickets.',
                        'Ahí también se cambia el IVA, el stock mínimo general, el fondo de caja y los minutos para cerrar la sesión sola.',
                    ],
                ],
                [
                    'titulo' => 'Categorías, marcas, unidades, vehículos y motivos',
                    'resumen' => 'Configuración → Inventario → Administrar catálogos.',
                    'pasos' => [
                        'Agrega o cambia el nombre de las categorías, las marcas de refacciones, las unidades de medida y las marcas y modelos de vehículo.',
                        'En «Motivos» están las listas de devolución, cancelación, ajuste de stock, incidencia y edición de producto (los motivos que elige el almacenista al editar).',
                        'Nada se borra: si desactivas algo, ya no sale en las listas, pero lo que ya lo usa lo conserva.',
                    ],
                ],
                [
                    'titulo' => 'Avisos de stock por correo',
                    'resumen' => 'Configuración → Notificaciones.',
                    'pasos' => [
                        'Activa «Alertas de stock bajo» y «Notificaciones por correo», escribe el correo y presiona «Guardar cambios».',
                        'Presiona «Mandar correo de prueba» para comprobar que sí llega (revisa también la carpeta de spam).',
                        'Desde entonces, cuando un producto llega a su mínimo o se agota, te llega un correo. No se repite mientras siga abajo.',
                    ],
                ],
                [
                    'titulo' => 'Permisos de descuento',
                    'resumen' => 'Configuración → Ventas → Configurar descuentos.',
                    'pasos' => [
                        'Pon el descuento máximo que pueden dar el vendedor y el gerente sin pedir permiso.',
                        'Si el vendedor pasa de su límite, lo autoriza un gerente o un administrador; si el gerente pasa del suyo, sólo un administrador.',
                        'Tú, como administrador, no tienes límite.',
                    ],
                ],
            ],
            'preguntas' => [
                ['pregunta' => '¿Puedo borrar un producto o un usuario?', 'respuesta' => 'No se borran: se desactivan. Así no se pierde el historial de ventas y movimientos, y se pueden volver a activar.'],
                ['pregunta' => '¿Cómo hago una cotización?', 'respuesta' => 'En Ventas → «Cotizar». Ahí no hay límite de existencias: puedes cotizar más piezas de las que hay y productos agotados. «Mostrar cotización» sólo la imprime; «Convertir a cotización» la guarda con folio. Para cobrarla, todos sus productos deben tener existencias suficientes.'],
                ['pregunta' => '¿Hasta cuándo se puede devolver o cancelar una venta?', 'respuesta' => 'Hasta 30 días después de la venta (el administrador lo cambia en Configuración → Ventas). Pasado ese plazo, los botones «Devolución» y «Cancelar» se ven apagados y nadie puede hacerlo.'],
                ['pregunta' => '¿Cuánto debe pagar un cliente que «paga una parte»?', 'respuesta' => 'Por lo menos el 15 % del total; el resto queda a su cuenta y lo va abonando.'],
                ['pregunta' => '¿Dónde salen los datos para que el cliente transfiera?', 'respuesta' => 'Al elegir «Transferencia» como método de pago aparecen el banco, el titular y el número de cuenta. El administrador los escribe en Configuración → Datos de la tienda.'],
                ['pregunta' => '¿Por qué me pregunta «Tienes un registro activo»?', 'respuesta' => 'Porque estabas llenando algo (una venta, un cliente, un producto…) y lo ibas a dejar. Si eliges salir, lo escrito se borra; si no, te quedas donde estabas.'],
                ['pregunta' => '¿Dónde veo quién hizo un cambio?', 'respuesta' => 'Cada movimiento guarda quién lo hizo y, si hizo falta, quién lo autorizó. Lo ves en el detalle de la venta, del ajuste o de la solicitud.'],
                ['pregunta' => '¿Cómo imprimo lo que vendí en el día?', 'respuesta' => 'En Ventas → Consultar ventas usa «Imprimir mis ventas del día». Lo autoriza un gerente o administrador con su correo y contraseña.'],
                ['pregunta' => '¿Qué contraseña le pongo a un usuario nuevo?', 'respuesta' => 'En la ventana de registrar usuario aprieta «Generar contraseña»: pone una al azar (letras, números y signos) en las dos casillas y la deja a la vista para que se la pases. Él la puede cambiar después en «Mi perfil».'],
                ['pregunta' => 'Un trabajador olvidó su contraseña', 'respuesta' => 'Él mismo la puede cambiar con «¿Olvidaste tu contraseña?» en el inicio de sesión (le llega un código a su correo). Si no le llega, en Usuarios edítalo y escríbele una contraseña nueva.'],
            ],
        ];
    }

    private static function gerente(): array
    {
        $guias = self::administrador()['guias'];
        // El gerente no da de alta usuarios ni entra a Configuración (ahí están también los catálogos)
        $guias = array_values(array_filter($guias, fn ($g) => !in_array($g['titulo'],
            ['Dar de alta a un trabajador', 'Datos de la tienda y del ticket', 'Categorías, marcas, unidades, vehículos y motivos'], true)));

        return [
            'intro' => 'Ves y autorizas lo que pasa en la tienda: ventas, clientes, pedidos, inventario y alertas.',
            'guias' => array_merge($guias, [[
                'titulo' => 'Autorizar en la pantalla de otro trabajador',
                'resumen' => 'Tu correo y tu contraseña, en el momento.',
                'pasos' => [
                    'Cuando un cajero, vendedor o almacenista necesite permiso (descuento, devolución, egreso, edición…), te pedirá tu correo y tu contraseña.',
                    'Escríbelos tú mismo en su pantalla: el cambio queda a tu nombre.',
                    'Si no estabas, lo pudo guardar como solicitud: la autorizas después desde tu panel o en su «Consultar solicitudes».',
                ],
            ]]),
            'preguntas' => [
                ['pregunta' => '¿Por qué no veo Usuarios o Configuración?', 'respuesta' => 'Esas secciones son sólo del administrador (en Configuración también están las categorías, marcas, unidades, vehículos y motivos).'],
            ],
        ];
    }

    private static function cajero(): array
    {
        return [
            'intro' => 'Cobras los pedidos que arman los vendedores (cuando el almacén ya los entregó) y haces el corte de caja. No vendes directo ni haces cotizaciones.',
            'guias' => [
                [
                    'titulo' => 'Abrir la caja',
                    'resumen' => 'Al empezar el día.',
                    'pasos' => [
                        'Al entrar te pide contar el fondo: escribe cuántos billetes y monedas hay.',
                        'Si no coincide con el fondo autorizado, el gerente o administrador pone su correo y contraseña, y tú escribes en «Observaciones» qué pasó.',
                        'Sin turno abierto no puedes cobrar ni hacer el corte.',
                        'Al abrirlo llegas a «Pedidos», tu pantalla principal.',
                    ],
                ],
                [
                    'titulo' => 'Cobrar un pedido del vendedor',
                    'resumen' => 'Pedidos → Pendientes de cobrar.',
                    'pasos' => [
                        'Sólo aparecen los que el almacenista ya entregó a caja («Surtió …»).',
                        'Los de la pestaña «En almacén» todavía no se pueden cobrar.',
                        'Presiona «Cobrar», elige la forma de pago y, en efectivo, escribe cuánto te dieron: el sistema calcula el cambio.',
                        'El total va en pesos completos: si salen 50 centavos o más sube al siguiente peso; si son menos, se quitan.',
                        'Al cobrar se imprime el ticket.',
                        'Si el cliente dejó una parte a crédito, el pedido sale en «Cobrados» como «Pendiente · Debe …» con el botón «Abonar».',
                    ],
                ],
                [
                    'titulo' => 'Terminar una devolución del vendedor',
                    'resumen' => 'Pedidos → Devoluciones.',
                    'pasos' => [
                        'El vendedor elige los productos que se devuelven y su motivo; la solicitud llega a la pestaña «Devoluciones».',
                        'Presiona «Revisar»: recibe las piezas y quita la palomita de las que llegaron dañadas (ésas no regresan al inventario).',
                        'El gerente o administrador escribe su correo y contraseña y presionas «Registrar devolución»: regresas el dinero que dice la ventana.',
                        'Si no procede, usa «Rechazar» y escribe por qué: el vendedor ve la respuesta.',
                    ],
                ],
                [
                    'titulo' => 'Consultar un producto',
                    'resumen' => 'Botón «Consultar productos» de la barra de arriba.',
                    'pasos' => [
                        'Abre una ventana sin salir de la pantalla en la que estás (por ejemplo, a medio cobro).',
                        'Busca por nombre o código y filtra por categoría, marca, vehículo o stock: ves precio, existencia con su unidad y vehículos.',
                        'Con «Anterior» y «Siguiente» pasas de página. Al cerrarla sigues donde estabas.',
                    ],
                ],
                [
                    'titulo' => 'Lo que necesita permiso',
                    'resumen' => 'Correo y contraseña del gerente o administrador.',
                    'pasos' => [
                        'Descuentos que no estén autorizados, dejar saldo pendiente, abonos (desde «Pedidos» → «Cobrados»), terminar las devoluciones de los vendedores y cancelar pedidos.',
                        'El gerente o el administrador escribe su correo y su contraseña en tu pantalla.',
                    ],
                ],
                [
                    'titulo' => 'Corte de caja',
                    'resumen' => 'Al terminar el turno.',
                    'pasos' => [
                        'Entra a «Hacer corte de caja» y cuenta el efectivo por billete y moneda.',
                        'Escribe lo que hay de cada forma de pago (tarjeta, transferencia…).',
                        'Si no cuadra, pide la autorización del gerente y escribe qué pasó.',
                        'Imprime el comprobante del corte.',
                    ],
                ],
                self::CAMINO_PEDIDO,
            ],
            'preguntas' => [
                ['pregunta' => '¿Puedo vender sin pedido o hacer cotizaciones?', 'respuesta' => 'No. Toda venta empieza con un pedido del vendedor, y las cotizaciones las hacen los vendedores, gerentes y administradores.'],
                ['pregunta' => '¿Por qué no veo las ventas de otros cajeros?', 'respuesta' => 'Cada cajero ve sólo sus ventas y los pedidos que cobró. Los gerentes y administradores ven todo.'],
                ['pregunta' => '¿Qué hago en «Ventas»?', 'respuesta' => 'Sólo consultas tus ventas, su estado y sus detalles («Ver»). Desde ahí no se imprimen tickets, no se abona ni se cancela.'],
                ['pregunta' => 'Me equivoqué en una venta, ¿qué hago?', 'respuesta' => 'Avísale al vendedor para que pida la devolución, o a un gerente o administrador para que la cancele.'],
            ],
        ];
    }

    private static function vendedor(): array
    {
        return [
            'intro' => 'Atiendes al cliente, armas su pedido y lo mandas al almacén. Tú no cobras: cobra la caja.',
            'guias' => [
                [
                    'titulo' => 'Registrar un pedido',
                    'resumen' => 'Registrar nuevo pedido → Mandar al almacén.',
                    'pasos' => [
                        'Busca los productos (puedes consultar precio, existencia y vehículos compatibles).',
                        'Elige al cliente o déjalo como «Público en general».',
                        'Presiona «Mandar al almacén». Dile al cliente que pase a caja con el folio.',
                    ],
                ],
                [
                    'titulo' => 'Consultar un producto',
                    'resumen' => 'Botón «Consultar productos» de la barra de arriba.',
                    'pasos' => [
                        'Abre una ventana sin salir de la pantalla: busca por nombre o código y filtra por categoría, marca, vehículo o stock.',
                        'Ves precio, existencia con su unidad (pza, jgo…) y para qué vehículos sirve.',
                        'Para agregarlo al pedido usa la caja «Buscar producto» de «Registrar pedido».',
                    ],
                ],
                [
                    'titulo' => 'Dar un descuento',
                    'resumen' => 'Hasta tu límite, sin permiso.',
                    'pasos' => [
                        'Escribe el descuento en el pedido. Junto al campo ves hasta cuánto puedes dar sin permiso.',
                        'Si pasas de tu límite, el gerente o el administrador pone su correo y su contraseña para autorizarlo.',
                    ],
                ],
                [
                    'titulo' => 'Editar o cancelar un pedido',
                    'resumen' => 'Mientras sigue «En almacén».',
                    'pasos' => [
                        'En «Mis pedidos» usa «Editar» o «Cancelar».',
                        'Cuando ya dice «En caja · por cobrar», el cambio lo hace el cajero.',
                    ],
                ],
                [
                    'titulo' => 'Pedir una devolución o cancelación',
                    'resumen' => 'De un pedido ya cobrado (dentro del plazo de días para devolver).',
                    'pasos' => [
                        'En «Mis pedidos», en un pedido cobrado, usa «Solicitar devolución»: ves los productos del pedido, marcas los que se devuelven y a cada uno le pones piezas y motivo.',
                        'La devolución se manda a CAJA: el cajero recibe las piezas y regresa el dinero (con la autorización del gerente).',
                        '«Solicitar cancelación» la acepta o la rechaza un gerente o administrador.',
                        'Cómo va cada una lo ves en «Consultar solicitudes».',
                    ],
                ],
                self::CAMINO_PEDIDO,
            ],
            'preguntas' => [
                ['pregunta' => '¿Puedo hacer cotizaciones?', 'respuesta' => 'Sí, en «Cotizar»: puedes poner más piezas de las que hay, y también productos agotados. Las guardadas están en «Cotizaciones»; el cliente puede regresar con el folio y la conviertes en pedido, siempre que haya existencias suficientes de todos sus productos.'],
                ['pregunta' => '¿Cuándo se descuenta el inventario?', 'respuesta' => 'Hasta que el cajero cobra el pedido. Mandarlo al almacén no descuenta nada.'],
            ],
        ];
    }

    private static function almacenista(): array
    {
        return [
            'intro' => 'Cuidas el inventario: registras productos, surtes los pedidos de los vendedores, ajustas el stock y reportas incidencias.',
            'guias' => [
                [
                    'titulo' => 'Surtir un pedido',
                    'resumen' => 'Pedidos → Entregar a caja.',
                    'pasos' => [
                        'En «Pedidos» están los que mandaron los vendedores; el más viejo va arriba.',
                        '«Ver detalles del pedido» dice qué piezas juntar, cuántas hay y en qué zona, anaquel y rack están.',
                        'Cuando las tengas, presiona «Entregar a caja». Si no alcanzan, avisa al vendedor o cancela el pedido con su motivo y la autorización de un gerente o administrador (su correo y contraseña).',
                    ],
                ],
                [
                    'titulo' => 'Registrar un producto nuevo',
                    'resumen' => 'Registrar nuevo producto.',
                    'pasos' => [
                        'Escribe código, nombre, categoría, marca, precios, stock inicial, stock mínimo y unidad de medida (pieza, juego…).',
                        'La ubicación va en tres partes: zona, anaquel y rack.',
                        'Agrega los vehículos compatibles y la foto.',
                    ],
                ],
                [
                    'titulo' => 'Editar o eliminar un producto',
                    'resumen' => '3 pasos: datos → motivo → autorización.',
                    'pasos' => [
                        'Desde el inventario usa «Editar» o «Eliminar» y escribe el motivo.',
                        'Si el gerente está contigo, pone su correo y su contraseña y se aplica ya.',
                        'Si no, usa «Guardar solicitud»: queda pendiente en «Consultar solicitudes».',
                    ],
                ],
                [
                    'titulo' => 'Ajustar el stock',
                    'resumen' => 'Entrada o egreso.',
                    'pasos' => [
                        'Usa «Ajustar stock» en la pieza o el botón «Registrar ajuste de stock».',
                        'Una entrada (llegó mercancía) se aplica de inmediato.',
                        'Un egreso (salen piezas) pide el correo y la contraseña del gerente o administrador.',
                    ],
                ],
                [
                    'titulo' => 'Reportar una incidencia',
                    'resumen' => 'Piezas dañadas o con problemas.',
                    'pasos' => [
                        'En la pieza usa «Incidencia»: tipo, cuántas piezas y prioridad. Qué pasó es opcional.',
                        '«Autorizar» (con el gerente) da de baja esas piezas en ese momento.',
                        '«Guardar solicitud» la manda al gerente y también queda en tus solicitudes.',
                        'Cuando el gerente esté contigo, la puede resolver en «Consultar solicitudes» o en «Administración de incidencias».',
                    ],
                ],
                self::CAMINO_PEDIDO,
            ],
            'preguntas' => [
                ['pregunta' => '¿Por qué no puedo editar una pieza?', 'respuesta' => 'Si dice «Edición pendiente» o «Eliminación pendiente», ya tiene una solicitud esperando. Cuando la resuelvan, se puede otra vez.'],
                ['pregunta' => '¿Qué es «Ver stock bajo»?', 'respuesta' => 'Deja sólo las piezas que tienen su stock mínimo o menos, para que sepas qué pedir.'],
                ['pregunta' => '¿«Eliminar» borra el producto?', 'respuesta' => 'No: lo desactiva. Ya no sale en el inventario ni se vende, y un administrador lo puede reactivar.'],
                ['pregunta' => '¿Cómo sé que llegó un pedido?', 'respuesta' => 'En tu inicio, el botón de pedidos pendientes se pone naranja y muestra cuántos hay. Además, cuando llega uno nuevo aparece una ventanita en la esquina con su folio y el botón «Ver pedidos». RADE revisa cada 20 segundos.'],
                ['pregunta' => '¿Por qué ya no sube el número de piezas de la incidencia?', 'respuesta' => 'Porque llegaste a las que hay en existencia: no se pueden reportar más piezas de las que hay. Abajo de la casilla te lo dice.'],
                ['pregunta' => 'Al editar, ¿tengo que escribir el motivo?', 'respuesta' => 'Elígelo de la lista. Si ninguno queda, escoge «Otro motivo» y escríbelo. La lista la arma el administrador.'],
            ],
        ];
    }

    private static function preguntasDeTodos(): array
    {
        return [
            ['pregunta' => '¿Cómo cambio mi contraseña o mi foto?', 'respuesta' => 'En el menú con tu nombre (arriba a la derecha) → «Mi perfil».'],
            ['pregunta' => 'Olvidé mi contraseña, ¿cómo entro?', 'respuesta' => 'En la pantalla de inicio de sesión aprieta «¿Olvidaste tu contraseña?», escribe tu correo y te llegará un código de 7 números (dura 10 minutos). Con él creas una contraseña nueva. Si no te llega, el administrador te la puede restablecer desde «Usuarios».'],
            ['pregunta' => '¿Cómo veo lo que escribo en la contraseña?', 'respuesta' => 'Pícale al ojo que está a la derecha de la casilla. Otra vez para ocultarla.'],
            ['pregunta' => '¿Por qué se cerró mi sesión y dice «otro dispositivo»?', 'respuesta' => 'Cada cuenta sólo puede estar abierta en un dispositivo a la vez. Si alguien entra con tu cuenta en otra computadora o celular, aquí se cierra. Si no fuiste tú, cambia tu contraseña en «Mi perfil» y avisa al administrador.'],
            ['pregunta' => '¿Dónde veo la foto de un producto?', 'respuesta' => 'Junto al nombre, en la lista de productos, en «Consultar productos», en el buscador de ventas y pedidos y en los detalles del pedido del almacén. Pícale a la foto para verla en grande (se cierra con Esc o con la X). Si sale una cajita gris, ese producto todavía no tiene foto: se la pone quien registra o edita el producto (PNG o JPG de hasta 5 MB).'],
            ['pregunta' => '¿Qué quieren decir «pza», «jgo», «L»…?', 'respuesta' => 'Es la unidad en la que se cuenta cada producto: pieza, juego, litro, par, kit… «4 jgo» son 4 juegos. La elige quien registra el producto.'],
            ['pregunta' => '¿Por qué se cerró mi sesión?', 'respuesta' => 'Por seguridad se cierra sola después de un rato sin usar el sistema. Vuelve a entrar con tu correo y tu contraseña.'],
            ['pregunta' => 'No se imprime el ticket, ¿qué hago?', 'respuesta' => 'Revisa que la impresora esté prendida y elegida en la ventana de imprimir del navegador. El ticket se puede volver a imprimir desde la venta.'],
            ['pregunta' => 'La pantalla se ve rara o no hace caso un botón', 'respuesta' => 'Presiona Ctrl + F5 para recargar la página completa. Si sigue igual, avisa al administrador.'],
        ];
    }
}

{{--
    Comprobante de devolución (se imprime directo con "Imprimir comprobante").
    Lleva TODOS los productos que se regresaron juntos (cambios del sistema, parte siete):
    $devoluciones = una o varias devoluciones de la misma venta (Solicitud::devolucionesDelMismoLote).
--}}
@extends('layouts.impresion')

@php
    $primera = $devoluciones->first();
@endphp

@section('titulo', 'Devolución ' . $primera->folio)
@section('ancho', '80mm')

@section('documento')
    @php
        $dinero = fn ($n) => \App\Models\Producto::formatoPrecio($n);
        $comentarios = $devoluciones->pluck('comentario')->filter()->unique();
    @endphp

    <div class="centro">
        <p class="tienda">{{ $tienda['nombre'] }}</p>
        @if ($tienda['rfc'])
            <div class="tenue">RFC {{ $tienda['rfc'] }}</div>
        @endif
        @if ($tienda['direccion'])
            <div class="tenue">{{ $tienda['direccion'] }}</div>
        @endif
        @if ($tienda['telefono'])
            <div class="tenue">Tel. {{ $tienda['telefono'] }}</div>
        @endif
        <p class="titulo-doc">COMPROBANTE DE DEVOLUCIÓN</p>
        @foreach ($devoluciones as $devolucion)
            <div class="negrita">{{ $devolucion->folio }}</div>
        @endforeach
        <div class="tenue">{{ ($primera->fechaResolucion ?? $primera->fechaSolicitud)->format('d/m/Y h:i a') }}</div>
    </div>

    <hr class="linea">
    <div>Venta: {{ $primera->venta?->folio }} ({{ $primera->venta?->fechaVenta?->format('d/m/Y') }})</div>
    <div>Cliente: {{ $primera->venta?->nombreCliente() }}</div>
    <div>Atendió: {{ $primera->solicitante?->nombreCompleto() }}</div>
    <div>Autorizó: {{ $primera->responsable?->nombreCompleto() }}</div>
    <hr class="linea">

    <table>
        <thead>
            <tr><th>Producto</th><th class="derecha">Cant.</th><th class="derecha">Importe</th></tr>
        </thead>
        <tbody>
            @foreach ($devoluciones as $devolucion)
                @php($datos = $devolucion->datosPropuestos ?? [])
                <tr>
                    <td>
                        {{ $devolucion->producto?->nombre }}
                        <div class="tenue">{{ $devolucion->producto?->codigoInterno }} · {{ $dinero($datos['precioUnitario'] ?? 0) }} c/u (sin IVA)</div>
                        <div class="tenue">Motivo: {{ $devolucion->motivoDe?->nombre }}</div>
                        <div class="tenue">{{ ($datos['regresaInventario'] ?? false) ? 'Las piezas regresaron al inventario' : 'Las piezas no regresaron al inventario (dañadas)' }}</div>
                    </td>
                    <td class="derecha">{{ $devolucion->cantidad }}</td>
                    <td class="derecha">{{ $dinero($devolucion->reembolso()) }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>

    <table class="totales" style="margin-top: 8px">
        <tr class="total"><td>REEMBOLSO</td><td class="derecha">{{ $dinero($devoluciones->sum(fn ($d) => $d->reembolso())) }}</td></tr>
    </table>

    @if ($comentarios->isNotEmpty())
        <hr class="linea">
        @foreach ($comentarios as $comentario)
            <div class="tenue">{{ $comentario }}</div>
        @endforeach
    @endif

    <p class="centro" style="margin-top: 32px">______________________<br>Firma del cliente</p>
@endsection

{{--
    Configuración → Ventas → «Permisos de descuento» (sólo el administrador; cambios del sistema, parte siete).
    Lo manda Administrador\ConfiguracionController@descuentos. Las reglas están en App\Support\LimiteDescuento:
      - Vendedor: hasta su límite aplica descuento solo; si pide más, lo autoriza un gerente o administrador.
      - Gerente: hasta su límite solo; si pide más, lo autoriza un administrador.
      - Administrador: sin límite. Cajero y almacenista no ponen descuentos.
--}}
@extends('layouts.panel')

@section('titulo', 'Permisos de descuento')
@section('menu', 'configuracion')

@push('estilos')
    <link rel="stylesheet" href="{{ asset('css/administrador/ventas.css') }}">
    <link rel="stylesheet" href="{{ asset('css/administrador/configuracion.css') }}">
@endpush

@section('pagina')
    <a href="{{ \App\Support\Ruta::a('configuracion.index') }}#ventas" class="btn-text d-inline-block mb-2">← Volver a Configuración</a>
    <div class="mb-4">
        <h1 class="page-heading m-0">Permisos de descuento</h1>
        <p class="page-description m-0 mt-1">Hasta qué porcentaje de descuento puede dar cada tipo de usuario sin pedir permiso. Si alguien quiere dar más, el sistema le pide la autorización.</p>
    </div>

    <section class="panel">
        <form method="post" action="{{ \App\Support\Ruta::a('configuracion.descuentos.guardar') }}" class="panel-body d-flex flex-column gap-3" novalidate data-validar>
            @csrf
            @method('PUT')

            @if ($errors->any())
                <div class="alert alert-danger mb-0" role="alert">
                    @foreach ($errors->all() as $error)
                        <div>{{ $error }}</div>
                    @endforeach
                </div>
            @endif

            <div class="table-responsive">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>Tipo de usuario</th>
                            <th>Descuento máximo sin autorización</th>
                            <th>Si quiere dar más, lo autoriza</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($limites as $rol => $limite)
                            <tr>
                                <td class="fw-semibold text-dark">{{ $limite['nombre'] }}</td>
                                <td>
                                    <div class="input-group" style="max-width: 10rem">
                                        <input type="number" id="limite{{ $rol }}" name="limites[{{ $rol }}]" min="0" max="100" step="0.01" inputmode="decimal" required
                                               value="{{ old('limites.' . $rol, rtrim(rtrim(number_format($limite['valor'], 2, '.', ''), '0'), '.')) }}"
                                               aria-label="Descuento máximo del {{ $limite['nombre'] }}"
                                               class="form-control input-app text-end @error('limites.' . $rol) is-invalid @enderror">
                                        <span class="input-group-text input-suffix">%</span>
                                    </div>
                                </td>
                                <td>{{ $rol === \App\Models\Trabajador::ROL_GERENTE ? 'Un administrador' : 'Un gerente o un administrador' }}</td>
                            </tr>
                        @endforeach
                        <tr>
                            <td class="fw-semibold text-dark">Administrador</td>
                            <td class="text-muted">Sin límite</td>
                            <td class="text-muted">—</td>
                        </tr>
                        <tr>
                            <td class="fw-semibold text-dark">Cajero y almacenista</td>
                            <td class="text-muted">No ponen descuentos</td>
                            <td class="text-muted">El cajero cobra el descuento que ya trae el pedido</td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <p class="field-help m-0">
                Ejemplo: si el vendedor tiene 5 %, un pedido con 5 % se manda solo; con 8 % le pide el correo y la contraseña de un gerente o administrador.
                Un gerente tampoco puede autorizar a otros un descuento mayor al suyo: ése lo autoriza un administrador.
            </p>

            <div class="config-pie">
                <button type="submit" class="btn-app btn-app-primary">Guardar permisos</button>
            </div>
        </form>
    </section>
@endsection

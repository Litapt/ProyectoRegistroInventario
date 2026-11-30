{{--
    Indicador de pasos (Figma: "1 Editar — 2 Motivo — 3 Autorización").
        @include('almacenista.pasos', ['pasos' => ['Editar', 'Motivo', 'Autorización']])
    javascript/almacenista/pasos.js marca el paso actual (is-actual) y los que ya pasaron (is-hecho).
--}}
<ol class="pasos" aria-label="Pasos">
    @foreach ($pasos as $i => $nombre)
        <li class="paso" data-paso-indicador="{{ $i + 1 }}">
            <span class="paso-numero" aria-hidden="true"><span class="paso-cifra">{{ $i + 1 }}</span></span>
            <span class="paso-nombre">{{ $nombre }}</span>
        </li>
    @endforeach
</ol>

{{-- php artisan down (mantenimiento) --}}
@include('errors.pagina', ['codigo' => 503, 'titulo' => 'Estamos en mantenimiento', 'texto' => 'El sistema se está actualizando. Vuelve a intentarlo en unos minutos.'])

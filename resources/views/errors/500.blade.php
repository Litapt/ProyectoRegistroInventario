{{-- Error del programa o de la base de datos. El detalle queda en storage/logs/laravel.log --}}
@include('errors.pagina', ['codigo' => 500, 'titulo' => 'Algo falló en el sistema', 'texto' => 'No es tu culpa. Vuelve a intentarlo en un momento; si sigue pasando, avisa al administrador y dile qué estabas haciendo. El detalle quedó guardado en storage/logs/laravel.log.'])

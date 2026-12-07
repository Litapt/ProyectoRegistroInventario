{{-- Muchos intentos en poco tiempo (throttle en routes/web.php) --}}
@include('errors.pagina', ['codigo' => 429, 'titulo' => 'Demasiados intentos', 'texto' => 'Se hicieron muchos intentos seguidos. Espera un minuto y vuelve a intentarlo.'])

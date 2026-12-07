{{-- El formulario se mandó con una sesión vieja (normalmente se regresa solo a la página con un aviso; ver bootstrap/app.php) --}}
@include('errors.pagina', ['codigo' => 419, 'titulo' => 'La página caducó', 'texto' => 'Estuvo abierta mucho tiempo sin usarse y, por seguridad, ya no se pudo guardar. Regresa, recarga la página y vuelve a intentarlo.'])

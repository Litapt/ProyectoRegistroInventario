{{-- Sin permiso (por ejemplo, un cajero que entra a una página del administrador) --}}
@include('errors.pagina', ['codigo' => 403, 'titulo' => 'No tienes permiso para ver esto', 'texto' => 'Esta parte del sistema es de otro rol o necesita un permiso que tu usuario no tiene. Si crees que debería dejarte, avisa al administrador.'])

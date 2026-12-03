<?php

namespace App\Http\Controllers\Ayuda;

use App\Http\Controllers\Controller;
use App\Models\Trabajador;
use App\Support\Ayuda;
use App\Support\Tienda;
use Illuminate\Http\Request;
use Illuminate\View\View;

/*
    "Ayuda" (botón de la barra de arriba). Una sola página para todos, pero cada rol ve sus guías
    y sus preguntas frecuentes (App\Support\Ayuda), y a quién acudir: los gerentes y
    administradores activos y los datos de la tienda.
*/
class AyudaController extends Controller
{
    public function index(Request $request): View
    {
        $yo = $request->user();

        return view('ayuda.index', [
            'yo' => $yo,
            'ayuda' => Ayuda::paraRol($yo->nombreRol()),
            // Administrador y gerente tienen menú lateral; los demás, sólo barra de arriba
            'layout' => in_array($yo->nombreRol(), [Trabajador::ROL_ADMINISTRADOR, Trabajador::ROL_GERENTE], true)
                ? 'layouts.panel' : 'layouts.barraSuperior',
            'contactos' => Trabajador::with('rol')->where('activo', true)
                ->whereHas('rol', fn ($q) => $q->whereIn('nombre', [Trabajador::ROL_GERENTE, Trabajador::ROL_ADMINISTRADOR]))
                ->where('idTrabajador', '!=', $yo->idTrabajador)
                ->orderBy('nombres')->get(),
            'tienda' => Tienda::datos(),
        ]);
    }
}

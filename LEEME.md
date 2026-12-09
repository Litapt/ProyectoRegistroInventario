# Parte 21 · El botón "Ayuda" del inicio de sesión

**El problema:** en la pantalla de inicio de sesión, el botón **Ayuda** apuntaba a `#`, o sea, a ningún lado.
La Ayuda de adentro (`/ayuda`) sí funciona, pero solo con la sesión ya iniciada.

**La solución:** una página nueva, **"Ayuda para entrar"** (`/ayuda-acceso`). Se ve sin iniciar sesión, tiene el mismo diseño que "¿Olvidaste tu contraseña?", y responde 5 preguntas:

1. ¿Cómo entro?
2. Olvidé mi contraseña.
3. Dice que mis datos son incorrectos.
4. Dice que hubo demasiados intentos.
5. No tengo cuenta, o mi cuenta no entra.

No muestra nombres ni teléfonos de nadie, porque cualquiera en internet puede verla.

## 1. Copia los archivos (elige "Reemplazar")

| Archivo | ¿Qué es? |
|---|---|
| `resources/views/index.blade.php` | Solo cambia la línea 24: el botón Ayuda ahora lleva a la página nueva. |
| `resources/views/ayuda/acceso.blade.php` | **Nuevo.** La página "Ayuda para entrar". |
| `public/css/ayudaAcceso.css` | **Nuevo.** Los estilos de esa página. |
| `tests/Feature/AyudaAccesoTest.php` | **Nuevo.** 3 pruebas automáticas. |

## 2. Agrega UNA línea en `routes/web.php`

Busca este bloque. Está casi al principio, dentro de `Route::middleware('guest')`:

```php
    Route::post('/login', [LoginController::class, 'login'])
        ->middleware('throttle:10,1')
        ->name('login.entrar');
```

Justo **debajo**, pega esto:

```php

    // Ayuda para entrar (el botón "Ayuda" del inicio de sesión). La de cada rol es /ayuda
    Route::view('/ayuda-acceso', 'ayuda.acceso')->name('ayuda.acceso');
```

## 3. Prueba en tu computadora

```powershell
php artisan test
```

Todas deben salir en verde (las de antes, más 3 nuevas).

Luego corre `composer run dev`, cierra sesión y pícale a **Ayuda** arriba a la derecha.

## 4. Súbelo a GitHub y al servidor

Haz commit y push como siempre. Después, en el servidor:

```bash
cd /var/www/rade
git pull
php artisan optimize
```

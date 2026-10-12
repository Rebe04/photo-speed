<?php

namespace App\Http\Controllers;

use App\Support\Media;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Las URLs temporales con descarga del disco local de desarrollo
 * (`media_local`, 1.16). Spaces descarga el archivo con la opción
 * `ResponseContentDisposition` de la URL temporal; el disco local de Laravel
 * la ignora y muestra la foto, así que esta ruta la aplica. Solo existe con
 * el disco local (routes/web.php), y la URL va firmada.
 */
class LocalMediaDownloadController extends Controller
{
    public function __invoke(Request $request, string $path): StreamedResponse
    {
        abort_unless(Media::disk()->exists($path), 404);

        return Media::disk()->response($path, headers: [
            'Content-Disposition' => $request->string('disposition')->toString(),
            'Cache-Control' => 'no-store, private',
        ]);
    }
}

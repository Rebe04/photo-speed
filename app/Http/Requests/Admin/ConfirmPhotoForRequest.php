<?php

namespace App\Http\Requests\Admin;

use App\Http\Requests\Photographer\ConfirmPhotoRequest;
use App\Models\User;
use Illuminate\Auth\Access\Response;
use Illuminate\Support\Facades\Gate;

/**
 * Confirmación de una foto que el superadmin subió a nombre de un fotógrafo
 * del evento (1.38): la ruta tiene que ser de ese fotógrafo.
 */
class ConfirmPhotoForRequest extends ConfirmPhotoRequest
{
    public function authorize(): Response
    {
        return Gate::inspect('uploadPhotosFor', [$this->event(), $this->photographer()]);
    }

    public function photographer(): User
    {
        $photographer = $this->route('photographer');

        abort_unless($photographer instanceof User, 404);

        return $photographer;
    }

    protected function photographerId(): int
    {
        return $this->photographer()->id;
    }
}

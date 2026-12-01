<?php

namespace App\Http\Requests\Admin;

use App\Http\Requests\Photographer\PhotoUploadsRequest;
use App\Models\User;
use Illuminate\Auth\Access\Response;
use Illuminate\Support\Facades\Gate;

/**
 * URLs prefirmadas para las fotos que el superadmin sube a nombre de un
 * fotógrafo del evento (1.38). Los archivos se validan como los del
 * fotógrafo.
 */
class PhotoUploadsForRequest extends PhotoUploadsRequest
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
}

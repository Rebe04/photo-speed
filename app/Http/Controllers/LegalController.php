<?php

namespace App\Http\Controllers;

use App\Actions\Legal\GetLegalPageData;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Páginas legales (docs/ESPECIFICACION.md §6, tarea 1.19): públicas, con
 * cuenta o sin ella. El texto vive en las páginas de React; aquí solo llegan
 * los datos del sistema que el texto cita.
 */
class LegalController extends Controller
{
    public function __construct(private readonly GetLegalPageData $data) {}

    /** Términos y condiciones de uso: cuentas, compras y selfie. */
    public function terms(): Response
    {
        return Inertia::render('public/legal/terms', $this->data->handle());
    }

    /** Política de tratamiento de datos personales (Ley 1581 de 2012). */
    public function privacy(): Response
    {
        return Inertia::render('public/legal/privacy', $this->data->handle());
    }

    /** Términos para fotógrafos: la licencia de venta de sus fotos. */
    public function photographers(): Response
    {
        return Inertia::render('public/legal/photographers', $this->data->handle());
    }

    /** Términos para organizadores: la autorización de los participantes. */
    public function organizers(): Response
    {
        return Inertia::render('public/legal/organizers', $this->data->handle());
    }
}

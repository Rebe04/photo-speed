<?php

namespace App\Support;

/**
 * Reglas de la identificación por cara (docs/ESPECIFICACION.md §5.1, tarea
 * 1.11b), medidas con las fotos de la prueba de la Media Maratón del Meta.
 */
class FaceRules
{
    /**
     * Ancho mínimo de una cara en la versión para OCR. Por debajo son
     * manchas que nadie reconoce, como el público al fondo: se borran de la
     * colección. Desde aquí se reconocen, aunque estén algo borrosas.
     */
    public const int MIN_WIDTH_PX = 30;

    /**
     * Desde esta nitidez de Rekognition (en puntos básicos) una cara es
     * nítida. Dos caras se unen solo si al menos una lo es: las borrosas del
     * público se encadenaban entre sí en una persona falsa. Rekognition da la
     * nitidez en niveles (…20, 26, 32, 38…): en la prueba, una cara de 26
     * atrajo decenas de caras desenfocadas de otras personas; desde 32 no
     * hubo ninguna mezcla, y las borrosas (hasta de 1) entraron con su
     * persona.
     */
    public const int SHARP_FROM_BPS = 3000;

    /**
     * Similitud mínima para dar dos caras por la misma persona. Mezclar es
     * peor que no unir: le mostraría a alguien fotos de otro.
     */
    public const int MATCH_SIMILARITY = 95;

    /** Cuántas caras parecidas pide cada búsqueda en la colección. */
    public const int SEARCH_MAX_FACES = 50;

    /**
     * Lecturas (en fotos distintas) desde las que el dorsal de una persona es
     * firme: corrige las lecturas que no coinciden y se da confirmado a sus
     * demás fotos (1.11c). Con menos, se da solo como sugerencia.
     */
    public const int FIRM_BIB_READINGS = 2;

    /**
     * Lecturas (en fotos distintas) desde las que el dorsal de una persona
     * sigue firme aunque tenga otro número suelto, leído en una sola foto:
     * en una foto de grupo, el dorsal de un compañero queda unido a su cara.
     * El número suelto se sigue sugiriendo en su foto (1.11c).
     */
    public const int FIRM_BIB_DESPITE_STRAY_READINGS = 5;

    /**
     * Desde cuántas personas distintas un número deja de ser dorsal: el «10»
     * del «10K» y el «2026» del año salen en todas las camisetas (1.11c).
     */
    public const int NOT_A_BIB_PEOPLE = 4;

    public static function isSharp(int $sharpnessBps): bool
    {
        return $sharpnessBps >= self::SHARP_FROM_BPS;
    }
}

<?php

namespace App\Support;

use App\Enums\BibDetectionSource;
use App\Enums\BibDetectionStatus;

/**
 * Identificación por cara y dorsal (docs/ESPECIFICACION.md §5.1, tarea
 * 1.11c): con las lecturas unidas a las caras de cada persona del evento,
 * decide su dorsal, descarta los números que no son dorsales, corrige las
 * lecturas a medias y da el dorsal a las fotos donde sale su cara sin que
 * se haya leído.
 *
 * No toca la base de datos: recibe el evento completo y devuelve cómo
 * deberían quedar los dorsales que pone el sistema (FaceBibPlan). Lo que
 * revisó una persona (`reviewed`) y las fotos sin dorsal visible no se
 * tocan nunca.
 *
 * @phpstan-import-type Box from BoundingBox
 * @phpstan-import-type FaceBib from FaceBibPlan
 *
 * @phpstan-type Reading array{id: int, photo_id: int, face_detection_id: int|null, bib_number: string, detected_text: string|null, confidence: int|null, bbox: Box|null, source: BibDetectionSource, status: BibDetectionStatus, reviewed: bool}
 * @phpstan-type Face array{id: int, photo_id: int, face_person_id: int}
 * @phpstan-type Stats array{readings: int, support: int, reviewed: bool, confidence: int}
 */
final class FaceBibPlanner
{
    /** @var array<string, Reading> "foto:dorsal" => la fila de ese dorsal en la foto */
    private array $rows = [];

    /** @var array<int, BibDetectionStatus> id de la lectura => el estado más bajo que le piden */
    private array $demotions = [];

    /** @var array<int, BibDetectionStatus> id de la lectura => el estado más alto que le piden */
    private array $promotions = [];

    /** @var array<string, FaceBib> */
    private array $faceBibs = [];

    /**
     * @var array<int, true> lecturas sin revisar que no cuentan: fuera del
     *                       rango de dorsales del evento, con menos cifras que
     *                       sus dorsales (1.34) o de un dorsal asignado a otra
     *                       persona (1.35). Se descartan, salvo que la cara de
     *                       quien tiene ese dorsal salga en la foto.
     */
    private array $outOfRange = [];

    private ?int $bibMin = null;

    private ?int $bibMax = null;

    private ?int $bibDigits = null;

    public function __construct(
        private readonly int $firmReadings = FaceRules::FIRM_BIB_READINGS,
        private readonly int $notABibPeople = FaceRules::NOT_A_BIB_PEOPLE,
        private readonly int $firmDespiteStrays = FaceRules::FIRM_BIB_DESPITE_STRAY_READINGS,
    ) {}

    /**
     * @param  iterable<Reading>  $readings  los dorsales de las fotos listas del evento, de todo origen
     * @param  iterable<Face>  $faces  las caras con persona de las fotos listas del evento
     * @param  list<int>  $withoutBib  fotos revisadas sin dorsal visible (1.11)
     * @param  int|null  $bibMin  rango de dorsales del evento, el de ahora: una
     *                            lectura del OCR fuera de él (de antes de poner
     *                            el rango, como el «2026» del año en la
     *                            camiseta) no cuenta, queda descartada y no se
     *                            da por cara. Ampliar el rango la recupera.
     * @param  int|null  $bibDigits  cifras de los dorsales del evento, las de
     *                               ahora (1.34): una lectura del OCR sin revisar
     *                               con menos («6» con dorsales de 3 cifras) cuenta
     *                               como fuera del rango. Solo con rango.
     * @param  array<int, string>  $assigned  persona => el dorsal que le asignó
     *                                        alguien (1.35): es su dorsal, firme,
     *                                        y una lectura sin revisar de ese
     *                                        número unida a la cara de otra
     *                                        persona no cuenta
     */
    public function plan(iterable $readings, iterable $faces, array $withoutBib, ?int $bibMin = null, ?int $bibMax = null, ?int $bibDigits = null, array $assigned = []): FaceBibPlan
    {
        $this->rows = $this->demotions = $this->promotions = $this->faceBibs = $this->outOfRange = [];
        [$this->bibMin, $this->bibMax] = $bibMin !== null && $bibMax !== null ? [$bibMin, $bibMax] : [null, null];
        $this->bibDigits = $this->bibMin !== null ? $bibDigits : null;
        $skipped = array_flip($withoutBib);

        /** @var array<int, int> $personOfFace */
        $personOfFace = [];
        /** @var array<int, list<Face>> $facesOfPerson */
        $facesOfPerson = [];

        foreach ($faces as $face) {
            if (! isset($skipped[$face['photo_id']])) {
                $personOfFace[$face['id']] = $face['face_person_id'];
                $facesOfPerson[$face['face_person_id']][] = $face;
            }
        }

        /** @var array<string, array<int, true>> $assignedTo dorsal => las personas a las que se lo asignaron */
        $assignedTo = [];

        foreach ($assigned as $person => $bib) {
            $assignedTo[(string) $bib][$person] = true;
        }

        /** @var array<int, array<string, list<Reading>>> $evidence persona => dorsal => sus lecturas */
        $evidence = [];
        /** @var array<int, list<Reading>> $readingsOfFace */
        $readingsOfFace = [];

        foreach ($readings as $reading) {
            if (isset($skipped[$reading['photo_id']])) {
                continue;
            }

            $this->rows[FaceBibPlan::key($reading['photo_id'], $reading['bib_number'])] = $reading;

            if (! $reading['reviewed'] && $this->isOutOfRange($reading)) {
                $this->outOfRange[$reading['id']] = true;

                continue;
            }

            $person = $reading['face_detection_id'] !== null ? ($personOfFace[$reading['face_detection_id']] ?? null) : null;

            // Un dorsal que alguien asignó a otras personas (1.35): la lectura
            // quedó unida a una cara que no es la suya. Si una de esas personas
            // sale en la foto, su asignación se lo devuelve (readingStatuses()).
            if (! $reading['reviewed'] && $person !== null
                && isset($assignedTo[$reading['bib_number']]) && ! isset($assignedTo[$reading['bib_number']][$person])) {
                $this->outOfRange[$reading['id']] = true;

                continue;
            }

            if ($person !== null && self::isEvidence($reading)) {
                $evidence[$person][$reading['bib_number']][] = $reading;
                $readingsOfFace[(int) $reading['face_detection_id']][] = $reading;
            }
        }

        $notBibs = $this->notBibs($evidence);
        $personBibs = [];

        foreach ($facesOfPerson as $person => $personFaces) {
            if (isset($assigned[$person])) {
                $personBibs[$person] = $this->assign($personFaces, (string) $assigned[$person], $readingsOfFace, $notBibs);

                continue;
            }

            $personBibs[$person] = $this->identify($evidence[$person] ?? [], $personFaces, $readingsOfFace, $notBibs);
        }

        return new FaceBibPlan($this->readingStatuses(), $this->faceBibs, $personBibs);
    }

    /**
     * Si una lectura de la persona se corrige con su dorsal: solo un pedazo,
     * aunque se repita (el mismo dedo tapa el 6 en toda la ráfaga). Un
     * dígito confundido no: en la calibración, la cara unió a dos corredoras
     * con el 1224 y el 1226, y corregirlo le daba a una la foto de la otra.
     * Va a la revisión, como un número sin parecido. Lo que confirmó alguien
     * no se corrige.
     *
     * @param  array<string, Stats>  $stats
     */
    private static function isCorrectable(string $number, string $bib, array $stats): bool
    {
        return ! $stats[$number]['reviewed']
            && strlen($number) < strlen($bib)
            && str_contains($bib, $number);
    }

    /**
     * Lo que dice cuál es el dorsal de una persona: lo que leyó el OCR y lo
     * que confirmó o puso alguien. No lo que puso el sistema, para que una
     * vuelta no se alimente de la anterior.
     *
     * @param  Reading  $reading
     */
    private static function isEvidence(array $reading): bool
    {
        return $reading['reviewed']
            ? $reading['status'] === BibDetectionStatus::Confirmed
            : $reading['source'] === BibDetectionSource::Ocr;
    }

    /**
     * Los números que aparecen en muchas personas distintas no identifican
     * a nadie (el «10» del «10K», el «2026» del año).
     *
     * @param  array<int, array<string, list<Reading>>>  $evidence
     * @return array<string, true>
     */
    private function notBibs(array $evidence): array
    {
        $people = [];

        foreach ($evidence as $numbers) {
            foreach (array_keys($numbers) as $number) {
                $people[$number] = ($people[$number] ?? 0) + 1;
            }
        }

        return array_fill_keys(array_map('strval', array_keys(array_filter($people, fn (int $count): bool => $count >= $this->notABibPeople))), true);
    }

    /**
     * El dorsal que alguien le asignó a la persona (1.35): confirmado en
     * sus fotos, sin importar lo que se leyó. Las lecturas de otros números
     * en sus caras se quedan como están: en una foto de grupo pueden ser el
     * dorsal de un compañero.
     *
     * Si en una foto su cara tiene leído otro dorsal y no el asignado, ahí
     * solo se sugiere: la cara pudo juntar a dos corredores (la persona del
     * 201 con las fotos de la corredora del 005), y esa foto va a la
     * revisión. No cuentan los pedazos del dorsal («20» del 201) ni los
     * números que no son dorsales (el «10» del «10K»).
     *
     * @param  list<Face>  $faces
     * @param  array<int, list<Reading>>  $readingsOfFace
     * @param  array<string, true>  $notBibs
     */
    private function assign(array $faces, string $bib, array $readingsOfFace, array $notBibs): string
    {
        foreach ($faces as $face) {
            $numbers = array_map('strval', array_column($readingsOfFace[$face['id']] ?? [], 'bib_number'));
            $others = array_filter($numbers, fn (string $number): bool => $number !== $bib
                && ! isset($notBibs[$number])
                && ! (strlen($number) < strlen($bib) && str_contains($bib, $number)));
            $status = $others !== [] && ! in_array($bib, $numbers, true)
                ? BibDetectionStatus::Suggested
                : BibDetectionStatus::Confirmed;

            $this->propose($face, $bib, null, $status);
        }

        return $bib;
    }

    /**
     * El dorsal de una persona y lo que eso cambia en sus fotos.
     *
     * @param  array<string, list<Reading>>  $numbers
     * @param  list<Face>  $faces
     * @param  array<int, list<Reading>>  $readingsOfFace
     * @param  array<string, true>  $notBibs
     * @return string|null su dorsal, si es firme
     */
    private function identify(array $numbers, array $faces, array $readingsOfFace, array $notBibs): ?string
    {
        if ($numbers === []) {
            return null;
        }

        // Un número que no es dorsal se descarta, salvo si es el único de la
        // persona (el competidor con el 2026 no pierde sus fotos) o si lo
        // confirmó alguien en ella: es el corredor del dorsal 10.
        $bibs = array_filter(
            $numbers,
            fn (array $readings, int|string $number): bool => ! isset($notBibs[$number]) || in_array(true, array_column($readings, 'reviewed'), true),
            ARRAY_FILTER_USE_BOTH,
        );
        $onlyNotBibs = $bibs === [];

        if ($onlyNotBibs) {
            $bibs = $numbers;
        } else {
            foreach (array_diff_key($numbers, $bibs) as $readings) {
                foreach ($readings as $reading) {
                    $this->demote($reading, BibDetectionStatus::Rejected);
                }
            }
        }

        $stats = $this->stats($bibs);
        $top = (string) array_key_first($stats);
        $strength = fn (string $number): int => $stats[$number]['reviewed'] ? PHP_INT_MAX : $stats[$number]['readings'];

        // Otro número que se repite (o que pesa lo mismo): son dos personas
        // que la cara unió, o el dorsal no se puede decidir. No se corrige
        // nada y los dos van a la revisión.
        $rivals = array_values(array_filter(
            array_map('strval', array_keys($stats)),
            fn (string $number): bool => $number !== $top
                && ! self::isCorrectable($number, $top, $stats)
                && ($strength($number) >= 2 || $strength($number) >= $strength($top)),
        ));

        if ($rivals !== []) {
            foreach ($faces as $face) {
                if (! isset($readingsOfFace[$face['id']])) {
                    foreach ([$top, ...$rivals] as $number) {
                        $this->propose($face, $number, null, BibDetectionStatus::Suggested);
                    }
                }
            }

            return null;
        }

        // Un número suelto que no es un pedazo del dorsal: puede ser otra
        // persona que la cara unió (en la calibración, las corredoras del
        // 1224 y el 1226). El dorsal ya no es firme en ninguna de sus fotos,
        // salvo que se haya leído en muchas: entonces el suelto es el dorsal
        // de un compañero en una foto de grupo (la corredora del 336, leído
        // en 53 fotos, perdía 41 por un 423 leído una vez).
        $strays = array_flip(array_filter(
            array_map('strval', array_keys($stats)),
            fn (string $number): bool => $number !== $top && ! self::isCorrectable($number, $top, $stats),
        ));

        // Un número que no es dorsal se queda con quien lo tiene como único
        // número, pero no se da como firme a sus demás fotos: el «21» del
        // «21K» le daría sus fotos al corredor del dorsal 21.
        $firm = ! $onlyNotBibs
            && ($stats[$top]['reviewed'] || $stats[$top]['readings'] >= $this->firmReadings)
            && ($strays === [] || $stats[$top]['readings'] >= $this->firmDespiteStrays);

        foreach ($faces as $face) {
            $status = $firm ? BibDetectionStatus::Confirmed : BibDetectionStatus::Suggested;
            $bbox = null;

            foreach ($readingsOfFace[$face['id']] ?? [] as $reading) {
                if ($reading['bib_number'] === $top || ! isset($bibs[$reading['bib_number']])) {
                    continue;
                }

                if (isset($strays[$reading['bib_number']])) {
                    // La cara pudo quedar con el dorsal de otro: los dos van
                    // a la revisión.
                    $this->demote($reading, BibDetectionStatus::Suggested);
                    $status = BibDetectionStatus::Suggested;
                } elseif ($firm) {
                    // Un pedazo: el dorsal correcto queda en su lugar de la foto.
                    $this->demote($reading, BibDetectionStatus::Rejected);
                    $bbox ??= $reading['bbox'];
                } else {
                    // Sin dorsal firme no se corrige nada: solo se sugiere.
                    $status = BibDetectionStatus::Suggested;
                }
            }

            $this->propose($face, $top, $bbox, $status);
        }

        return $firm ? $top : null;
    }

    /**
     * Cada número con cuántas fotos lo leyeron, de mayor a menor. Un número
     * suma también las lecturas que se corrigen con él (isCorrectable()):
     * «867» leído tres veces y «1867» dos es la persona del 1867.
     *
     * @param  array<string, list<Reading>>  $numbers
     * @return array<string, Stats>
     */
    private function stats(array $numbers): array
    {
        $stats = [];

        foreach ($numbers as $number => $readings) {
            $stats[(string) $number] = [
                'readings' => count(array_unique(array_column($readings, 'photo_id'))),
                'support' => 0,
                'reviewed' => in_array(true, array_column($readings, 'reviewed'), true),
                'confidence' => max(0, ...array_map(fn (array $reading): int => $reading['confidence'] ?? 0, $readings)),
            ];
        }

        foreach (array_keys($stats) as $number) {
            foreach ($stats as $other => $otherStats) {
                if ($other === $number || self::isCorrectable((string) $other, (string) $number, $stats)) {
                    $stats[$number]['support'] += $otherStats['readings'];
                }
            }
        }

        uksort($stats, fn (string $a, string $b): int => [$stats[$b]['reviewed'], $stats[$b]['support'], $stats[$b]['readings'], strlen($b), $stats[$b]['confidence'], $a]
            <=> [$stats[$a]['reviewed'], $stats[$a]['support'], $stats[$a]['readings'], strlen($a), $stats[$a]['confidence'], $b]);

        return $stats;
    }

    /**
     * Darle el dorsal a la foto de una cara. Si la foto ya tiene ese número,
     * lo leyó el OCR y se reusa su fila (sin bajarle el estado); si lo revisó
     * alguien, manda lo que decidió.
     *
     * @param  Face  $face
     * @param  Box|null  $bbox
     */
    private function propose(array $face, string $number, ?array $bbox, BibDetectionStatus $status): void
    {
        // Un número que confirmó alguien fuera del rango sigue siendo el
        // dorsal de su persona, pero no se reparte a sus demás fotos.
        if ($this->isNumberOutOfRange($number)) {
            return;
        }

        $key = FaceBibPlan::key($face['photo_id'], $number);
        $row = $this->rows[$key] ?? null;

        if ($row !== null && $row['reviewed']) {
            return;
        }

        if ($row !== null && $row['source'] === BibDetectionSource::Ocr) {
            $current = $this->promotions[$row['id']] ?? null;
            $this->promotions[$row['id']] = $current !== null ? self::max($current, $status) : $status;

            return;
        }

        $current = $this->faceBibs[$key] ?? null;

        if ($current === null || self::rank($status) > self::rank($current['status'])) {
            $this->faceBibs[$key] = [
                'photo_id' => $face['photo_id'],
                'bib_number' => $number,
                'face_detection_id' => $face['id'],
                'bbox' => $bbox ?? $current['bbox'] ?? null,
                'status' => $status,
            ];
        }
    }

    /**
     * @param  Reading  $reading
     */
    private function demote(array $reading, BibDetectionStatus $status): void
    {
        if ($reading['reviewed'] || $reading['source'] !== BibDetectionSource::Ocr) {
            return;
        }

        $current = $this->demotions[$reading['id']] ?? null;
        $this->demotions[$reading['id']] = $current !== null && self::rank($current) < self::rank($status) ? $current : $status;
    }

    /**
     * El estado de cada lectura del OCR sin revisar: el de su confianza, o
     * el que le dio la cara. Darle a la foto el dorsal de una persona que
     * sale en ella pesa más que descartarlo por otra.
     *
     * @return array<int, BibDetectionStatus>
     */
    private function readingStatuses(): array
    {
        $statuses = [];

        foreach ($this->rows as $row) {
            if ($row['reviewed'] || $row['source'] !== BibDetectionSource::Ocr) {
                continue;
            }

            // La lectura no cuenta, pero la cara de su persona sí: el «6» de
            // la 006 con los ceros tapados queda como si lo hubiera puesto la
            // cara. Un número fuera del rango nunca se da (propose()).
            if (isset($this->outOfRange[$row['id']])) {
                $statuses[$row['id']] = $this->promotions[$row['id']] ?? BibDetectionStatus::Rejected;

                continue;
            }

            $status = $this->demotions[$row['id']] ?? BibReader::statusFor($row['confidence'] ?? 0);
            $promotion = $this->promotions[$row['id']] ?? null;
            $statuses[$row['id']] = $promotion !== null ? self::max($status, $promotion) : $status;
        }

        return $statuses;
    }

    /**
     * @param  Reading  $reading
     */
    private function isOutOfRange(array $reading): bool
    {
        return $this->isNumberOutOfRange($reading['bib_number'])
            || BibNumber::isShorterThan($reading['detected_text'], $this->bibDigits);
    }

    private function isNumberOutOfRange(string $number): bool
    {
        return $this->bibMin !== null
            && ! BibNumber::isInRange($number, $this->bibMin, $this->bibMax, BibNumber::MAX_LENGTH);
    }

    private static function rank(BibDetectionStatus $status): int
    {
        return match ($status) {
            BibDetectionStatus::Rejected => 0,
            BibDetectionStatus::Suggested => 1,
            BibDetectionStatus::Confirmed => 2,
        };
    }

    private static function max(BibDetectionStatus $a, BibDetectionStatus $b): BibDetectionStatus
    {
        return self::rank($a) >= self::rank($b) ? $a : $b;
    }
}

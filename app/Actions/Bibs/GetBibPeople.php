<?php

namespace App\Actions\Bibs;

use App\Actions\PublicEvents\GetBibFaces;
use App\Models\Event;
use App\Models\FacePerson;

/**
 * «Personas del dorsal» (docs/ESPECIFICACION.md §5.1, tarea 1.37): desde la
 * revisión, el organizador o el admin buscan un dorsal y ven las personas que
 * lo tienen, para abrir sus caras, asignarles su dorsal o separar las que no
 * son.
 *
 * Son las mismas que ve quien compra en «¿Cuál eres tú?» (GetBibFaces): si
 * alguien tiene el dorsal asignado a mano, solo esas personas. Si no, las que
 * lo tienen leído sobre su cara, de la que más veces a la que menos, y al
 * final las que lo recibieron de la cara. Nunca las que tienen otro dorsal
 * asignado a mano: ya se confirmó que no son.
 */
class GetBibPeople
{
    public const int MAX_PEOPLE = 24;

    public function __construct(
        private GetPersonFaces $personFaces,
        private GetBibFaces $bibFaces,
    ) {}

    /**
     * @return list<array<string, mixed>>
     */
    public function handle(Event $event, string $bib): array
    {
        $assigned = FacePerson::query()
            ->whereBelongsTo($event)
            ->where('assigned_bib_number', $bib)
            ->orderBy('id')
            ->get();

        if ($assigned->isNotEmpty()) {
            return $this->present(array_values($assigned->all()), $bib);
        }

        // Ordenadas antes de cortar: la que más lo tiene leído puede tener el id más alto.
        /** @var array<int, int> $readings persona => fotos con el dorsal leído sobre su cara */
        $readings = $this->bibFaces->readers($event, $bib)
            ->pluck('readings', 'person')
            ->map(fn (mixed $count): int => (int) $count)
            ->all();

        $given = FacePerson::query()
            ->whereBelongsTo($event)
            ->where('bib_number', $bib)
            ->whereNull('assigned_bib_number')
            ->pluck('id')
            ->all();

        $ids = array_keys($readings + array_fill_keys(array_map('intval', $given), 0));
        usort($ids, fn (int $a, int $b): int => [$readings[$b] ?? 0, $a] <=> [$readings[$a] ?? 0, $b]);
        $ids = array_slice($ids, 0, self::MAX_PEOPLE);

        $people = FacePerson::query()->whereKey($ids)->get()->keyBy('id');

        return $this->present(array_values(array_filter(array_map(fn (int $id): ?FacePerson => $people->get($id), $ids))), $bib);
    }

    /**
     * @param  list<FacePerson>  $people  en el orden en que se muestran
     * @return list<array<string, mixed>>
     */
    private function present(array $people, string $bib): array
    {
        $summaries = array_map(fn (FacePerson $person): array => $this->personFaces->summary($person, $bib), $people);

        return array_values(array_filter($summaries, fn (array $person): bool => $person['faceCount'] > 0));
    }
}

<?php

use App\Enums\BibDetectionSource;
use App\Enums\BibDetectionStatus;
use App\Support\FaceBibPlan;
use App\Support\FaceBibPlanner;

/**
 * Un evento armado a mano: caras de personas en fotos y los dorsales leídos
 * debajo de ellas.
 *
 * @phpstan-import-type Reading from FaceBibPlanner
 * @phpstan-import-type Face from FaceBibPlanner
 */
final class PlannerScene
{
    /** @var list<Reading> */
    public array $readings = [];

    /** @var list<Face> */
    public array $faces = [];

    private int $nextId = 1;

    /**
     * La cara de la persona en la foto y, si se leyó, el número debajo. Las
     * lecturas toman el id de la cara, para encontrarlas en el plan.
     *
     * @param  array<string, mixed>  $reading
     */
    public function face(int $person, int $photo, ?string $bib = null, array $reading = []): int
    {
        $id = $this->nextId++;
        $this->faces[] = ['id' => $id, 'photo_id' => $photo, 'face_person_id' => $person];

        if ($bib !== null) {
            $this->reading($photo, $bib, $id, ['id' => $id, ...$reading]);
        }

        return $id;
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    public function reading(int $photo, string $bib, ?int $face = null, array $overrides = []): int
    {
        /** @var Reading $reading */
        $reading = [
            'id' => $this->nextId++,
            'photo_id' => $photo,
            'face_detection_id' => $face,
            'bib_number' => $bib,
            'detected_text' => null,
            'confidence' => 9500,
            'bbox' => ['left' => 0.4, 'top' => 0.5, 'width' => 0.1, 'height' => 0.06],
            'source' => BibDetectionSource::Ocr,
            'status' => BibDetectionStatus::Confirmed,
            'reviewed' => false,
            ...$overrides,
        ];
        $this->readings[] = $reading;

        return $reading['id'];
    }

    /**
     * @param  list<int>  $withoutBib
     * @param  array{int, int}|null  $range  rango de dorsales del evento
     * @param  int|null  $digits  cifras de sus dorsales, si llevan ceros (1.34)
     * @param  array<int, string>  $assigned  persona => dorsal asignado a mano (1.35)
     */
    public function plan(array $withoutBib = [], ?array $range = null, ?int $digits = null, array $assigned = []): FaceBibPlan
    {
        return (new FaceBibPlanner(firmReadings: 2, notABibPeople: 4))->plan($this->readings, $this->faces, $withoutBib, $range[0] ?? null, $range[1] ?? null, $digits, $assigned);
    }
}

/**
 * @return array<string, BibDetectionStatus> "foto:dorsal" => estado de los dorsales con origen face
 */
function faceBibs(FaceBibPlan $plan): array
{
    return array_map(fn (array $bib): BibDetectionStatus => $bib['status'], $plan->faceBibs);
}

test('the firm bib of a person goes confirmed to the photos where their face shows without it', function () {
    $scene = new PlannerScene;
    $first = $scene->face(1, 1, '1867');
    $second = $scene->face(1, 2, '1867');
    $face = $scene->face(1, 3);

    $plan = $scene->plan();

    expect($plan->personBibs)->toBe([1 => '1867'])
        ->and(faceBibs($plan))->toBe(['3:1867' => BibDetectionStatus::Confirmed])
        ->and($plan->faceBibs['3:1867']['face_detection_id'])->toBe($face)
        ->and($plan->readingStatuses)->toBe([$first => BibDetectionStatus::Confirmed, $second => BibDetectionStatus::Confirmed]);
});

test('a reading out of the event range is rejected and not given by face', function () {
    $scene = new PlannerScene;
    // El año en la camiseta, leído antes de poner el rango del 1 al 999.
    $first = $scene->face(1, 1, '2026');
    $second = $scene->face(1, 2, '2026');
    $scene->face(1, 3);

    $plan = $scene->plan(range: [1, 999]);

    expect($plan->personBibs)->toBe([1 => null])
        ->and(faceBibs($plan))->toBe([])
        ->and($plan->readingStatuses)->toBe([$first => BibDetectionStatus::Rejected, $second => BibDetectionStatus::Rejected]);
});

test('the year out of the range does not hide the bib of the person', function () {
    $scene = new PlannerScene;
    $scene->face(1, 1, '381');
    $scene->face(1, 2, '381');
    $year = $scene->reading(1, '2026', null);
    $scene->face(1, 3);

    $plan = $scene->plan(range: [1, 999]);

    expect($plan->personBibs)->toBe([1 => '381'])
        ->and(faceBibs($plan))->toBe(['3:381' => BibDetectionStatus::Confirmed])
        ->and($plan->readingStatuses[$year])->toBe(BibDetectionStatus::Rejected);
});

test('widening the range brings back the readings it had rejected', function () {
    $scene = new PlannerScene;
    $first = $scene->face(1, 1, '2026');
    $scene->face(1, 2, '2026');
    $scene->face(1, 3);

    $plan = $scene->plan(range: [1, 3000]);

    expect($plan->readingStatuses[$first])->toBe(BibDetectionStatus::Confirmed)
        ->and(faceBibs($plan))->toBe(['3:2026' => BibDetectionStatus::Confirmed]);
});

test('with zero padded bibs a shorter reading is rejected and is not evidence of the person', function () {
    $scene = new PlannerScene;
    // El «9» de la pantaloneta de un hombre, en un evento del 001 al 999.
    $first = $scene->face(1, 1, '9', ['detected_text' => '9']);
    $second = $scene->face(1, 2, '9', ['detected_text' => '9']);
    $scene->face(1, 3);
    // La corredora del 009, con su dorsal completo.
    $third = $scene->face(2, 4, '9', ['detected_text' => '009']);
    $fourth = $scene->face(2, 5, '9', ['detected_text' => '009']);

    $plan = $scene->plan(range: [1, 999], digits: 3);

    expect($plan->personBibs)->toBe([1 => null, 2 => '9'])
        ->and(faceBibs($plan))->toBe([])
        ->and($plan->readingStatuses)->toBe([
            $first => BibDetectionStatus::Rejected,
            $second => BibDetectionStatus::Rejected,
            $third => BibDetectionStatus::Confirmed,
            $fourth => BibDetectionStatus::Confirmed,
        ]);
});

test('a shorter reading under the face of the person with that bib keeps it by face', function () {
    $scene = new PlannerScene;
    $scene->face(1, 1, '6', ['detected_text' => '006']);
    $scene->face(1, 2, '6', ['detected_text' => '006']);
    // Los ceros tapados por la mano: el OCR solo vio el 6.
    $partial = $scene->face(1, 3, '6', ['detected_text' => '6']);

    $plan = $scene->plan(range: [1, 999], digits: 3);

    expect($plan->personBibs)->toBe([1 => '6'])
        ->and($plan->readingStatuses[$partial])->toBe(BibDetectionStatus::Confirmed);
});

test('a shorter reading is kept without zero padding, when someone reviewed it or without its text', function () {
    $scene = new PlannerScene;
    $short = $scene->face(1, 1, '6', ['detected_text' => '6']);
    $old = $scene->face(2, 2, '7');
    $scene->face(3, 3, '8', ['detected_text' => '8', 'reviewed' => true]);

    expect($scene->plan(range: [1, 999])->readingStatuses[$short])->toBe(BibDetectionStatus::Confirmed)
        ->and($scene->plan(range: [1, 999], digits: 3)->readingStatuses)->toBe([
            $short => BibDetectionStatus::Rejected,
            $old => BibDetectionStatus::Confirmed,
        ]);
});

test('an assigned bib is firm in every photo of the person, whatever was read', function () {
    $scene = new PlannerScene;
    // La persona junta a dos corredoras: el 201 y el 005 se disputan.
    $scene->face(1, 1, '201');
    $scene->face(1, 2, '201');
    $other = $scene->face(1, 3, '5');
    $scene->face(1, 4, '5');
    $scene->face(1, 5);

    $plan = $scene->plan(assigned: [1 => '201']);

    expect($plan->personBibs)->toBe([1 => '201'])
        ->and(faceBibs($plan))->toBe([
            // Su cara tiene leído otro dorsal: puede ser la otra corredora.
            '3:201' => BibDetectionStatus::Suggested,
            '4:201' => BibDetectionStatus::Suggested,
            '5:201' => BibDetectionStatus::Confirmed,
        ])
        // El 005 se queda: en una foto de grupo puede ser de una compañera.
        ->and($plan->readingStatuses[$other])->toBe(BibDetectionStatus::Confirmed);
});

test('an assigned bib stays confirmed next to a piece of it, a number that is not a bib or its own reading', function () {
    $scene = new PlannerScene;
    // El «20» del 201 tapado y el «10» del «10K», que sale en 4 personas.
    $scene->face(1, 1, '20');
    $scene->face(1, 2, '10');
    foreach ([2, 3, 4, 5] as $person) {
        $scene->face($person, 10 + $person, '10');
    }
    // El 201 leído junto con el dorsal de una compañera.
    $own = $scene->face(1, 3, '201');
    $mate = $scene->reading(3, '336', $own);

    $plan = $scene->plan(assigned: [1 => '201']);

    expect(faceBibs($plan))->toBe([
        '1:201' => BibDetectionStatus::Confirmed,
        '2:201' => BibDetectionStatus::Confirmed,
    ])
        ->and($plan->readingStatuses[$own])->toBe(BibDetectionStatus::Confirmed)
        ->and($plan->readingStatuses[$mate])->toBe(BibDetectionStatus::Confirmed);
});

test('the assigned bib read on the face of another person does not count for her', function () {
    $scene = new PlannerScene;
    $scene->face(1, 1);
    // El 9 leído en otra persona: es de la persona 1.
    $first = $scene->face(2, 2, '9');
    $second = $scene->face(2, 3, '9');
    $scene->face(2, 4);

    $plan = $scene->plan(assigned: [1 => '9']);

    expect($plan->personBibs)->toBe([1 => '9', 2 => null])
        ->and(faceBibs($plan))->toBe(['1:9' => BibDetectionStatus::Confirmed])
        ->and($plan->readingStatuses)->toBe([$first => BibDetectionStatus::Rejected, $second => BibDetectionStatus::Rejected]);
});

test('the assigned bib stays in a group photo where the person shows', function () {
    $scene = new PlannerScene;
    // La lectura quedó unida a la cara de la persona 2, pero la 1 está al lado.
    $reading = $scene->face(2, 1, '9');
    $scene->face(1, 1);

    $plan = $scene->plan(assigned: [1 => '9']);

    expect($plan->readingStatuses[$reading])->toBe(BibDetectionStatus::Confirmed)
        ->and(faceBibs($plan))->toBe([]);
});

test('a repeated bib can be assigned to several people', function () {
    $scene = new PlannerScene;
    $scene->face(1, 1, '428');
    $scene->face(2, 2, '428');
    $scene->face(1, 3);
    $scene->face(2, 4);

    $plan = $scene->plan(assigned: [1 => '428', 2 => '428']);

    expect($plan->personBibs)->toBe([1 => '428', 2 => '428'])
        ->and(faceBibs($plan))->toBe(['3:428' => BibDetectionStatus::Confirmed, '4:428' => BibDetectionStatus::Confirmed]);
});

test('a reading someone reviewed is kept even if its bib is assigned to another person', function () {
    $scene = new PlannerScene;
    $scene->face(1, 1);
    $scene->face(2, 2, '9', ['reviewed' => true]);

    $plan = $scene->plan(assigned: [1 => '9']);

    expect($plan->readingStatuses)->toBe([]);
});

test('a bib confirmed by someone out of the range is kept but not handed out', function () {
    $scene = new PlannerScene;
    $scene->face(1, 1, '2026', ['reviewed' => true]);
    $scene->face(1, 2);

    $plan = $scene->plan(range: [1, 999]);

    expect($plan->readingStatuses)->toBe([])
        ->and(faceBibs($plan))->toBe([]);
});

test('a bib read once is not firm: it is only suggested', function () {
    $scene = new PlannerScene;
    $scene->face(1, 1, '1867');
    $scene->face(1, 2);

    $plan = $scene->plan();

    expect($plan->personBibs)->toBe([1 => null])
        ->and(faceBibs($plan))->toBe(['2:1867' => BibDetectionStatus::Suggested]);
});

test('a doubtful reading of a firm bib is confirmed', function () {
    $scene = new PlannerScene;
    $scene->face(1, 1, '1867');
    $doubtful = $scene->face(1, 2, '1867', ['confidence' => 7000, 'status' => BibDetectionStatus::Suggested]);

    expect($scene->plan()->readingStatuses[$doubtful])->toBe(BibDetectionStatus::Confirmed);
});

test('a reading of the bib anywhere in the photo is reused instead of adding another', function () {
    $scene = new PlannerScene;
    $scene->face(1, 1, '1867');
    $scene->face(1, 2, '1867');
    $scene->face(1, 3);
    // El recuadro no quedó debajo de la cara.
    $loose = $scene->reading(3, '1867', null, ['confidence' => 6500, 'status' => BibDetectionStatus::Suggested]);

    $plan = $scene->plan();

    expect(faceBibs($plan))->toBe([])
        ->and($plan->readingStatuses[$loose])->toBe(BibDetectionStatus::Confirmed);
});

test('a number read on many people is not a bib, unless it is the only number of the person', function () {
    $scene = new PlannerScene;

    foreach ([1, 2, 3] as $person) {
        $scene->face($person, $person * 10, (string) (1000 + $person));
        $scene->face($person, $person * 10 + 1, (string) (1000 + $person));
        $scene->face($person, $person * 10 + 2, '10');
    }

    $only = $scene->face(4, 40, '10');
    $scene->face(4, 41, '10');
    $scene->face(4, 42);

    $plan = $scene->plan();

    expect(collect($scene->readings)->where('bib_number', '10')->whereNotIn('photo_id', [40, 41])
        ->every(fn (array $reading): bool => $plan->readingStatuses[$reading['id']] === BibDetectionStatus::Rejected))->toBeTrue()
        ->and($plan->readingStatuses[$only])->toBe(BibDetectionStatus::Confirmed)
        ->and($plan->personBibs)->toBe([1 => '1001', 2 => '1002', 3 => '1003', 4 => null])
        // La foto del «10» recibe el dorsal de su persona.
        ->and(faceBibs($plan))->toMatchArray(['12:1001' => BibDetectionStatus::Confirmed])
        // Y el «10» de la otra solo se sugiere: puede ser el «10K» de su camiseta.
        ->and(faceBibs($plan))->toMatchArray(['42:10' => BibDetectionStatus::Suggested]);
});

test('a not-a-bib number a reviewer confirmed on the person is their bib', function () {
    $scene = new PlannerScene;

    foreach ([1, 2, 3, 4] as $person) {
        $scene->face($person, $person * 10, (string) (1000 + $person));
        $scene->face($person, $person * 10 + 1, (string) (1000 + $person));
        $scene->face($person, $person * 10 + 2, '10');
    }

    // El corredor del dorsal 10, confirmado por el organizador.
    $scene->face(5, 50, '10', ['reviewed' => true]);
    $scene->face(5, 51);

    $plan = $scene->plan();

    expect($plan->personBibs[5])->toBe('10')
        ->and(faceBibs($plan))->toMatchArray(['51:10' => BibDetectionStatus::Confirmed]);
});

test('giving the bib of a person in the photo wins over discarding it under the face of another', function () {
    $scene = new PlannerScene;
    $scene->face(1, 1, '1867');
    $scene->face(1, 2, '1867');
    $scene->face(1, 9);
    // En la misma foto, el 1867 quedó unido a la cara de otra persona.
    $scene->face(2, 3, '2000');
    $scene->face(2, 4, '2000');
    $shared = $scene->face(2, 9, '1867');

    $plan = $scene->plan();

    expect($plan->personBibs)->toBe([1 => '1867', 2 => null])
        ->and($plan->readingStatuses[$shared])->toBe(BibDetectionStatus::Confirmed)
        ->and(faceBibs($plan))->toMatchArray(['9:2000' => BibDetectionStatus::Suggested]);
});

test('a number read on fewer people is still a bib', function () {
    $scene = new PlannerScene;

    foreach ([1, 2, 3] as $person) {
        $scene->face($person, $person * 10, '10');
    }

    expect(collect($scene->plan()->readingStatuses)->unique()->all())->toBe([1 => BibDetectionStatus::Confirmed]);
});

test('a piece of the bib is discarded and the photo gets the bib in its place', function () {
    $scene = new PlannerScene;
    $scene->face(1, 1, '1867');
    $scene->face(1, 2, '1867');
    $piece = $scene->face(1, 3, '867', ['bbox' => ['left' => 0.3, 'top' => 0.6, 'width' => 0.08, 'height' => 0.05]]);

    $plan = $scene->plan();

    expect($plan->readingStatuses[$piece])->toBe(BibDetectionStatus::Rejected)
        ->and(faceBibs($plan))->toBe(['3:1867' => BibDetectionStatus::Confirmed])
        ->and($plan->faceBibs['3:1867']['bbox'])->toBe(['left' => 0.3, 'top' => 0.6, 'width' => 0.08, 'height' => 0.05]);
});

test('pieces add to the full number, even when they are read more often', function () {
    $scene = new PlannerScene;

    foreach ([1, 2, 3] as $photo) {
        $scene->face(1, $photo, '867');
    }

    $scene->face(1, 4, '1867');
    $scene->face(1, 5, '1867');

    $plan = $scene->plan();

    expect($plan->personBibs)->toBe([1 => '1867'])
        ->and(faceBibs($plan))->toBe([
            '1:1867' => BibDetectionStatus::Confirmed,
            '2:1867' => BibDetectionStatus::Confirmed,
            '3:1867' => BibDetectionStatus::Confirmed,
        ]);
});

test('a confused digit is not corrected: it goes to review with the bib of the person', function () {
    $scene = new PlannerScene;
    $scene->face(1, 1, '1224');
    $scene->face(1, 2, '1224');
    // Puede ser la corredora del 1226 que la cara unió con la del 1224.
    $other = $scene->face(1, 3, '1226');

    $plan = $scene->plan();

    expect($plan->readingStatuses[$other])->toBe(BibDetectionStatus::Suggested)
        ->and(faceBibs($plan))->toBe(['3:1224' => BibDetectionStatus::Suggested]);
});

test('a bib read in five photos stays firm despite a stray number, which stays in review on its photo', function () {
    $scene = new PlannerScene;

    foreach (range(1, 5) as $photo) {
        $scene->face(1, $photo, '336');
    }

    // El dorsal de un compañero, unido a su cara en una foto de grupo.
    $stray = $scene->face(1, 6, '423');
    $scene->face(1, 7);

    $plan = $scene->plan();

    expect($plan->personBibs)->toBe([1 => '336'])
        ->and($plan->readingStatuses[$stray])->toBe(BibDetectionStatus::Suggested)
        ->and(faceBibs($plan))->toMatchArray([
            '6:336' => BibDetectionStatus::Suggested,
            '7:336' => BibDetectionStatus::Confirmed,
        ]);
});

test('four readings are not enough against a stray number', function () {
    $scene = new PlannerScene;

    foreach (range(1, 4) as $photo) {
        $scene->face(1, $photo, '336');
    }

    $scene->face(1, 5, '423');
    $scene->face(1, 6);

    $plan = $scene->plan();

    expect($plan->personBibs)->toBe([1 => null])
        ->and(faceBibs($plan))->toMatchArray(['6:336' => BibDetectionStatus::Suggested]);
});

test('a short number that is not inside the bib is not a piece of it', function () {
    $scene = new PlannerScene;
    $scene->face(1, 1, '1867');
    $scene->face(1, 2, '1867');
    $other = $scene->face(1, 3, '187');

    expect($scene->plan()->readingStatuses[$other])->toBe(BibDetectionStatus::Suggested);
});

test('two bibs that repeat are two people: nothing is corrected and both are suggested', function () {
    $scene = new PlannerScene;
    $scene->face(1, 1, '1224');
    $scene->face(1, 2, '1224');
    $scene->face(1, 3, '1226');
    $scene->face(1, 4, '1226');
    $scene->face(1, 5);

    $plan = $scene->plan();

    expect($plan->personBibs)->toBe([1 => null])
        ->and(collect($plan->readingStatuses)->unique()->values()->all())->toBe([BibDetectionStatus::Confirmed])
        ->and(faceBibs($plan))->toBe([
            '5:1224' => BibDetectionStatus::Suggested,
            '5:1226' => BibDetectionStatus::Suggested,
        ]);
});

test('two different numbers read once each are not decided', function () {
    $scene = new PlannerScene;
    $scene->face(1, 1, '1867');
    $scene->face(1, 2, '4521');
    $scene->face(1, 3);

    expect(faceBibs($scene->plan()))->toBe([
        '3:1867' => BibDetectionStatus::Suggested,
        '3:4521' => BibDetectionStatus::Suggested,
    ]);
});

test('an unrelated number under the face goes to review and the bib of the person is no longer firm', function () {
    $scene = new PlannerScene;
    $scene->face(1, 1, '1867');
    $scene->face(1, 2, '1867');
    $scene->face(1, 3, '867');
    $other = $scene->face(1, 4, '4521');
    $scene->face(1, 5);

    $plan = $scene->plan();

    // Puede ser otra persona que la cara unió: nada se confirma ni se corrige.
    expect($plan->personBibs)->toBe([1 => null])
        ->and($plan->readingStatuses[$other])->toBe(BibDetectionStatus::Suggested)
        ->and($plan->readingStatuses[5])->toBe(BibDetectionStatus::Confirmed)
        ->and(faceBibs($plan))->toBe([
            '3:1867' => BibDetectionStatus::Suggested,
            '4:1867' => BibDetectionStatus::Suggested,
            '5:1867' => BibDetectionStatus::Suggested,
        ]);
});

test('a bib confirmed by the organizer is firm with a single photo', function () {
    $scene = new PlannerScene;
    $scene->face(1, 1, '1867', ['source' => BibDetectionSource::Manual, 'confidence' => null, 'reviewed' => true]);
    $scene->face(1, 2);

    $plan = $scene->plan();

    expect($plan->personBibs)->toBe([1 => '1867'])
        ->and(faceBibs($plan))->toBe(['2:1867' => BibDetectionStatus::Confirmed])
        ->and($plan->readingStatuses)->toBe([]);
});

test('a bib the reviewer discarded in a photo is not given back', function () {
    $scene = new PlannerScene;
    $scene->face(1, 1, '1867');
    $scene->face(1, 2, '1867');
    $scene->face(1, 3);
    $scene->reading(3, '1867', null, ['status' => BibDetectionStatus::Rejected, 'reviewed' => true]);

    $plan = $scene->plan();

    expect($plan->personBibs)->toBe([1 => '1867'])
        ->and(faceBibs($plan))->toBe([])
        ->and($plan->readingStatuses)->toHaveCount(2);
});

test('a different number the reviewer confirmed on the face is not corrected: both go to review', function () {
    $scene = new PlannerScene;
    $first = $scene->face(1, 1, '1867');
    $second = $scene->face(1, 2, '1867');
    $scene->face(1, 3, '867', ['reviewed' => true]);
    $scene->face(1, 4);

    $plan = $scene->plan();

    expect($plan->personBibs)->toBe([1 => null])
        ->and($plan->readingStatuses)->toBe([$first => BibDetectionStatus::Confirmed, $second => BibDetectionStatus::Confirmed])
        ->and(faceBibs($plan))->toBe(['4:867' => BibDetectionStatus::Suggested, '4:1867' => BibDetectionStatus::Suggested]);
});

test('the bibs the face gave are not evidence of the bib of the person', function () {
    $scene = new PlannerScene;
    $scene->face(1, 1, '1867');
    $scene->face(1, 2, '1867', ['source' => BibDetectionSource::Face, 'confidence' => null]);
    $scene->face(1, 3);

    $plan = $scene->plan();

    expect($plan->personBibs)->toBe([1 => null])
        ->and(faceBibs($plan))->toBe(['2:1867' => BibDetectionStatus::Suggested, '3:1867' => BibDetectionStatus::Suggested]);
});

test('photos reviewed without a visible bib are left alone', function () {
    $scene = new PlannerScene;
    $scene->face(1, 1, '1867');
    $scene->face(1, 2, '1867');
    $scene->face(1, 3, '1867', ['status' => BibDetectionStatus::Rejected, 'reviewed' => true]);
    $scene->face(1, 4);

    $plan = $scene->plan(withoutBib: [2, 4]);

    expect($plan->personBibs)->toBe([1 => null])
        ->and(array_keys($plan->readingStatuses))->toBe([1])
        ->and(faceBibs($plan))->toBe([]);
});

test('a person without readings gets nothing', function () {
    $scene = new PlannerScene;
    $scene->face(1, 1);
    $scene->face(1, 2);

    $plan = $scene->plan();

    expect($plan->personBibs)->toBe([1 => null])
        ->and($plan->faceBibs)->toBe([]);
});

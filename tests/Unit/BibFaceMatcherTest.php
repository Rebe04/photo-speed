<?php

use App\Support\BibFaceMatcher;

/**
 * @return array{left: float, top: float, width: float, height: float}
 */
function box(float $left, float $top, float $width = 0.05, float $height = 0.08): array
{
    return ['left' => $left, 'top' => $top, 'width' => $width, 'height' => $height];
}

test('a bib on the chest goes to the face above it', function () {
    expect(BibFaceMatcher::faceFor(box(0.41, 0.45, 0.08), ['runner' => box(0.42, 0.2)]))->toBe('runner');
});

test('a bib above the face or too far below it has no face', function () {
    $face = ['runner' => box(0.42, 0.3)];

    expect(BibFaceMatcher::faceFor(box(0.42, 0.1), $face))->toBeNull()
        ->and(BibFaceMatcher::faceFor(box(0.42, 0.9), $face))->toBeNull();
});

test('a bib too far to one side has no face', function () {
    expect(BibFaceMatcher::faceFor(box(0.6, 0.45), ['runner' => box(0.42, 0.2)]))->toBeNull();
});

test('the margins are measured in face sizes, so a far runner needs the bib closer', function () {
    // La misma distancia es torso para una cara grande y otra persona para una pequeña.
    $bib = box(0.45, 0.6);

    expect(BibFaceMatcher::faceFor($bib, ['near' => box(0.42, 0.2, 0.1, 0.16)]))->toBe('near')
        ->and(BibFaceMatcher::faceFor($bib, ['far' => box(0.45, 0.2, 0.02, 0.03)]))->toBeNull();
});

test('between two faces above it the bib goes to the one most in line with it', function () {
    $faces = ['beside' => box(0.38, 0.2), 'above' => box(0.45, 0.25)];

    expect(BibFaceMatcher::faceFor(box(0.45, 0.5), $faces))->toBe('above');
});

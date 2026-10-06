<?php

use Aws\Rekognition\RekognitionClient;

test('the container resolves the rekognition client with the configured region', function () {
    config(['services.rekognition.region' => 'eu-west-1']);

    $client = app(RekognitionClient::class);

    expect($client)->toBeInstanceOf(RekognitionClient::class)
        ->and($client->getRegion())->toBe('eu-west-1')
        ->and(app(RekognitionClient::class))->toBe($client);
});

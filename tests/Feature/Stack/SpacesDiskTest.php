<?php

use Illuminate\Support\Facades\Storage;
use League\Flysystem\AwsS3V3\AwsS3V3Adapter;

test('the spaces disk is configured with the s3 driver', function () {
    expect(config('filesystems.disks.spaces.driver'))->toBe('s3')
        ->and(config('filesystems.disks.spaces.visibility'))->toBe('private')
        ->and(config('filesystems.disks.spaces.throw'))->toBeTrue()
        ->and(Storage::disk('spaces')->getAdapter())->toBeInstanceOf(AwsS3V3Adapter::class);
});

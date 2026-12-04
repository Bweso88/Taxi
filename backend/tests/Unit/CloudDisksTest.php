<?php

use App\Modules\Core\Support\Files;
use Illuminate\Support\Facades\Storage;

it('déclare les buckets Laravel Cloud avec une région (Cloudflare R2 : « auto »)', function () {
    $json = '[{"disk":"private","is_default":true,"access_key_id":"id","access_key_secret":"secret","bucket":"fls-1",'
        .'"default_region":"","endpoint":"https:\/\/acc.r2.cloudflarestorage.com","url":null,"use_path_style_endpoint":false}]';

    $disk = Files::cloudDisks($json)['private'];

    expect($disk)->toMatchArray(['driver' => 's3', 'bucket' => 'fls-1', 'region' => 'auto', 'endpoint' => 'https://acc.r2.cloudflarestorage.com']);
    expect(Files::cloudDisks(null))->toBe([])->and(Files::cloudDisks('pas du json'))->toBe([]);
});

it('complète la région d\'un disque S3 déclaré sans elle', function () {
    config(['taxi.files_disk' => 'private', 'filesystems.disks.private' => ['driver' => 's3', 'bucket' => 'b', 'key' => 'k', 'secret' => 's']]);

    expect(Files::diskName())->toBe('private')
        ->and(config('filesystems.disks.private.region'))->toBe('auto');
    Storage::forgetDisk('private');
});

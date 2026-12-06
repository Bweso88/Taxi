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

it('bascule sur le bucket Laravel Cloud si le disque choisi est un S3 sans bucket', function () {
    $json = '[{"disk":"private","access_key_id":"id","access_key_secret":"s","bucket":"fls-1","default_region":"auto","endpoint":"https:\/\/r2.example"}]';
    putenv("LARAVEL_CLOUD_DISK_CONFIG={$json}");
    config([
        'taxi.files_disk' => 's3',
        'filesystems.disks.s3' => ['driver' => 's3', 'bucket' => null],
        'filesystems.disks.private' => Files::cloudDisks($json)['private'],
        'filesystems.default' => 'private',
    ]);

    expect(Files::diskName())->toBe('private');
    putenv('LARAVEL_CLOUD_DISK_CONFIG');
});

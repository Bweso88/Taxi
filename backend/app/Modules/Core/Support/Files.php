<?php

namespace App\Modules\Core\Support;

use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Facades\Storage;

/**
 * Disque des fichiers de l'application (justificatifs, photos).
 *
 * Laravel Cloud décrit ses buckets dans LARAVEL_CLOUD_DISK_CONFIG (JSON). Ils sont lus ici pour
 * déclarer des disques S3 complets : le stockage Cloudflare R2 exige une région (« auto »), absente
 * de certaines configurations, ce qui faisait échouer tout envoi ou suppression de fichier.
 */
final class Files
{
    /** Disques S3 décrits par LARAVEL_CLOUD_DISK_CONFIG (pour config/filesystems.php). */
    public static function cloudDisks(?string $json): array
    {
        $entries = json_decode((string) $json, true);
        if (! is_array($entries)) {
            return [];
        }

        $disks = [];
        foreach ($entries as $entry) {
            if (! is_array($entry) || empty($entry['disk']) || empty($entry['bucket'])) {
                continue;
            }
            $disks[$entry['disk']] = [
                'driver' => 's3',
                'key' => $entry['access_key_id'] ?? null,
                'secret' => $entry['access_key_secret'] ?? null,
                'region' => ($entry['default_region'] ?? null) ?: 'auto',
                'bucket' => $entry['bucket'],
                'url' => $entry['url'] ?? null,
                'endpoint' => $entry['endpoint'] ?? null,
                'use_path_style_endpoint' => (bool) ($entry['use_path_style_endpoint'] ?? false),
                'visibility' => 'private',
                'throw' => true,
                'report' => false,
            ];
        }

        return $disks;
    }

    /** Nom du disque, après avoir complété une éventuelle configuration S3 sans région. */
    public static function diskName(): string
    {
        $name = config('taxi.files_disk');
        if (config("filesystems.disks.{$name}.driver") === 's3' && ! config("filesystems.disks.{$name}.region")) {
            config(["filesystems.disks.{$name}.region" => 'auto']);
            Storage::forgetDisk($name);
        }

        return $name;
    }

    public static function disk(): Filesystem
    {
        return Storage::disk(self::diskName());
    }
}

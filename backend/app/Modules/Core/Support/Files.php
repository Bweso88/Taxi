<?php

namespace App\Modules\Core\Support;

use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Throwable;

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
                // Pas de « visibility » : aucun en-tête ACL n'est envoyé (Cloudflare R2 ne gère pas les ACL ;
                // le bucket est privé et les fichiers sont servis par l'API).
                'throw' => true,
                'report' => false,
            ];
        }

        return $disks;
    }

    /**
     * Nom du disque, après avoir complété une éventuelle configuration S3 sans région.
     * Si le disque choisi est un S3 sans bucket (ex. TAXI_FILES_DISK=s3 sans variables AWS_*), le
     * bucket Laravel Cloud est utilisé à la place.
     */
    public static function diskName(): string
    {
        $name = config('taxi.files_disk');
        if (config("filesystems.disks.{$name}.driver") === 's3' && ! config("filesystems.disks.{$name}.bucket")) {
            $cloud = array_keys(self::cloudDisks(env('LARAVEL_CLOUD_DISK_CONFIG')));
            $fallback = in_array(config('filesystems.default'), $cloud, true) ? config('filesystems.default') : ($cloud[0] ?? null);
            if ($fallback && config("filesystems.disks.{$fallback}.bucket")) {
                $name = $fallback;
            }
        }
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

    /**
     * Enregistre un fichier envoyé. En cas d'échec du stockage, l'erreur est journalisée et un message
     * clair est renvoyé sur le champ concerné (au lieu d'une erreur 500 « service indisponible »).
     */
    public static function store(UploadedFile $file, string $directory, string $field): string
    {
        try {
            $path = $file->store($directory, self::diskName());
        } catch (Throwable $e) {
            Log::error('Enregistrement de fichier impossible', ['disk' => config('taxi.files_disk'), 'error' => $e->getMessage()]);
            $path = false;
        }
        if (! $path) {
            throw ValidationException::withMessages([
                $field => 'Le fichier n\'a pas pu être enregistré (stockage indisponible). Réessayez sans le fichier ; le propriétaire peut lancer « php artisan taxi:check-storage » pour le diagnostic.',
            ]);
        }

        return $path;
    }
}

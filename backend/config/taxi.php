<?php

return [
    /*
    | Disque des fichiers (justificatifs de dépenses, photos de véhicules). Fichiers privés,
    | servis uniquement par l'API (droits vérifiés ou lien signé temporaire).
    | En local : « local ». Sur Laravel Cloud / en production : « s3 » (stockage objet), sinon
    | les fichiers seraient perdus à chaque déploiement.
    */
    'files_disk' => env('TAXI_FILES_DISK', 'local'),
];

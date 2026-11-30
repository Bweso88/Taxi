<?php

return [
    /*
    | Disque des fichiers (justificatifs de dépenses, photos de véhicules). Fichiers privés,
    | servis uniquement par l'API (droits vérifiés ou lien signé temporaire).
    | Par défaut : le disque par défaut de l'application (FILESYSTEM_DISK). Sur Laravel Cloud, un
    | bucket attaché devient ce disque (« private ») : rien à configurer. Le disque du serveur
    | n'est pas permanent en production : ne pas y stocker les fichiers.
    */
    'files_disk' => env('TAXI_FILES_DISK', env('FILESYSTEM_DISK', 'local')),
];

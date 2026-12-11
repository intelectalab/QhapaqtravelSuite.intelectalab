<?php

declare(strict_types=1);

return [
    'local_path' => env('BACKUP_LOCAL_PATH', storage_path('app/platform-backups/diarias')),
    'extractions_path' => env('BACKUP_EXTRACTIONS_PATH', storage_path('app/platform-backups/extracciones')),
    'work_path' => env('BACKUP_WORK_PATH', storage_path('app/platform-backups/trabajo')),
    'legacy_path' => env('BACKUP_LEGACY_PATH', storage_path('app/platform-backups/heredadas')),
    'legacy_host_path' => env('BACKUP_LEGACY_HOST_PATH', '/var/backups/kipucontrol'),
    'cms_database' => env('BACKUP_CMS_DATABASE', 'rutaslibres_cms'),
    'pgbackrest_conf_path' => env('PGBACKREST_CONF_PATH', storage_path('app/platform-backups/pgbackrest/conf.d')),
    'pgbackrest_status_path' => env('PGBACKREST_STATUS_PATH', storage_path('app/platform-backups/pgbackrest/estado/info.json')),
    'pgbackrest_stanza' => env('PGBACKREST_STANZA', 'kipucontrol'),
];

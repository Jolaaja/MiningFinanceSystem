<?php

return [
    'directory' => storage_path('app/backups'),
    'retention_days' => (int) env('BACKUP_RETENTION_DAYS', 30),
    'encryption_key' => env('BACKUP_ENCRYPTION_KEY'),
    'mysqldump_binary' => env('BACKUP_MYSQLDUMP_BINARY', 'mysqldump'),
    'mysql_binary' => env('BACKUP_MYSQL_BINARY', 'mysql'),
    'sftp_binary' => env('BACKUP_SFTP_BINARY', 'sftp'),
    'sftp' => [
        'host' => env('BACKUP_SFTP_HOST'),
        'port' => (int) env('BACKUP_SFTP_PORT', 22),
        'username' => env('BACKUP_SFTP_USERNAME'),
        'identity_file' => env('BACKUP_SFTP_IDENTITY_FILE'),
        'known_hosts_file' => env('BACKUP_SFTP_KNOWN_HOSTS_FILE'),
        'remote_path' => env('BACKUP_SFTP_REMOTE_PATH'),
    ],
];

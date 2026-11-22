<?php

return [
    'mfa_not_ready' => 'MFA is not ready. Enroll an authenticator and save recovery codes for every active admin; an active Owner is required. Policy unchanged.',
    'mfa_enforced' => 'All active admins are ready. Required MFA is enabled.',
    'mfa_ready' => 'All active admins have MFA and recovery codes.',

    'database' => 'Database connection',
    'migrations' => 'Database migrations',
    'owner_access' => 'Owner recovery access',
    'account_mfa' => 'Admin MFA and recovery codes',
    'mfa_policy' => 'Required MFA policy',
    'database_or_account_audit' => 'Database or account audit',
    'storage' => 'Writable storage',
    'disk_space' => 'Disk capacity',
    'assets' => 'Built assets',
    'storage_link' => 'Public media link',
    'app_key' => 'Application encryption key',
    'debug' => 'Debug disabled',
    'scheduler' => 'Scheduler heartbeat',
    'scheduled_publishing' => 'Scheduled publishing queue is not overdue',
    'backup' => 'Backup verified within 24 hours',
    'backup_ok' => 'Backup and in-memory restore verified: ',
    'backup_failed' => 'Backup/restore verification failed. Installation data was not replaced. Check disk capacity, permissions, SQLite support and backup integrity.',
];

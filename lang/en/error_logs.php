<?php

return [
    'nav_label' => 'Error Logs',
    'singular' => 'error log',
    'nav_badge_tooltip' => 'Number of unresolved system errors',
    'open_detail' => 'View error details',
    'first_seen_tooltip' => 'First seen: :time',
    'regressed_badge' => 'Regressed',
    'regressed_filter' => 'Recurred after resolution (regression)',
    'unassigned' => 'Unassigned',
    'guest_or_system' => 'Guest / System',
    'copied' => 'Copied',
    'invalid_assignee' => 'Assignee must be a valid active user.',
    'resolution_notes_placeholder' => 'Record the root cause, fix applied, or reason for ignoring…',
    'no_resolution_notes' => 'No resolution notes recorded yet.',

    'trashed_banner_title' => 'This error log is in Trash',
    'trashed_banner_desc' => 'Soft-deleted at :time. Restore it to resume tracking or permanently delete if no longer needed.',
    'regressed_banner_title' => 'This error recurred after previously being marked resolved (Regression)',
    'regressed_banner_desc' => 'Reopened :count time(s) (most recently at :time). Verify that the earlier fix covers all affected code paths.',

    'kpi' => [
        'unresolved' => 'Unresolved',
        'unresolved_meta' => 'Open & Investigating errors',
        'regressed_meta' => ':count recurred after resolution',
        'high_impact' => 'Active Critical & Emergency',
        'high_impact_meta' => 'Requires immediate attention',
        'last_24h' => 'Seen in Last 24 Hours',
        'last_24h_meta' => 'New or recurring errors in 24h',
        'resolved_30d' => 'Resolved (30 Days)',
        'resolved_30d_meta' => 'Errors resolved in the last 30 days',
    ],

    'tabs' => [
        'all' => 'All',
        'unresolved' => 'Unresolved',
        'high_impact' => 'Critical & Emergency',
        'regressed' => 'Regressed',
        'investigating' => 'Investigating',
        'resolved' => 'Resolved',
        'ignored' => 'Ignored',
    ],

    'fields' => [
        'reference_code' => 'Reference Code',
        'severity' => 'Severity',
        'status' => 'Status',
        'error' => 'Error & Summary',
        'summary' => 'Error Summary',
        'source' => 'Source',
        'category' => 'Category',
        'http_status' => 'HTTP Status',
        'error_code' => 'Error / SQL Code',
        'occurrence_count' => 'Occurrences',
        'first_occurred_at' => 'First Seen',
        'last_occurred_at' => 'Last Seen',
        'reopened_count' => 'Reopened',
        'request_method' => 'Method',
        'request_url' => 'URL / Request',
        'route_name' => 'Route Name',
        'affected_user' => 'Affected User',
        'user_agent' => 'Browser / User-Agent',
        'environment' => 'Environment',
        'assigned_to' => 'Assignee',
        'resolved_by' => 'Resolved By',
        'resolved_at' => 'Resolved At',
        'resolution_notes' => 'Resolution Notes',
        'message_excerpt' => 'Message Excerpt',
    ],

    'sources' => [
        'public' => 'Public Website',
        'admin' => 'Admin Panel',
        'client' => 'Buyer Portal',
        'webhook' => 'Webhook',
        'cli' => 'CLI / Scheduler',
        'queue' => 'Queue / Job',
        'mail' => 'Email / SMTP',
        'payment' => 'Payments',
        'system' => 'System',
    ],

    'categories' => [
        'database' => 'Database',
        'http' => 'HTTP & Routing',
        'auth' => 'Auth & Security',
        'mail' => 'Email & SMTP',
        'payment' => 'Payment Gateway',
        'storage' => 'Storage & Files',
        'view' => 'Views & Blade',
        'runtime' => 'PHP Runtime',
        'external' => 'External Services',
        'unknown' => 'General',
    ],

    'http_groups' => [
        '5xx' => 'Server Error (5xx)',
        '4xx' => 'Client / Access (4xx)',
        'none' => 'Non-HTTP (CLI / System)',
    ],

    'actions' => [
        'back_to_list' => 'Back to List',
        'resolve' => 'Mark Resolved',
        'investigate' => 'Investigate',
        'assign' => 'Assign PIC',
        'ignore' => 'Ignore',
        'reopen' => 'Reopen',
        'more' => 'More',
        'copy_summary' => 'Copy Summary',
        'copy_trace' => 'Copy Stack Trace',
        'load_more_occurrences' => 'Load more history',
        'bulk_resolve' => 'Mark Selected Resolved',
        'bulk_assign' => 'Assign PIC to Selected',
        'bulk_ignore' => 'Ignore Selected',
    ],

    'modals' => [
        'resolve_heading' => 'Mark Resolved — :code',
        'investigate_heading' => 'Start Investigation — :code',
        'assign_heading' => 'Assign Owner — :code',
        'ignore_heading' => 'Ignore Error — :code',
        'reopen_heading' => 'Reopen Error — :code',
    ],

    'notices' => [
        'resolved' => 'Error marked as resolved.',
        'investigating' => 'Status updated to Investigating.',
        'assigned' => 'Error assignee updated.',
        'ignored' => 'Error marked as Ignored.',
        'reopened' => 'Error reopened for follow-up.',
        'bulk_resolved' => ':count error log(s) marked as resolved.',
        'bulk_assigned' => 'Assignee updated for :count error log(s).',
        'bulk_ignored' => ':count error log(s) marked as ignored.',
    ],

    'message_heading' => 'Error Message & Details',
    'message_desc' => 'Sanitized error message with secrets and absolute server paths stripped.',
    'stack_trace_heading' => 'Stack Trace',
    'stack_trace_desc' => 'Showing top :count frames without sensitive argument values. Application frames are marked with APP.',
    'context_heading' => 'Sanitized Request Context & Payload',
    'context_desc' => 'Safe headers, request input, and diagnostic context; all tokens/passwords are automatically redacted ([REDACTED]).',
    'timeline_heading' => 'Timeline & Metadata',
    'timezone_note' => 'Displayed in :zone timezone (stored in UTC).',
    'request_heading' => 'Request & Runtime Context',
    'resolution_heading' => 'Resolution Status & Team Notes',
    'occurrences_heading' => 'Occurrence History',
    'occurrences_desc' => 'Showing :shown of :stored stored occurrences (:total total events counted).',
    'occurrences_empty' => 'No individual occurrence records yet.',

    'notify_critical_title' => ':severity error detected (:code)',
    'notify_regressed_title' => 'Resolved error recurred (:code · :severity)',
    'mail_eyebrow' => 'System Error Alert · :severity',
    'mail_subject_critical' => '[:brand] :severity error detected (:code)',
    'mail_subject_regressed' => '[:brand] Error recurred (:code · :severity)',
    'mail_heading_critical' => 'System error detected (:code)',
    'mail_heading_regressed' => 'Previously resolved error recurred (:code)',
    'mail_intro' => 'Hello :name, Gavreka detected a high-priority system error that requires review in the Admin Panel.',
    'mail_security_note' => 'For security, this email omits raw stack traces and request payloads. Open the detail page in the Admin Panel to review full context and suggested fixes.',

    'suggestion_heading' => 'Suggested Fix & Remediation',
    'suggestion_cause' => 'Probable Cause',
    'suggestion_steps' => 'Recommended Investigation & Fix Steps',
    'suggestion_verification' => 'How to Verify',
    'confidence' => [
        'high' => 'High Confidence',
        'medium' => 'Medium Confidence',
        'low' => 'Triage Guide',
    ],
    'related' => [
        'site_settings' => 'Open Site Settings',
        'payment_gateways' => 'Open Payment Gateways',
        'permission_matrix' => 'Open Permission Matrix',
        'operations' => 'Open Operations Page',
    ],

    'suggestions' => [
        'db' => [
            'table_missing' => [
                'title' => 'Missing database table or pending migration',
                'cause' => 'A query attempted to access a table or column that does not exist in the active schema (likely a pending migration).',
                'steps' => [
                    'Inspect pending migrations with: php artisan migrate:status',
                    'Before migrating an active installation, create a verified backup first: php artisan gavreka:backup',
                    'Run additive migrations safely (NEVER use migrate:fresh or db:wipe): php artisan migrate',
                    'Verify that DB_CONNECTION and DB_DATABASE in .env point to the expected database.',
                ],
                'verification' => 'Run php artisan gavreka:health and confirm the migrations check is OK, then re-test the affected flow.',
            ],
            'locked' => [
                'title' => 'SQLite write contention (Database Locked)',
                'cause' => 'Concurrent processes attempted to write to SQLite at the same time (e.g., overlapping scheduler/backup jobs and HTTP writes).',
                'steps' => [
                    'Verify that scheduled commands in routes/console.php use withoutOverlapping() and no duplicate cron entries exist.',
                    'Confirm WAL mode and SQLite busy_timeout are configured properly and no stale PHP/Artisan process holds a lock.',
                    'Avoid running heavy work inside long-lived database transactions.',
                ],
                'verification' => 'Monitor for 15–30 minutes across cron ticks to confirm no new lock errors appear at :location.',
            ],
            'constraint_unique' => [
                'title' => 'Duplicate value on a unique database constraint',
                'cause' => 'An insert or update collided with an existing active record on a unique key (e.g., active translation slug, email, code, or dedupe_key).',
                'steps' => [
                    'Inspect :location and the error message to identify the exact colliding unique column.',
                    'Ensure server-side validation checks uniqueness before persistence and handles race conditions cleanly.',
                    'For content slugs, verify TrashedSlugs (trashed_key) scoping so trashed translations do not block active slugs.',
                ],
                'verification' => 'Repeat the triggering input and verify a clean validation error is returned instead of a QueryException.',
            ],
            'constraint_foreign' => [
                'title' => 'Foreign key integrity violation',
                'cause' => 'A record referenced a missing/deleted parent ID, or a delete attempted to remove a parent row still referenced elsewhere.',
                'steps' => [
                    'Check the parent/child tables named in the SQL error at :location.',
                    'Verify deletion guards (such as UserReferences, in-use statuses, or in-use media) cover all referencing tables.',
                    'Ensure parent-child writes execute in order inside DB::transaction().',
                ],
                'verification' => 'Run an integrity drill (PRAGMA foreign_key_check / backup verification) and re-test the create/delete flow.',
            ],
            'connection_failed' => [
                'title' => 'Database connection or PDO driver failure',
                'cause' => 'The application could not open the SQLite file, the PDO driver is missing, or the database server refused the connection.',
                'steps' => [
                    'Check DB_CONNECTION and DB_DATABASE in .env and clear stale config cache with: php artisan config:clear',
                    'For SQLite, verify the database file exists, the database/ directory is writable by PHP, and php-sqlite3 is installed.',
                    'Ensure adequate free disk space is available for database and WAL files.',
                ],
                'verification' => 'Run php artisan gavreka:health and confirm the database check reports OK.',
            ],
        ],
        'security' => [
            'decrypt_or_key' => [
                'title' => 'Decryption failure or APP_KEY mismatch',
                'cause' => 'An encrypted payload (session cookie, encrypted setting, or gateway credential) is corrupted or does not match the active APP_KEY.',
                'steps' => [
                    'WARNING: NEVER rotate or replace APP_KEY on a live installation without a key migration plan, as encrypted records will become unreadable.',
                    'If triggered only by an old browser session cookie, clear browser cookies and sign in again.',
                    'If triggered by encrypted database fields (settings / payment_gateways / users), compare APP_KEY against recovery.json in the latest verified backup.',
                ],
                'verification' => 'Run php artisan gavreka:backup --verify=<backup-dir> to confirm all encrypted columns decrypt cleanly.',
            ],
        ],
        'assets' => [
            'vite_manifest' => [
                'title' => 'Frontend Vite assets not built (manifest.json missing)',
                'cause' => 'public/build/manifest.json is missing or outdated after frontend asset updates.',
                'steps' => [
                    'Build the production asset bundle: npm run build',
                    'Confirm public/build/manifest.json and public/build/assets/ are readable by the web server.',
                    'Ensure no stale public/hot file remains when Vite dev server is not running.',
                ],
                'verification' => 'Check the Operations page (assets check should be OK) and reload the affected page with zero console errors.',
            ],
        ],
        'mail' => [
            'smtp_transport' => [
                'title' => 'SMTP email delivery failed',
                'cause' => 'SMTP authentication was rejected, host/port/TLS encryption is mismatched, or outbound SMTP traffic is blocked.',
                'steps' => [
                    'Open Settings → Email & Notifications and verify SMTP Host, Port (587 for STARTTLS or 465 for SMTPS), Username, and Password/App Password.',
                    'Ensure the sender email (mail_from_address) is authorized by your SMTP provider.',
                    'Use "Send test email" in Site Settings to obtain direct connection diagnostics.',
                ],
                'verification' => 'Send a test email from Site Settings until delivery succeeds without generating new errors.',
            ],
        ],
        'payment' => [
            'gateway_or_webhook' => [
                'title' => 'Payment Gateway connection or Webhook signature failure',
                'cause' => 'Sandbox/Production credentials are incomplete or mixed up, the webhook signature did not match, or the provider API timed out.',
                'steps' => [
                    'Open Payment Gateways and verify the active mode (Sandbox vs Production) matches the stored credentials.',
                    'Re-copy the Webhook Secret and Webhook URL from Gavreka into the provider dashboard (Midtrans / Xendit / Duitku / TriPay).',
                    'Run the gateway connection test and inspect Payment Webhook Logs for exact rejection reasons.',
                ],
                'verification' => 'Run Test Connection until it succeeds and verify a Sandbox callback end-to-end.',
            ],
        ],
        'storage' => [
            'permission_or_missing' => [
                'title' => 'Storage write permission, disk space, or missing file issue',
                'cause' => 'PHP cannot write to storage/, bootstrap/cache/, or the client_private disk, disk space is exhausted, or public/storage symlink is missing.',
                'steps' => [
                    'Verify write permissions for storage/, bootstrap/cache/, and storage/app/private/client-projects for the PHP runtime user.',
                    'Check available server disk space and run php artisan storage:link if the public/storage symlink is missing.',
                    'For upload errors, align Site Settings upload limits with PHP upload_max_filesize and post_max_size.',
                ],
                'verification' => 'Open Operations and confirm storage, client_private_storage, disk_space, and storage_link all report OK.',
            ],
        ],
        'http' => [
            'csrf_mismatch' => [
                'title' => 'CSRF token mismatch or expired session (HTTP 419)',
                'cause' => 'A form page stayed open past session expiration, or session cookie domain settings conflict with dual-domain routing.',
                'steps' => [
                    'Check SESSION_DOMAIN, SESSION_SECURE_COOKIE, and APP_URL in .env—especially when using dedicated subdomains (admin.gavreka.id / client.gavreka.id).',
                    'Ensure reverse proxies or Cloudflare do not cache HTML pages containing login, contact, or Livewire forms.',
                    'If isolated to a single user leaving a tab idle, refreshing the page typically resolves it.',
                ],
                'verification' => 'Test login, contact form submission, and Livewire actions in a fresh private browser window with zero 419 errors.',
            ],
            'forbidden' => [
                'title' => 'Access denied by server authorization (HTTP 403)',
                'cause' => 'A user requested a route or action without the required permission, or outside their ownership/project isolation scope.',
                'steps' => [
                    'Review the affected user and requested URL/route in the Request Context panel.',
                    'Open the Permission Matrix to verify whether the user role is supposed to hold the required permission.',
                    'If access denial is intentional (e.g., unauthorized probing), mark this entry as Ignored with a brief audit note.',
                ],
                'verification' => 'Confirm with a test account of the affected role that access behavior matches policy.',
            ],
            'rate_limited' => [
                'title' => 'Rate limit exceeded (HTTP 429)',
                'cause' => 'Too many requests hit a throttled endpoint (login, contact, search, invitation, or webhook) within the configured window.',
                'steps' => [
                    'Inspect IP, URL, and occurrence frequency to distinguish bot/brute-force bursts from legitimate high traffic.',
                    'Enable Cloudflare Turnstile for login and contact forms if spam traffic is increasing.',
                    'If triggered by legitimate payment webhooks, review the payment-webhook rate limiter in AppServiceProvider.',
                ],
                'verification' => 'Verify legitimate users can complete requests normally once the rate-limit window resets.',
            ],
            'route_or_method' => [
                'title' => 'Route not found or unsupported HTTP method (:http_status)',
                'cause' => 'A link points to an outdated URL/route, route cache is stale, or a request sent an unsupported HTTP verb.',
                'steps' => [
                    'Inspect the requested URL and HTTP method in Request Context and compare with: php artisan route:list',
                    'Clear any cached routes using: php artisan route:clear',
                    'Fix broken internal links or navigation items if the request originated from inside Gavreka.',
                ],
                'verification' => 'Revisit the URL/action and verify it responds with the expected 200 or redirect.',
            ],
        ],
        'view' => [
            'blade_or_livewire' => [
                'title' => 'Blade template or Livewire component rendering error',
                'cause' => 'An undefined variable or null property was accessed in a Blade view, or a Livewire component state fell out of sync.',
                'steps' => [
                    'Inspect the top APP frame in the Stack Trace at :location.',
                    'Add null-safety checks for view variables and verify Livewire public property hydration.',
                    'Clear compiled Blade views with: php artisan view:clear',
                ],
                'verification' => 'Reload the affected view in both ID and EN locales and Light/Dark modes with zero console errors.',
            ],
        ],
        'external' => [
            'http_timeout' => [
                'title' => 'External service request failed or timed out',
                'cause' => 'An upstream third-party endpoint (Cloudflare Turnstile, WhatsApp API, or Payment Gateway) timed out or DNS lookup failed.',
                'steps' => [
                    'Check the external endpoint URL and credentials configured in Site Settings.',
                    'Confirm the server has outbound HTTPS connectivity and healthy DNS resolution.',
                    'Check the external provider status page if multiple failures occur simultaneously.',
                ],
                'verification' => 'Re-run the integration check (e.g., test WhatsApp or Turnstile verification) and confirm success.',
            ],
        ],
        'php' => [
            'runtime_or_memory' => [
                'title' => 'PHP runtime error, type mismatch, or memory/timeout limit',
                'cause' => 'A TypeError, null dereference, undefined key/method, or PHP memory/execution limit occurred at :location.',
                'steps' => [
                    'Inspect the top APP frame file and line in the Stack Trace (:location).',
                    'Add strict null-guards and type validation before dereferencing input or Eloquent relations.',
                    'If caused by memory or execution timeout, optimize queries with eager loading or chunking.',
                ],
                'verification' => 'Add a regression test under tests/Feature/ and run php artisan test until all tests pass.',
            ],
        ],
        'generic' => [
            'triage' => [
                'title' => 'General diagnostic triage guide (:exception)',
                'cause' => 'An error occurred in :source (category: :category) at :location with the details recorded in the error message.',
                'steps' => [
                    'Review the full error message and highlighted APP frames in the Stack Trace to pinpoint the root line.',
                    'Use Occurrence History (timestamps, URLs, affected users) to reproduce the error in local/QA.',
                    'Check the Operations page (php artisan gavreka:health) and storage/logs/laravel.log for surrounding context.',
                    'Once fixed and verified, document the root cause in Resolution Notes and click Mark Resolved.',
                ],
                'verification' => 'Reproduce the original triggering action and verify no further occurrences are logged.',
            ],
        ],
    ],
];

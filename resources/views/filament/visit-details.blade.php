<div class="space-y-6">
    <p class="text-sm text-gray-500 dark:text-gray-400">{{ __('analytics.details_notice') }}</p>
    <dl class="grid grid-cols-1 gap-4 sm:grid-cols-2">
        @foreach([
            'time' => $record->visited_at->setTimezone(\App\Filament\Shared\ResourceTable::zone())->format('d M Y H:i:s T'),
            'page' => $record->path, 'title' => $record->title, 'ip' => $record->ip_address,
            'browser' => trim($record->browser.' '.$record->browser_version), 'os' => $record->os,
            'device' => __('analytics.devices.'.$record->device), 'language' => $record->accept_language,
            'country' => $record->country, 'region' => $record->region, 'city' => $record->city, 'timezone' => $record->timezone,
            'geo_status' => __('analytics.geo.'.$record->geo_status), 'referrer' => $record->referrer_host,
            'bot' => $record->is_bot ? __('admin.yes') : __('admin.no'),
            'counted' => $record->is_counted ? __('admin.yes') : __('admin.no'),
            'user_agent' => $record->user_agent,
        ] as $label => $value)
            <div class="min-w-0"><dt class="text-sm text-gray-500 dark:text-gray-400">{{ __('analytics.'.$label) }}</dt><dd class="mt-1 text-sm break-all">{{ $value ?: __('analytics.unavailable') }}</dd></div>
        @endforeach
    </dl>
</div>

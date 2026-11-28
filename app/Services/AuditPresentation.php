<?php

namespace App\Services;

use App\Filament\Resources\ActivityResource;
use App\Models\Activity;
use App\Models\BuyerProfile;
use App\Models\Category;
use App\Models\ClientInvitationStatus;
use App\Models\ClientMilestone;
use App\Models\ClientMilestoneStatus;
use App\Models\ClientPaymentStatus;
use App\Models\ClientPaymentTerm;
use App\Models\ClientProject;
use App\Models\ClientProjectStatus;
use App\Models\ContactStatus;
use App\Models\ErrorSeverity;
use App\Models\ErrorStatus;
use App\Models\PaymentGateway;
use App\Models\ProjectStatus;
use App\Models\PublicationStatus;
use App\Models\QueueChannel;
use App\Models\QueueStatus;
use App\Models\User;
use App\Support\Locales;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Read-only presentation of an audit entry. Values are formatted for people; stored audit data is never altered.
 */
class AuditPresentation
{
    private const IMAGE_FIELDS = ['cover_image', 'gallery', 'path', 'avatar', 'logo', 'favicon', 'share_image'];

    private const USER_FIELDS = [
        'author_id', 'owner_id', 'user_id', 'invited_by', 'revoked_by', 'estimation_approved_by', 'decided_by',
        'assignee_id', 'assigned_to', 'completed_by', 'buyer_checked_by', 'resolved_by', 'requested_by', 'uploaded_by',
        'verified_by', 'initiated_by', 'submitted_by', 'reviewed_by', 'triggered_by', 'approved_by', 'admin_replied_by',
        'created_by', 'updated_by', 'deleted_by',
    ];

    private const STATUS_FIELDS = ['publication_status_id', 'from_status_id', 'to_status_id', 'contact_status_id', 'invitation_status_id', 'client_project_status_id', 'milestone_status_id', 'payment_status_id', 'error_status_id', 'error_severity_id', 'queue_channel_id', 'queue_status_id'];

    public static function images(string $key, mixed $value, array $snapshot): array
    {
        $field = $key === 'value' ? ($snapshot['key'] ?? '') : $key;
        if (! in_array($field, self::IMAGE_FIELDS, true)) {
            return [];
        }
        if (is_string($value) && str_starts_with($value, '[')) {
            $value = json_decode($value, true);
        }
        $paths = is_array($value) ? $value : [$value];

        return array_values(array_filter($paths, fn ($path) => is_string($path) && ! str_contains($path, '..') && preg_match('#^(images|attachments)/[a-zA-Z0-9/_-]+\.(png|jpe?g|webp)$#i', $path) && Storage::disk('public')->exists($path)));
    }

    public static function label(string $key): string
    {
        $translation = 'admin.fields.'.$key;

        return __($translation) === $translation ? Str::headline($key) : __($translation);
    }

    /**
     * @return array{meta: array<string, mixed>, rows: array<int, array<string, mixed>>, changed: int}
     */
    public static function present(Activity $record): array
    {
        $properties = $record->properties;
        $old = (array) ($properties['old'] ?? []);
        $new = (array) ($properties['attributes'] ?? []);
        $changedFields = (array) ($properties['changed_fields'] ?? []);
        $keys = array_values(array_unique(array_merge(array_keys($old), array_keys($new))));
        $names = self::lookups([$old, $new]);
        $rows = [];

        foreach ($keys as $key) {
            $before = $old[$key] ?? null;
            $after = $new[$key] ?? null;
            $changed = in_array($key, $changedFields, true) || $before !== $after;
            $beforeValue = self::value($key, $before, $names);
            $afterValue = self::value($key, $after, $names);
            $diff = LineDiff::compare($beforeValue['text'], $afterValue['text']);
            $rows[] = [
                'key' => $key,
                'label' => self::label($key),
                'changed' => $changed,
                'before' => $beforeValue + ['lines' => $diff['before'], 'images' => self::images($key, $before, $old)],
                'after' => $afterValue + ['lines' => $diff['after'], 'images' => self::images($key, $after, $new)],
            ];
        }
        // Changed fields first, keeping the recorded order inside each group.
        usort($rows, fn ($a, $b) => $b['changed'] <=> $a['changed']);

        return [
            'meta' => [
                'actor' => $properties['actor_name'] ?? $record->causer?->name ?? __('admin.system'),
                'time' => $record->created_at?->timezone(self::zone())->translatedFormat(self::format().':s'),
                'module' => ActivityResource::moduleLabel($record->subject_type),
                'event' => $record->event,
                'subject' => $record->subject_id,
                'locale' => $properties['locale'] ?? null,
            ],
            'rows' => $rows,
            'changed' => count(array_filter($rows, fn ($row) => $row['changed'])),
        ];
    }

    /**
     * @return array{kind: string, text: string}
     */
    public static function value(string $key, mixed $value, array $names = []): array
    {
        if ($value === '[REDACTED]' || $value === '[UNAVAILABLE]') {
            return ['kind' => 'redacted', 'text' => ''];
        }
        if ($value === null) {
            return ['kind' => 'null', 'text' => ''];
        }
        if ($value === '' || $value === []) {
            return ['kind' => 'empty', 'text' => ''];
        }
        if (is_bool($value) || (str_starts_with($key, 'is_') && in_array($value, [0, 1, '0', '1'], true))) {
            return ['kind' => 'boolean', 'text' => (bool) $value ? __('admin.yes') : __('admin.no')];
        }
        if (is_string($value) && preg_match('/^[\[{]/', ltrim($value)) && is_array($decoded = json_decode($value, true))) {
            $value = $decoded;
        }
        if (is_array($value)) {
            $value = self::readableList($value);

            return ['kind' => 'json', 'text' => is_string($value) ? $value : json_encode($value, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)];
        }
        if (is_string($value) && isset($names[$value]) && (in_array($key, array_merge(self::USER_FIELDS, self::STATUS_FIELDS, ['project_status_id', 'category_id', 'buyer_profile_id', 'client_project_id', 'client_milestone_id', 'payment_gateway_id', 'client_payment_term_id']), true))) {
            return ['kind' => 'reference', 'text' => $names[$value]];
        }
        if (is_string($value) && str_ends_with($key, '_at') && preg_match('/^\d{4}-\d{2}-\d{2}[ T]\d{2}:\d{2}/', $value)) {
            try {
                return ['kind' => 'date', 'text' => Carbon::parse($value, 'UTC')->timezone(self::zone())->translatedFormat(self::format())];
            } catch (\Throwable) {
                // Fall through to the raw stored text.
            }
        }

        return ['kind' => 'text', 'text' => (string) (is_scalar($value) ? $value : json_encode($value))];
    }

    /** Relation snapshots ([{id, name}, …]) read best as one name per line. */
    private static function readableList(array $value): array|string
    {
        if (array_is_list($value) && $value !== [] && collect($value)->every(fn ($item) => is_array($item) && array_key_exists('name', $item))) {
            return collect($value)->pluck('name')->join("\n");
        }
        if (array_is_list($value) && collect($value)->every(fn ($item) => is_scalar($item))) {
            return collect($value)->join("\n");
        }
        if (collect(array_keys($value))->sort()->values()->all() === collect(Locales::codes())->sort()->values()->all()) {
            return collect(Locales::codes())->map(fn ($code) => strtoupper($code).': '.($value[$code] ?? ''))->join("\n");
        }

        return $value;
    }

    /**
     * One query per reference type, collecting IDs from both before and after snapshots.
     *
     * @param  array<int, array<string, mixed>>  $snapshots
     */
    private static function lookups(array $snapshots): array
    {
        $ids = fn (array $fields) => collect($snapshots)
            ->flatMap(fn (array $values) => collect($fields)->map(fn ($field) => $values[$field] ?? null))
            ->filter(fn ($id) => is_string($id) && $id !== '')
            ->unique()
            ->values()
            ->all();
        $names = [];
        if ($users = $ids(self::USER_FIELDS)) {
            $names += User::withTrashed()->whereIn('id', $users)->pluck('name', 'id')->all();
        }
        if ($statuses = $ids(self::STATUS_FIELDS)) {
            $statusModels = [
                'publication_statuses' => PublicationStatus::class,
                'contact_statuses' => ContactStatus::class,
                'client_project_statuses' => ClientProjectStatus::class,
                'client_invitation_statuses' => ClientInvitationStatus::class,
                'client_milestone_statuses' => ClientMilestoneStatus::class,
                'client_payment_statuses' => ClientPaymentStatus::class,
                'error_statuses' => ErrorStatus::class,
                'error_severities' => ErrorSeverity::class,
                'queue_channels' => QueueChannel::class,
                'queue_statuses' => QueueStatus::class,
            ];
            foreach ($statusModels as $table => $modelClass) {
                if (Schema::hasTable($table)) {
                    $names += $modelClass::withTrashed()->whereIn('id', $statuses)->get()->mapWithKeys(fn ($s) => [$s->id => $s->label])->all();
                }
            }
        }
        if (($projectStatuses = $ids(['project_status_id'])) && Schema::hasTable('project_statuses')) {
            $names += ProjectStatus::withTrashed()->whereIn('id', $projectStatuses)->get()->mapWithKeys(fn ($s) => [$s->id => $s->label])->all();
        }
        if (($categories = $ids(['category_id'])) && Schema::hasTable('categories')) {
            $names += Category::withTrashed()->whereIn('id', $categories)->get()->mapWithKeys(fn ($c) => [$c->id => $c->label])->all();
        }
        if (($buyers = $ids(['buyer_profile_id'])) && Schema::hasTable('buyer_profiles')) {
            $names += BuyerProfile::withTrashed()->with('user')->whereIn('id', $buyers)->get()->mapWithKeys(fn ($b) => [$b->id => $b->display_name])->all();
        }
        if (($clientProjects = $ids(['client_project_id'])) && Schema::hasTable('client_projects')) {
            $names += ClientProject::withTrashed()->whereIn('id', $clientProjects)->get()->mapWithKeys(fn ($p) => [$p->id => $p->code.' — '.$p->title])->all();
        }
        if (($milestones = $ids(['client_milestone_id'])) && Schema::hasTable('client_milestones')) {
            $names += ClientMilestone::withTrashed()->whereIn('id', $milestones)->pluck('title', 'id')->all();
        }
        if (($gateways = $ids(['payment_gateway_id'])) && Schema::hasTable('payment_gateways')) {
            $names += PaymentGateway::withTrashed()->whereIn('id', $gateways)->get()->mapWithKeys(fn ($g) => [$g->id => $g->label.' ('.$g->code.')'])->all();
        }
        if (($terms = $ids(['client_payment_term_id'])) && Schema::hasTable('client_payment_terms')) {
            $names += ClientPaymentTerm::withTrashed()->whereIn('id', $terms)->get()->mapWithKeys(fn ($t) => [$t->id => $t->invoice_number.' — '.$t->title])->all();
        }

        return $names;
    }

    private static function zone(): string
    {
        return app(SiteSettings::class)->get('timezone', 'Asia/Jakarta');
    }

    private static function format(): string
    {
        return app(SiteSettings::class)->get('date_format', 'd M Y').' '.app(SiteSettings::class)->get('time_format', 'H:i');
    }
}

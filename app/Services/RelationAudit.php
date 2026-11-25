<?php

namespace App\Services;

use Illuminate\Database\Eloquent\Model;

class RelationAudit
{
    public const RELATIONS = ['tags', 'members', 'roles', 'permissions', 'handlers', 'assignees', 'buyers'];

    private const PIVOT_ATTRIBUTES = ['is_primary', 'is_primary_buyer', 'project_role_label', 'revoked_at'];

    public static function snapshot(Model $m): array
    {
        $out = [];
        foreach (self::RELATIONS as $relation) {
            if (method_exists($m, $relation)) {
                $out[$relation] = $m->$relation()->get()->map(function ($r): array {
                    $entry = [
                        'id' => $r->id,
                        'name' => $r->name ?? $r->slug ?? $r->id,
                    ];
                    $pivot = $r->pivot ?? null;
                    foreach (self::PIVOT_ATTRIBUTES as $attr) {
                        if ($pivot && array_key_exists($attr, $pivot->getAttributes())) {
                            $entry[$attr] = $pivot->getAttribute($attr);
                        } elseif (array_key_exists($attr, $r->getAttributes())) {
                            $entry[$attr] = $r->getAttribute($attr);
                        }
                    }

                    return $entry;
                })->sortBy('id')->values()->all();
            }
        }

        return $out;
    }

    public static function record(Model $m, array $before): void
    {
        $after = self::snapshot($m);
        if ($before === $after) {
            return;
        }
        $changed = array_keys(array_filter(
            $after,
            fn (mixed $value, string $key): bool => ($before[$key] ?? null) !== $value,
            ARRAY_FILTER_USE_BOTH,
        ));
        activity('gavreka')->performedOn($m)->causedBy(auth()->user())->event('relations_updated')->withProperties([
            'old' => $before,
            'attributes' => $after,
            'changed_fields' => $changed ?: array_keys($after),
        ])->log(class_basename($m).': relations updated');
    }
}

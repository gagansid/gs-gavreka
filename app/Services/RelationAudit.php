<?php

namespace App\Services;

use Illuminate\Database\Eloquent\Model;

class RelationAudit
{
    public static function snapshot(Model $m): array
    {
        $out = [];
        foreach (['tags', 'members', 'roles', 'permissions'] as $relation) {
            if (method_exists($m, $relation)) {
                $out[$relation] = $m->$relation()->get()->map(fn ($r) => ['id' => $r->id, 'name' => $r->name ?? $r->slug])->sortBy('id')->values()->all();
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
        activity('gavreka')->performedOn($m)->causedBy(auth()->user())->event('relations_updated')->withProperties(['old' => $before, 'attributes' => $after, 'changed_fields' => array_keys($after)])->log(class_basename($m).': relations updated');
    }
}

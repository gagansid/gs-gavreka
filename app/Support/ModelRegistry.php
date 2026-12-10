<?php

namespace App\Support;

use App\Models\BusinessModel;
use App\Models\Tag;
use App\Models\User;
use App\Services\LocalBackup;
use App\Services\Retention;
use App\Services\UserReferences;
use Illuminate\Database\Eloquent\Model;

/**
 * Central auto-discovery registry for BusinessModel subclasses.
 *
 * Eliminates multi-file "shotgun surgery" when cloning this core platform and
 * adding new business modules: new BusinessModel classes placed in app/Models or
 * app/Domains automatically participate in UserReferences audit protection,
 * manual Trash retention, LocalBackup encrypted-column verification,
 * RecordPolicy authorization, and AccessSeeder CRUD permission seeding.
 */
final class ModelRegistry
{
    /** @var list<class-string<BusinessModel>>|null */
    private static ?array $discovered = null;

    /** @var list<class-string<BusinessModel>> */
    private static array $runtimeRegistered = [];

    /**
     * Register additional BusinessModel classes at runtime (useful for modular packages or tests).
     *
     * @param  class-string<BusinessModel>  ...$classes
     */
    public static function register(string ...$classes): void
    {
        foreach ($classes as $class) {
            if (is_subclass_of($class, BusinessModel::class) && ! in_array($class, self::$runtimeRegistered, true)) {
                self::$runtimeRegistered[] = $class;
            }
        }
    }

    public static function flush(bool $clearRuntime = true): void
    {
        self::$discovered = null;
        if ($clearRuntime) {
            self::$runtimeRegistered = [];
        }
    }

    /**
     * @return list<class-string<BusinessModel>>
     */
    public static function businessModels(): array
    {
        if (self::$discovered === null) {
            self::$discovered = self::discoverFromConfiguredPaths();
        }

        return array_values(array_unique(array_merge(self::$discovered, self::$runtimeRegistered)));
    }

    /**
     * All database tables carrying created_by / updated_by / deleted_by columns.
     *
     * @param  list<string>  $coreTables
     * @return list<string>
     */
    public static function auditTables(array $coreTables = UserReferences::AUDIT_TABLES): array
    {
        $tables = $coreTables;

        foreach (self::businessModels() as $class) {
            $table = (new $class)->getTable();
            if ($table !== '' && ! in_array($table, $tables, true)) {
                $tables[] = $table;
            }
        }

        return $tables;
    }

    /**
     * Ordered list of soft-deletable models participating in manual Trash retention.
     * Newly discovered domain models are inserted before master/user tables so freed
     * foreign-key references can be pruned cleanly in the same retention pass.
     *
     * @param  list<class-string<Model>>  $coreOrdered
     * @return list<class-string<Model>>
     */
    public static function trashModels(array $coreOrdered = Retention::TRASH_MODELS): array
    {
        $extras = [];
        foreach (self::businessModels() as $class) {
            if (in_array($class, $coreOrdered, true)) {
                continue;
            }
            if (! $class::participatesInTrashRetention()) {
                continue;
            }
            $extras[] = $class;
        }

        if ($extras === []) {
            return $coreOrdered;
        }

        usort($extras, static function (string $a, string $b): int {
            $priorityDiff = $a::trashRetentionPriority() <=> $b::trashRetentionPriority();

            return $priorityDiff !== 0 ? $priorityDiff : strcmp($a, $b);
        });

        $anchorIndex = array_search(Tag::class, $coreOrdered, true);
        if ($anchorIndex === false) {
            $anchorIndex = array_search(User::class, $coreOrdered, true);
        }
        if ($anchorIndex === false) {
            return array_values(array_merge($coreOrdered, $extras));
        }

        return array_values(array_merge(
            array_slice($coreOrdered, 0, (int) $anchorIndex),
            $extras,
            array_slice($coreOrdered, (int) $anchorIndex),
        ));
    }

    /**
     * Map of table => encrypted column names verified during backup restore drills.
     *
     * @param  array<string, list<string>>  $coreEncrypted
     * @return array<string, list<string>>
     */
    public static function encryptedColumns(array $coreEncrypted = LocalBackup::ENCRYPTED_COLUMNS): array
    {
        $map = $coreEncrypted;

        foreach (self::businessModels() as $class) {
            $instance = new $class;
            $table = $instance->getTable();
            if ($table === '') {
                continue;
            }

            foreach ($instance->getCasts() as $column => $cast) {
                if (! is_string($cast)) {
                    continue;
                }
                if ($cast === 'encrypted' || str_starts_with($cast, 'encrypted:')) {
                    $existing = $map[$table] ?? [];
                    if (! in_array($column, $existing, true)) {
                        $map[$table][] = $column;
                    }
                }
            }
        }

        return $map;
    }

    /**
     * Custom CRUD permission prefixes declared by discovered BusinessModel subclasses.
     *
     * @return list<string>
     */
    public static function permissionPrefixes(): array
    {
        $prefixes = [];

        foreach (self::businessModels() as $class) {
            $prefix = $class::permissionPrefix();
            if (is_string($prefix) && $prefix !== '' && ! in_array($prefix, $prefixes, true)) {
                $prefixes[] = $prefix;
            }
        }

        return $prefixes;
    }

    /**
     * @return list<class-string<BusinessModel>>
     */
    private static function discoverFromConfiguredPaths(): array
    {
        $paths = config('platform.model_paths');
        if (! is_array($paths) || $paths === []) {
            $paths = [app_path('Models'), app_path('Domains')];
        }

        $appRoot = realpath(app_path()) ?: app_path();
        $found = [];

        foreach ($paths as $dir) {
            if (! is_string($dir) || $dir === '' || ! is_dir($dir)) {
                continue;
            }

            $iterator = new \RecursiveIteratorIterator(
                new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS),
            );

            foreach ($iterator as $file) {
                if (! $file instanceof \SplFileInfo || ! $file->isFile() || $file->getExtension() !== 'php') {
                    continue;
                }

                $realPath = $file->getRealPath() ?: $file->getPathname();
                $fqcn = self::resolveClassName($realPath, $appRoot);
                if ($fqcn === null || ! class_exists($fqcn)) {
                    continue;
                }

                if (! is_subclass_of($fqcn, BusinessModel::class)) {
                    continue;
                }

                $reflection = new \ReflectionClass($fqcn);
                if ($reflection->isAbstract()) {
                    continue;
                }

                /** @var class-string<BusinessModel> $fqcn */
                $found[] = $fqcn;
            }
        }

        $found = array_values(array_unique($found));
        sort($found);

        return $found;
    }

    private static function resolveClassName(string $filePath, string $appRoot): ?string
    {
        $prefix = rtrim($appRoot, DIRECTORY_SEPARATOR).DIRECTORY_SEPARATOR;
        if (str_starts_with($filePath, $prefix)) {
            $relative = substr($filePath, strlen($prefix));
            if (str_ends_with($relative, '.php')) {
                $relative = substr($relative, 0, -4);
            }

            return 'App\\'.str_replace(['/', '\\'], '\\', $relative);
        }

        $head = @file_get_contents($filePath, false, null, 0, 8192);
        if (! is_string($head) || $head === '') {
            return null;
        }

        if (preg_match('/^\s*abstract\s+class\s+/m', $head) === 1) {
            return null;
        }
        if (preg_match('/^\s*(?:final\s+|readonly\s+)*class\s+([A-Za-z_][A-Za-z0-9_]*)\b/m', $head, $classMatch) !== 1) {
            return null;
        }

        $namespace = '';
        if (preg_match('/^\s*namespace\s+([A-Za-z_][A-Za-z0-9_\\\\]*)\s*;/m', $head, $nsMatch) === 1) {
            $namespace = $nsMatch[1].'\\';
        }

        $fqcn = $namespace.$classMatch[1];
        if (! class_exists($fqcn, false)) {
            require_once $filePath;
        }

        return $fqcn;
    }
}

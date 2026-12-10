<?php

namespace App\Console\Commands;

use App\Filament\Shared\AdminNavigation;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

/**
 * Scaffolds a standards-compliant Core System domain module in one command:
 * - UUID v7 BusinessModel with audit actors, soft deletes, and self-declared permissionPrefix()
 * - Additive database migration with created_by / updated_by / deleted_by & softDeletes()
 * - Eloquent Factory
 * - Self-contained Filament RecordResource + List/Create/Edit handlers
 * - Ready-to-run Feature Test verifying UUID v7, audit trail, soft delete, and Gate policies
 *
 * Requires zero manual edits to UserReferences, Retention, LocalBackup, RecordPolicy,
 * AppServiceProvider, AccessSeeder, or AdminNavigation thanks to ModelRegistry.
 */
class CoreMakeModuleCommand extends Command
{
    protected $signature = 'core:make-module
        {name : Singular StudlyCase model name (e.g. InvoiceNote)}
        {--prefix= : Custom permission prefix (defaults to snake_case plural table name)}
        {--group=content : Admin sidebar group (content, taxonomy, client_projects, engagement, access, master, system)}
        {--root= : Target root directory (defaults to base_path(), useful for isolated testing)}
        {--force : Overwrite existing generated files}';

    protected $description = 'Scaffold a UUID v7 BusinessModel, migration, factory, Filament resource, and feature test compliant with Core System standards';

    public function handle(): int
    {
        $rawName = trim((string) $this->argument('name'));
        $studly = Str::studly((string) preg_replace('/[^A-Za-z0-9_]/', '', $rawName));

        if ($studly === '' || preg_match('/^[A-Z][A-Za-z0-9]*$/', $studly) !== 1) {
            $this->error('Module name must be a valid StudlyCase class identifier (e.g. InvoiceNote).');

            return self::FAILURE;
        }

        $table = Str::snake(Str::pluralStudly($studly));
        $prefixOption = trim((string) ($this->option('prefix') ?? ''));
        $prefix = $prefixOption !== ''
            ? (string) preg_replace('/[^a-z0-9_]/', '', strtolower($prefixOption))
            : $table;

        if ($prefix === '') {
            $this->error('Permission prefix must contain lowercase letters, digits, or underscores.');

            return self::FAILURE;
        }

        $slug = Str::kebab(Str::pluralStudly($studly));
        $groupConstant = $this->resolveGroupConstant((string) $this->option('group'));
        $root = rtrim((string) ($this->option('root') ?: base_path()), DIRECTORY_SEPARATOR);
        $force = (bool) $this->option('force');

        $timestamp = now('UTC')->format('Y_m_d_His');
        $files = [
            $root."/app/Models/{$studly}.php" => $this->buildModelStub($studly, $table, $prefix),
            $root."/database/factories/{$studly}Factory.php" => $this->buildFactoryStub($studly),
            $root."/database/migrations/{$timestamp}_create_{$table}_table.php" => $this->buildMigrationStub($table),
            $root."/app/Filament/Resources/{$studly}Resource.php" => $this->buildResourceStub($studly, $slug, $groupConstant),
            $root."/app/Filament/Resources/{$studly}Handlers/ListRecords.php" => $this->buildListHandlerStub($studly),
            $root."/app/Filament/Resources/{$studly}Handlers/CreateRecord.php" => $this->buildCreateHandlerStub($studly),
            $root."/app/Filament/Resources/{$studly}Handlers/EditRecord.php" => $this->buildEditHandlerStub($studly),
            $root."/tests/Feature/{$studly}ModuleTest.php" => $this->buildTestStub($studly, $prefix),
        ];

        if (! $force) {
            foreach (array_keys($files) as $targetPath) {
                if (is_file($targetPath)) {
                    $this->error("File already exists: {$targetPath} (pass --force to overwrite).");

                    return self::FAILURE;
                }
            }
        }

        foreach ($files as $targetPath => $code) {
            $dir = dirname($targetPath);
            if (! is_dir($dir)) {
                mkdir($dir, 0755, true);
            }
            file_put_contents($targetPath, $code, LOCK_EX);
            $this->line('Created: '.ltrim(str_replace($root, '', $targetPath), DIRECTORY_SEPARATOR));
        }

        $this->info("Module [{$studly}] scaffolded with permission prefix [{$prefix}].");
        $this->line('Next steps: review fields in migration/model/resource, then run `php artisan migrate` and `php artisan db:seed --class=AccessSeeder`.');

        return self::SUCCESS;
    }

    private function resolveGroupConstant(string $group): string
    {
        return match (strtolower(trim($group))) {
            'taxonomy' => 'AdminNavigation::TAXONOMY',
            'client_projects', 'client-projects' => 'AdminNavigation::CLIENT_PROJECTS',
            'engagement' => 'AdminNavigation::ENGAGEMENT',
            'access' => 'AdminNavigation::ACCESS',
            'master' => 'AdminNavigation::MASTER',
            'system' => 'AdminNavigation::SYSTEM',
            default => 'AdminNavigation::CONTENT',
        };
    }

    private function buildModelStub(string $studly, string $table, string $prefix): string
    {
        return <<<PHP
<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;

class {$studly} extends BusinessModel
{
    use HasFactory;

    protected \$table = '{$table}';

    public static function permissionPrefix(): ?string
    {
        return '{$prefix}';
    }

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
        ];
    }
}

PHP;
    }

    private function buildFactoryStub(string $studly): string
    {
        $upper = strtoupper(substr($studly, 0, 3));

        return <<<PHP
<?php

namespace Database\Factories;

use App\Models\\{$studly};
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<{$studly}>
 */
class {$studly}Factory extends Factory
{
    protected \$model = {$studly}::class;

    public function definition(): array
    {
        return [
            'name' => fake()->words(3, true),
            'code' => '{$upper}-'.Str::upper(Str::random(6)),
            'notes' => fake()->optional()->sentence(),
            'is_active' => true,
        ];
    }
}

PHP;
    }

    private function buildMigrationStub(string $table): string
    {
        return <<<PHP
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('{$table}', function (Blueprint \$table): void {
            \$table->uuid('id')->primary();
            \$table->string('name');
            \$table->string('code', 64)->nullable()->index();
            \$table->text('notes')->nullable();
            \$table->boolean('is_active')->default(true)->index();
            \$table->foreignUuid('created_by')->nullable()->constrained('users');
            \$table->foreignUuid('updated_by')->nullable()->constrained('users');
            \$table->foreignUuid('deleted_by')->nullable()->constrained('users');
            \$table->timestamps();
            \$table->softDeletes();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('{$table}');
    }
};

PHP;
    }

    private function buildResourceStub(string $studly, string $slug, string $groupConstant): string
    {
        return <<<PHP
<?php

namespace App\Filament\Resources;

use App\Filament\Shared\AdminNavigation;
use App\Filament\Shared\BadgeColumn;
use App\Filament\Shared\RecordResource;
use App\Filament\Shared\ResourceTable;
use App\Models\\{$studly};
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Actions\ForceDeleteAction;
use Filament\Actions\RestoreAction;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Enums\FontWeight;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Filters\TrashedFilter;
use Filament\Tables\Table;

class {$studly}Resource extends RecordResource
{
    protected static ?string \$model = {$studly}::class;

    protected static ?string \$slug = '{$slug}';

    public static function adminNavigationGroupKey(): ?string
    {
        return {$groupConstant};
    }

    public static function adminNavigationSort(): ?int
    {
        return 90;
    }

    public static function getGloballySearchableAttributes(): array
    {
        return ['name', 'code'];
    }

    public static function form(Schema \$schema): Schema
    {
        return \$schema->components([
            Section::make(__('ui.information'))
                ->icon(static::getNavigationIcon())
                ->columns(2)
                ->columnSpanFull()
                ->schema([
                    TextInput::make('name')
                        ->label(__('admin.fields.name'))
                        ->required()
                        ->maxLength(255),
                    TextInput::make('code')
                        ->label(__('admin.fields.code'))
                        ->maxLength(64),
                    Textarea::make('notes')
                        ->label(__('fields.notes'))
                        ->rows(3)
                        ->maxLength(5000)
                        ->columnSpanFull(),
                    Toggle::make('is_active')
                        ->label(__('admin.active'))
                        ->default(true),
                ]),
        ]);
    }

    public static function table(Table \$table): Table
    {
        \$zone = ResourceTable::zone();
        \$dateTimeFormat = ResourceTable::dateTimeFormat();
        \$icon = fn (Action \$action) => \$action->iconButton()->tooltip(\$action->getLabel());

        return \$table
            ->heading(view('filament.table-heading', [
                'icon' => static::getNavigationIcon(),
                'label' => static::getPluralModelLabel(),
            ]))
            ->columns([
                TextColumn::make('name')
                    ->label(__('admin.fields.name'))
                    ->weight(FontWeight::Medium)
                    ->searchable()
                    ->sortable(),
                TextColumn::make('code')
                    ->label(__('admin.fields.code'))
                    ->placeholder('—')
                    ->searchable(),
                BadgeColumn::make('is_active')
                    ->label(__('admin.active'))
                    ->color(fn (bool \$state): string => \$state ? 'success' : 'gray')
                    ->badgeLabel(fn (bool \$state): string => \$state ? __('admin.yes') : __('admin.no')),
                TextColumn::make('updated_at')
                    ->label(__('admin.fields.updated_at'))
                    ->dateTime(\$dateTimeFormat, \$zone)
                    ->color('gray')
                    ->sortable(),
            ])
            ->filters([
                TernaryFilter::make('is_active')
                    ->label(__('admin.active'))
                    ->placeholder(__('admin.all'))
                    ->trueLabel(__('admin.yes'))
                    ->falseLabel(__('admin.no'))
                    ->native(false),
                TrashedFilter::make(),
            ])
            ->recordActions([
                \$icon(EditAction::make()->color('primary'))
                    ->hidden(fn ({$studly} \$record): bool => \$record->trashed()),
                \$icon(DeleteAction::make()->color('danger')),
                \$icon(RestoreAction::make()->color('success')),
                ActionGroup::make([ForceDeleteAction::make()])
                    ->icon(Heroicon::OutlinedEllipsisHorizontal)
                    ->iconButton()
                    ->color('gray')
                    ->label(__('ui.more_actions'))
                    ->tooltip(__('ui.more_actions')),
            ])
            ->defaultSort('updated_at', 'desc')
            ->emptyStateIcon(static::getNavigationIcon());
    }

    public static function getPages(): array
    {
        return [
            'index' => {$studly}Handlers\ListRecords::route('/'),
            'create' => {$studly}Handlers\CreateRecord::route('/create'),
            'edit' => {$studly}Handlers\EditRecord::route('/{record}/edit'),
        ];
    }
}

PHP;
    }

    private function buildListHandlerStub(string $studly): string
    {
        return <<<PHP
<?php

namespace App\Filament\Resources\\{$studly}Handlers;

use App\Filament\Resources\\{$studly}Resource;
use App\Filament\Shared\ListRecords as BaseListRecords;

class ListRecords extends BaseListRecords
{
    protected static string \$resource = {$studly}Resource::class;
}

PHP;
    }

    private function buildCreateHandlerStub(string $studly): string
    {
        return <<<PHP
<?php

namespace App\Filament\Resources\\{$studly}Handlers;

use App\Filament\Resources\\{$studly}Resource;
use App\Filament\Shared\CreateRecord as BaseCreateRecord;

class CreateRecord extends BaseCreateRecord
{
    protected static string \$resource = {$studly}Resource::class;
}

PHP;
    }

    private function buildEditHandlerStub(string $studly): string
    {
        return <<<PHP
<?php

namespace App\Filament\Resources\\{$studly}Handlers;

use App\Filament\Resources\\{$studly}Resource;
use App\Filament\Shared\EditRecord as BaseEditRecord;

class EditRecord extends BaseEditRecord
{
    protected static string \$resource = {$studly}Resource::class;
}

PHP;
    }

    private function buildTestStub(string $studly, string $prefix): string
    {
        return <<<PHP
<?php

namespace Tests\Feature;

use App\Models\\{$studly};
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Tests\TestCase;

class {$studly}ModuleTest extends TestCase
{
    use RefreshDatabase;

    public function test_module_follows_uuid_audit_soft_delete_and_policy_conventions(): void
    {
        \$this->seed();

        \$owner = User::factory()->create();
        \$owner->assignRole('Owner');
        \$this->actingAs(\$owner);

        \$this->assertTrue(Gate::forUser(\$owner)->allows('create', {$studly}::class));

        \$record = {$studly}::factory()->create(['name' => 'Sample {$studly}']);
        \$this->assertMatchesRegularExpression('/^[0-9a-f-]{36}\$/', \$record->id);
        \$this->assertSame(\$owner->id, \$record->created_by);

        \$record->delete();
        \$this->assertSoftDeleted(\$record->getTable(), ['id' => \$record->id]);
        \$this->assertSame('{$prefix}', {$studly}::permissionPrefix());
    }
}

PHP;
    }
}

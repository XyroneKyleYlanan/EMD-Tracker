<?php

namespace Tests\Feature;

use App\Models\Document;
use App\Models\Event;
use App\Models\User;
use App\Services\Backup;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use RuntimeException;
use Tests\TestCase;
use Throwable;
use ZipArchive;

// DatabaseMigrations rather than RefreshDatabase: restoring drops and recreates
// tables, which can't happen inside the test's wrapping transaction.
class BackupTest extends TestCase
{
    use DatabaseMigrations;

    private string $dir;

    protected function setUp(): void
    {
        parent::setUp();
        $this->dir = sys_get_temp_dir().'/emd-backup-test-'.uniqid();
        config(['backup.path' => $this->dir]);
        Storage::fake('local');
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->dir);
        parent::tearDown();
    }

    public function test_restore_brings_back_data_and_documents(): void
    {
        $kept = Event::factory()->create(['name' => 'Foundation Day']);
        Storage::disk('local')->put('documents/event_1/program.pdf', 'PDF BYTES');
        Document::create([
            'event_id' => $kept->id, 'uploaded_by' => $kept->created_by, 'file_name' => 'program.pdf',
            'file_path' => 'documents/event_1/program.pdf', 'file_size' => 9, 'mime_type' => 'application/pdf',
        ]);

        $backup = Backup::create();

        // Things go wrong after the backup...
        $kept->delete();
        Event::factory()->create(['name' => 'Added later']);
        Storage::disk('local')->delete('documents/event_1/program.pdf');

        Backup::restore($backup);

        $this->assertSame(['Foundation Day'], Event::pluck('name')->all());
        $this->assertSame(1, Document::count());
        $this->assertSame('PDF BYTES', Storage::disk('local')->get('documents/event_1/program.pdf'));
    }

    public function test_restoring_a_backup_from_an_older_version_brings_it_up_to_date(): void
    {
        Event::factory()->create(['name' => 'Kept']);

        // A backup taken before the latest database update...
        $this->artisan('migrate:rollback', ['--step' => 1])->assertSuccessful();
        Backup::create('older-version');
        $this->artisan('migrate')->assertSuccessful();

        $this->artisan('backup:restore', ['file' => 'older-version', '--force' => true])->assertSuccessful();

        $this->assertSame(count(File::files(database_path('migrations'))), DB::table('migrations')->count());
        $this->assertFalse(Schema::hasTable('event_staff'));
        $this->assertSame(['Kept'], Event::pluck('name')->all());
    }

    public function test_a_wrong_restore_can_be_undone(): void
    {
        Event::factory()->create(['name' => 'Last month']);
        Backup::create('last-month');
        Event::query()->delete();
        Event::factory()->create(['name' => 'Today']);

        $this->artisan('backup:restore', ['file' => 'last-month', '--force' => true])->assertSuccessful();
        $this->assertSame(['Last month'], Event::pluck('name')->all());

        $saved = collect(Backup::all())->first(fn ($file) => str_contains($file, '-before-restore-'));
        $this->artisan('backup:restore', ['file' => basename($saved), '--force' => true])->assertSuccessful();
        $this->assertSame(['Today'], Event::pluck('name')->all());
    }

    public function test_restoring_an_old_backup_never_deletes_it_first(): void
    {
        Event::factory()->create(['name' => 'Kept']);
        $this->travelTo(today()->setTime(8, 0));
        $oldest = Backup::create();
        touch($oldest, now()->subMonth()->timestamp);
        $this->travelTo(today()->setTime(9, 0));
        Backup::create();

        // An old backup copied back into a folder that already has enough of them.
        config(['backup.keep' => 1]);
        Event::query()->delete();
        $this->artisan('backup:restore', ['file' => basename($oldest), '--force' => true])->assertSuccessful();

        $this->assertSame(['Kept'], Event::pluck('name')->all());
    }

    public function test_a_forced_restore_stops_when_the_current_data_cannot_be_saved(): void
    {
        Event::factory()->create(['name' => 'Old']);
        $file = Backup::create('old');
        Event::query()->delete();
        Event::factory()->create(['name' => 'Entered today']);

        // Like a USB drive for backups that was unplugged.
        config(['backup.path' => $file.'/not-a-folder']);
        $this->artisan('backup:restore', ['file' => $file, '--force' => true])->assertFailed();

        $this->assertSame(['Entered today'], Event::pluck('name')->all());
    }

    public function test_only_the_newest_backups_are_kept(): void
    {
        config(['backup.keep' => 2]);

        foreach (['08:00:00', '09:00:00', '10:00:00'] as $time) {
            $this->travelTo(today()->setTimeFromTimeString($time));
            Backup::create();
        }

        $this->assertCount(2, Backup::all());
        $this->assertStringContainsString('_100000', Backup::all()[0]);
    }

    public function test_named_snapshots_are_never_pruned_and_restore_by_name(): void
    {
        config(['backup.keep' => 1]);
        Event::factory()->create(['name' => 'Real schedule']);
        $snapshot = Backup::create('fresh-import');

        foreach (['08:00:00', '09:00:00'] as $time) {
            $this->travelTo(today()->setTimeFromTimeString($time));
            Backup::create();
        }
        $this->assertFileExists($snapshot);
        $this->assertCount(1, Backup::mine());

        Event::query()->delete();
        $this->artisan('backup:restore', ['file' => 'fresh-import', '--force' => true])->assertSuccessful();
        $this->assertSame(['Real schedule'], Event::pluck('name')->all());
    }

    public function test_each_database_keeps_its_own_backups(): void
    {
        config(['backup.keep' => 1]);
        File::ensureDirectoryExists($this->dir);
        File::put($this->dir.'/emd-backup-other_db-2020-01-01_000000.zip', 'another database');
        touch($this->dir.'/emd-backup-other_db-2020-01-01_000000.zip', now()->addYear()->timestamp);

        $path = Backup::create();
        $this->travel(1)->hours();
        Backup::create();

        $this->assertFileExists($this->dir.'/emd-backup-other_db-2020-01-01_000000.zip', 'not pruned by this database');
        $this->assertFileDoesNotExist($path);
        $this->assertCount(1, Backup::mine());
        $this->assertSame(DB::getDatabaseName(), Backup::databaseOf(Backup::mine()[0]));
    }

    public function test_the_first_request_of_the_day_makes_one_backup(): void
    {
        config(['backup.daily' => true]);
        Sanctum::actingAs(User::factory()->admin()->create());

        $this->getJson('/api/events')->assertOk();
        $this->getJson('/api/events')->assertOk();
        $this->assertCount(1, Backup::all());

        $this->travel(1)->days();
        $this->getJson('/api/events')->assertOk();
        $this->assertCount(2, Backup::all());
    }

    public function test_a_failing_backup_never_breaks_the_app(): void
    {
        config(['backup.daily' => true, 'backup.path' => '/dev/null/not-a-folder']);
        Sanctum::actingAs(User::factory()->admin()->create());

        $this->getJson('/api/events')->assertOk();
    }

    public function test_the_admin_home_shows_the_last_backup_and_any_failure(): void
    {
        Sanctum::actingAs(User::factory()->admin()->create());
        $this->getJson('/api/dashboard/admin')->assertOk()->assertJsonPath('backup.last_at', null)->assertJsonPath('backup.failed', null);

        $made = now()->setTime(8, 15);
        touch(Backup::create(), $made->timestamp);
        clearstatcache();
        $this->getJson('/api/dashboard/admin')
            ->assertJsonPath('backup.last_at', $made->toIso8601String())
            ->assertJsonPath('backup.failed', null);

        $folder = $this->dir;
        config(['backup.path' => '/dev/null/not-a-folder']);
        try {
            Backup::create();
        } catch (Throwable) {
        }
        $this->assertStringContainsString('not-a-folder', $this->getJson('/api/dashboard/admin')->json('backup.failed.message'));

        // Working again clears the warning.
        config(['backup.path' => $folder]);
        Backup::create();
        $this->getJson('/api/dashboard/admin')->assertJsonPath('backup.failed', null);

        Sanctum::actingAs(User::factory()->officer()->create());
        $this->getJson('/api/dashboard/officer')->assertOk()->assertJsonMissingPath('backup');
    }

    public function test_updating_the_database_saves_a_backup_first(): void
    {
        $this->artisan('app:update-database')->expectsOutput('The database is up to date.')->assertSuccessful();
        $this->assertSame([], Backup::all());

        // A new version of the code arrives with a database change.
        $migrations = $this->dir.'/new-version';
        File::ensureDirectoryExists($migrations);
        File::put($migrations.'/2099_01_01_000000_create_update_checks_table.php', <<<'PHP'
            <?php

            use Illuminate\Database\Migrations\Migration;
            use Illuminate\Database\Schema\Blueprint;
            use Illuminate\Support\Facades\Schema;

            return new class extends Migration
            {
                public function up(): void
                {
                    Schema::create('update_checks', fn (Blueprint $table) => $table->id());
                }

                public function down(): void
                {
                    Schema::dropIfExists('update_checks');
                }
            };
            PHP);
        $this->app['migrator']->path($migrations);

        $this->artisan('app:update-database')->assertSuccessful();

        $this->assertTrue(Schema::hasTable('update_checks'));
        $this->assertCount(1, Backup::all());
        $this->assertStringContainsString('-before-update-', Backup::all()[0]);

        $zip = new ZipArchive;
        $zip->open(Backup::all()[0]);
        $tables = array_column(json_decode($zip->getFromName('database.json'), true)['tables'], 'name');
        $zip->close();
        $this->assertContains('events', $tables);
        $this->assertNotContains('update_checks', $tables, 'the backup is from before the change');
    }

    public function test_a_backup_restores_into_an_empty_database(): void
    {
        config(['cache.default' => 'database']);
        Event::factory()->create(['name' => 'Moved to a new computer']);
        $backup = Backup::create();

        Schema::dropAllTables();
        $this->artisan('backup:restore', ['file' => $backup, '--force' => true])->assertSuccessful();
        $this->assertSame(['Moved to a new computer'], Event::pluck('name')->all());
    }

    public function test_restore_rejects_files_that_are_not_backups(): void
    {
        $fake = $this->dir.'/not-a-backup.zip';
        File::ensureDirectoryExists($this->dir);
        File::put($fake, 'hello');

        $this->expectException(RuntimeException::class);
        Backup::restore($fake);
    }
}

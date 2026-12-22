<?php

namespace Tests\Feature;

use App\Models\Document;
use App\Models\Event;
use App\Models\User;
use App\Models\Venue;
use App\Services\Backup;
use App\Services\Emails;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\UploadedFile;
use Illuminate\Mail\Events\MessageSending;
use Illuminate\Support\Facades\Event as Events;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use RuntimeException;
use Tests\TestCase;
use ZipArchive;

/**
 * What's different when the app runs online: files and backups live in a
 * private storage, and nothing can wait until after the answer is sent.
 */
class OnlineTest extends TestCase
{
    use RefreshDatabase;

    private string $dir;

    protected function setUp(): void
    {
        parent::setUp();
        $this->dir = sys_get_temp_dir().'/emd-online-test-'.uniqid();
        config([
            'filesystems.default' => 's3', 'filesystems.max_upload_kb' => 4096,
            'backup.path' => $this->dir, 'backup.disk' => 's3', 'backup.daily' => true, 'backup.secret' => 'a-long-secret-for-the-nightly-run',
        ]);
        Storage::fake('s3');
        Storage::fake('local');
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->dir);
        parent::tearDown();
    }

    private function upload(Event $event, int $kb = 100)
    {
        return $this->postJson("/api/events/{$event->id}/documents", ['file' => UploadedFile::fake()->create('Año program.pdf', $kb, 'application/pdf')]);
    }

    private function nightly(?string $secret)
    {
        return $this->withHeaders($secret === null ? [] : ['Authorization' => "Bearer {$secret}"])->getJson('/api/nightly');
    }

    // ---------- files

    public function test_files_are_kept_in_the_online_storage(): void
    {
        $event = Event::factory()->create();
        Sanctum::actingAs(User::factory()->admin()->create());
        $this->upload($event)->assertCreated();
        $document = Document::sole();
        Storage::disk('s3')->assertExists($document->file_path);
        $this->assertSame([], Storage::disk('local')->allFiles());

        // The browser gets a link that works for a few minutes, not the file itself.
        $url = $this->getJson("/api/documents/{$document->id}/download")->assertOk()->json('url');
        $this->assertStringContainsString($document->file_path, $url);

        $this->deleteJson("/api/events/{$event->id}")->assertOk();
        $this->assertSame([], Storage::disk('s3')->allFiles());
    }

    public function test_the_upload_limit_is_a_setting(): void
    {
        $event = Event::factory()->create();
        Sanctum::actingAs(User::factory()->admin()->create());

        $this->getJson("/api/events/{$event->id}")->assertJsonPath('event.max_upload_mb', Document::maxUploadMb());
        $this->assertLessThanOrEqual(4, Document::maxUploadMb());
        $this->upload($event, 4097)->assertStatus(422)->assertJsonPath('errors.file.0', Document::tooLargeMessage());
    }

    public function test_a_file_that_cannot_be_saved_is_not_listed(): void
    {
        $event = Event::factory()->create();
        Sanctum::actingAs(User::factory()->admin()->create());
        Storage::shouldReceive('disk')->andReturnSelf();
        Storage::shouldReceive('putFileAs')->andReturn(false);

        $this->upload($event)->assertStatus(503)->assertJsonPath('message', 'The file couldn\'t be saved. Please try again.');
        $this->assertSame(0, Document::count());
    }

    // ---------- backups

    public function test_the_nightly_run_saves_a_backup_with_the_files_in_the_online_storage(): void
    {
        Storage::disk('s3')->put('documents/event_1/program.pdf', 'PDF BYTES');

        $this->nightly('a-long-secret-for-the-nightly-run')->assertOk();

        $saved = Storage::disk('s3')->files('backups');
        $this->assertCount(1, $saved);
        $zip = new ZipArchive;
        $zip->open(Storage::disk('s3')->path($saved[0]));
        $this->assertSame('PDF BYTES', $zip->getFromName('documents/event_1/program.pdf'));
        $this->assertJson($zip->getFromName('database.json'));

        Sanctum::actingAs(User::factory()->admin()->create());
        File::deleteDirectory($this->dir); // Online, every request can start with an empty folder.
        $this->assertNotNull($this->getJson('/api/dashboard/admin')->json('backup.last_at'));
    }

    public function test_only_the_scheduler_can_start_the_nightly_run(): void
    {
        $this->nightly(null)->assertNotFound();
        $this->nightly('wrong')->assertNotFound();
        config(['backup.secret' => null]);
        $this->nightly('')->assertNotFound();
        $this->assertSame([], Storage::disk('s3')->allFiles());
    }

    public function test_online_backups_are_only_made_at_night(): void
    {
        Sanctum::actingAs(User::factory()->admin()->create());
        $this->getJson('/api/me')->assertOk();
        $this->assertSame([], Storage::disk('s3')->allFiles());
    }

    public function test_a_nightly_run_that_fails_says_so_on_the_admins_home(): void
    {
        config(['backup.path' => '/dev/null/backups']);
        $this->nightly('a-long-secret-for-the-nightly-run')->assertStatus(500);

        Sanctum::actingAs(User::factory()->admin()->create());
        $this->assertNotNull($this->getJson('/api/dashboard/admin')->json('backup.failed'));
    }

    public function test_the_admins_home_says_when_the_nightly_backup_stops(): void
    {
        $late = fn () => $this->getJson('/api/dashboard/admin')->assertOk()->json('backup.late');
        Sanctum::actingAs(User::factory()->admin()->create());
        $this->assertFalse($late(), 'the first night is still to come');

        Backup::create();
        $this->travel(47)->hours();
        $this->assertFalse($late());
        $this->travel(2)->hours();
        $this->assertTrue($late());

        // On a computer it's made when the app is used, so a long weekend is normal.
        config(['backup.secret' => null]);
        $this->assertFalse($late());
    }

    public function test_only_the_newest_online_backups_are_kept(): void
    {
        config(['backup.keep' => 2]);
        Backup::create('before-update');
        foreach (range(1, 3) as $day) {
            $this->travel(1)->days();
            $last = basename(Backup::create());
        }

        $names = array_map(basename(...), Storage::disk('s3')->files('backups'));
        $this->assertCount(3, $names, 'two nightly ones, and the snapshot');
        $this->assertContains($last, $names);
        $this->assertNotEmpty(preg_grep('/snapshot.*before-update/', $names));
    }

    public function test_an_online_backup_can_be_brought_to_this_computer(): void
    {
        Event::factory()->create(['name' => 'Kept online']);
        $name = basename(Backup::create());
        File::deleteDirectory($this->dir);

        $this->artisan('backup:download')->expectsOutputToContain($name)->assertSuccessful();
        $this->assertFileExists("{$this->dir}/{$name}");
        $this->artisan('backup:download', ['file' => 'missing.zip'])->assertFailed();
    }

    // ---------- emails

    public function test_online_emails_do_not_wait_for_the_answer(): void
    {
        $sent = [];
        Emails::later(function () use (&$sent) {
            $sent[] = 'on this computer';
        });
        $this->assertSame([], $sent, 'sent after the answer');

        config(['mail.before_response' => true]);
        Emails::later(function () use (&$sent) {
            $sent[] = 'online';
        });
        $this->assertSame(['online'], $sent);
    }

    public function test_one_bad_address_does_not_stop_the_others(): void
    {
        $this->withoutDefer();
        User::factory()->admin()->create(['email' => 'bad@neu.edu.ph']);
        User::factory()->officer()->create(['email' => 'good@neu.edu.ph']);
        Events::listen(MessageSending::class, fn (MessageSending $e) => $e->message->getTo()[0]->getAddress() === 'bad@neu.edu.ph' ? throw new RuntimeException('Refused') : null);

        Sanctum::actingAs(User::factory()->department()->create());
        $this->postJson('/api/bookings', [
            'name' => 'Forum', 'venue_id' => Venue::create(['name' => 'Hall'])->id,
            'event_date' => today()->addDays(9)->toDateString(), 'event_time' => '08:00', 'end_time' => '09:00',
        ])->assertCreated();

        $to = Mail::mailer('array')->getSymfonyTransport()->messages()->map(fn ($m) => $m->getEnvelope()->getRecipients()[0]->getAddress())->all();
        $this->assertSame(['good@neu.edu.ph'], $to);
    }

    // ---------- sample data

    public function test_online_sample_accounts_get_a_real_inbox_and_a_typed_password(): void
    {
        config(['app.demo_inbox' => 'emdtracker@gmail.com']);
        $question = 'Password for every sample account (at least 8 characters, not shown while you type)';

        $this->artisan('db:seed', ['--force' => true])
            ->expectsQuestion($question, 'password123')
            ->expectsOutputToContain('That one is public on GitHub')
            ->expectsQuestion($question, 'a-good-password')
            ->expectsQuestion('Type it again', 'a-good-password')
            ->assertSuccessful();

        $this->assertSame(0, User::where('email', 'like', '%.test')->count());
        $admin = User::where('email', 'emdtracker+admin@gmail.com')->sole();
        $this->assertTrue(Hash::check('a-good-password', $admin->password));
        $this->assertSame(1, User::where('email', 'emdtracker+cas@gmail.com')->count());
        Storage::disk('s3')->assertExists(Document::sole()->file_path);
    }

    public function test_sample_accounts_on_a_computer_stay_as_they_were(): void
    {
        config(['filesystems.default' => 'local']);
        $this->artisan('db:seed', ['--force' => true])->assertSuccessful();
        $this->assertTrue(Hash::check('password123', User::where('email', 'admin@emd.test')->sole()->password));
        Storage::disk('local')->assertExists(Document::sole()->file_path);
    }

    // ---------- safety

    public function test_other_websites_cannot_use_the_server(): void
    {
        $this->getJson('/api/ping', ['Origin' => 'https://somewhere.example'])->assertOk()->assertHeaderMissing('Access-Control-Allow-Origin');
    }

    public function test_one_account_cannot_flood_the_bookings(): void
    {
        Sanctum::actingAs(User::factory()->department()->create());
        foreach (range(1, 30) as $i) {
            $this->postJson('/api/bookings')->assertStatus(422);
        }
        $this->postJson('/api/bookings')->assertStatus(429)->assertJsonPath('message', 'Too many tries. Wait a minute, then try again.');
        $this->getJson('/api/bookings')->assertOk();
    }

    public function test_the_online_check_stops_for_demo_accounts_and_missing_settings(): void
    {
        config([
            'app.debug' => false, 'app.frontend_url' => 'https://emd.example', 'mail.default' => 'array', 'mail.from.address' => 'emd@neu.edu.ph',
            'filesystems.default' => 's3',
        ]);
        config(['ai.providers.gemini.key' => 'a-key']);
        Http::fake([
            'generativelanguage.googleapis.com/*' => fn ($request) => $request->hasHeader('x-goog-api-key', 'a-key')
                ? Http::response(['name' => 'models/gemini-3.5-flash-lite'])
                : Http::response(['error' => ['message' => 'API key not valid.']], 400),
            '*' => fn ($request) => Http::response('', str_contains($request->url(), 'expiration=') ? 200 : 403),
        ]);
        User::factory()->admin()->create(['email' => 'head@neu.edu.ph', 'password' => Hash::make('a-real-password')]);
        $this->artisan('app:check-online')->expectsOutputToContain('Ready')->assertSuccessful();

        // Every one of these alone has to stop it.
        $demo = User::factory()->create(['email' => 'anna@neu.edu.ph', 'password' => Hash::make('password123')]);
        $this->artisan('app:check-online')->expectsOutputToContain('anna@neu.edu.ph')->assertFailed();
        $demo->update(['is_active' => false]);
        $this->artisan('app:check-online')->assertSuccessful();

        $fake = User::factory()->create(['email' => 'maria@emd.test', 'password' => Hash::make('a-real-password')]);
        $this->artisan('app:check-online')->expectsOutputToContain('maria@emd.test')->assertFailed();
        $fake->delete();

        foreach ([['app.debug' => true], ['app.frontend_url' => 'http://localhost'], ['mail.default' => 'log'], ['filesystems.default' => 'local'], ['backup.disk' => null], ['backup.secret' => 'short'], ['ai.providers.gemini.key' => null], ['ai.providers.gemini.key' => 'mistyped']] as $wrong) {
            $right = array_map(fn ($key) => config($key), array_combine(array_keys($wrong), array_keys($wrong)));
            config($wrong);
            $this->artisan('app:check-online')->assertFailed();
            config($right);
        }

        // An email server without an account: it answers, but can't send.
        config(['mail.default' => 'smtp', 'mail.mailers.smtp.username' => '']);
        $this->artisan('app:check-online')->expectsOutputToContain('MAIL_USERNAME')->assertFailed();
        config(['mail.default' => 'array']);

        // Files anyone could open without a link.
        Http::swap(new Factory);
        Http::fake(['*' => Http::response('', 200)]);
        $this->artisan('app:check-online')->expectsOutputToContain('private')->assertFailed();
    }
}

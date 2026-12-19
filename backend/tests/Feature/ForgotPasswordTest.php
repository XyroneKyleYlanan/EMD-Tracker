<?php

namespace Tests\Feature;

use App\Models\User;
use App\Notifications\PasswordChanged;
use App\Notifications\PasswordLink;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\ChannelManager;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Testing\TestResponse;
use Symfony\Component\Mailer\Exception\TransportException;
use Tests\TestCase;

class ForgotPasswordTest extends TestCase
{
    use RefreshDatabase;

    private const SENT = 'If that email has an account, we sent a link to set a new password. Check your inbox and spam folder.';

    private const BAD_LINK = 'This link has expired or was already used. Ask for a new one.';

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutDefer();
        Notification::fake();
        $this->user = User::factory()->admin()->create(['email' => 'head@neu.test', 'password' => Hash::make('old-password')]);
    }

    private function ask(string $email = 'head@neu.test'): TestResponse
    {
        return $this->postJson('/api/forgot-password', ['email' => $email]);
    }

    // The token in the newest link this person was sent.
    private function token(?User $user = null): string
    {
        $link = Notification::sent($user ?? $this->user, PasswordLink::class)->last()->link($user ?? $this->user);
        parse_str(parse_url($link, PHP_URL_FRAGMENT), $parts);

        return $parts['token'];
    }

    private function setNew(string $token, array $data = []): TestResponse
    {
        return $this->postJson('/api/reset-password', [
            'email' => 'head@neu.test', 'token' => $token, 'password' => 'new-password', 'password_confirmation' => 'new-password', ...$data,
        ]);
    }

    private function login(string $password): TestResponse
    {
        return $this->postJson('/api/login', ['email' => 'head@neu.test', 'password' => $password]);
    }

    public function test_the_link_sets_a_new_password_once(): void
    {
        $this->ask()->assertOk()->assertJsonPath('message', self::SENT);
        $token = $this->token();

        $this->setNew($token)->assertOk();
        $this->login('new-password')->assertOk();
        $this->login('old-password')->assertStatus(422);
        Notification::assertSentTo($this->user, PasswordChanged::class);

        $this->setNew($token, ['password' => 'third-password', 'password_confirmation' => 'third-password'])->assertStatus(422)->assertJsonPath('message', self::BAD_LINK);
    }

    public function test_every_device_is_signed_out(): void
    {
        $device = $this->login('old-password')->json('token');
        $this->ask();
        $this->setNew($this->token())->assertOk();

        $this->assertSame(0, $this->user->tokens()->count());
        $this->withToken($device)->getJson('/api/me')->assertUnauthorized();
    }

    public function test_the_answer_never_says_who_has_an_account(): void
    {
        $gone = User::factory()->create(['email' => 'gone@neu.test', 'is_active' => false]);

        foreach (['head@neu.test', 'nobody@neu.test', 'gone@neu.test'] as $email) {
            $this->ask($email)->assertOk()->assertExactJson(['message' => self::SENT]);
        }
        // Asking twice within a minute gets the same answer too, but no second email.
        $this->ask()->assertOk()->assertExactJson(['message' => self::SENT]);
        Notification::assertSentToTimes($this->user, PasswordLink::class, 1);
        Notification::assertNothingSentTo($gone);
        $this->ask('not an email')->assertStatus(422);
    }

    public function test_links_that_no_longer_work(): void
    {
        $this->ask();
        $first = $this->token();
        $this->travel(2)->minutes();
        $this->ask();
        $this->setNew($first)->assertStatus(422)->assertJsonPath('message', self::BAD_LINK);

        $second = $this->token();
        $other = User::factory()->create(['email' => 'other@neu.test']);
        $this->setNew($second, ['email' => $other->email])->assertStatus(422)->assertJsonPath('message', self::BAD_LINK);
        $this->setNew($second.'x')->assertStatus(422);

        $this->travel(61)->minutes();
        $this->setNew($second)->assertStatus(422)->assertJsonPath('message', self::BAD_LINK);
        $this->login('old-password')->assertOk();
    }

    public function test_a_deactivated_account_cannot_use_its_link(): void
    {
        $this->ask();
        $this->user->update(['is_active' => false]);
        $this->setNew($this->token())->assertStatus(422)->assertJsonPath('message', self::BAD_LINK);
    }

    public function test_changing_the_password_another_way_cancels_the_link(): void
    {
        $this->ask();
        $token = $this->token();
        $this->withToken($this->login('old-password')->json('token'))->postJson('/api/change-password', [
            'current_password' => 'old-password', 'new_password' => 'my-own-choice', 'new_password_confirmation' => 'my-own-choice',
        ])->assertOk();

        $this->setNew($token)->assertStatus(422)->assertJsonPath('message', self::BAD_LINK);
    }

    public function test_the_new_password_is_checked_before_the_link_is_used_up(): void
    {
        $this->ask();
        $token = $this->token();
        $this->setNew($token, ['password' => 'short', 'password_confirmation' => 'short'])->assertStatus(422)->assertJsonValidationErrors('password');
        $this->setNew($token, ['password_confirmation' => 'different'])->assertStatus(422)->assertJsonValidationErrors('password');
        $this->setNew($token)->assertOk();
    }

    public function test_too_many_tries_are_refused(): void
    {
        foreach (range(1, 10) as $i) {
            $this->ask("person{$i}@neu.test")->assertOk();
        }
        $this->ask('person11@neu.test')->assertStatus(429)->assertJsonPath('message', 'Too many tries. Wait a minute, then try again.');
    }

    public function test_the_link_opens_the_app_and_keeps_the_token_out_of_server_logs(): void
    {
        config(['app.frontend_url' => 'https://emd.example']);
        $this->ask();
        $mail = Notification::sent($this->user, PasswordLink::class)->last()->toMail($this->user);

        $this->assertStringStartsWith('https://emd.example/reset-password#', $mail->actionUrl);
        $this->assertStringContainsString('email='.urlencode('head@neu.test'), $mail->actionUrl);
        $this->assertStringContainsString('60 minutes', implode(' ', [...$mail->introLines, ...$mail->outroLines]));
    }

    public function test_a_computer_without_email_says_so(): void
    {
        config(['mail.default' => 'log']);
        $this->ask()->assertStatus(503)->assertJsonPath('message', 'This computer can\'t send emails yet. Ask an administrator to set a new password for you on the Accounts page.');
        Notification::assertNothingSent();
    }

    public function test_demo_addresses_are_never_emailed(): void
    {
        $this->assertNull(User::factory()->make(['email' => 'admin@emd.test'])->routeNotificationFor('mail'));
        $this->assertSame('head@neu.edu.ph', User::factory()->make(['email' => 'head@neu.edu.ph'])->routeNotificationFor('mail'));
    }

    public function test_a_failed_email_still_gives_the_same_answer(): void
    {
        Notification::swap(new ChannelManager($this->app));
        $this->user->update(['email' => 'head@neu.edu.ph']);
        config(['mail.default' => 'smtp', 'mail.mailers.smtp.host' => '127.0.0.1', 'mail.mailers.smtp.port' => 1]);
        Exceptions::fake();
        $this->ask('head@neu.edu.ph')->assertOk()->assertExactJson(['message' => self::SENT]);
        Exceptions::assertReported(TransportException::class);
    }

    public function test_the_last_resort_command_makes_a_working_link(): void
    {
        $this->assertSame(0, Artisan::call('app:reset-password', ['email' => 'head@neu.test']));
        preg_match('/token=([^&\s]+)/', Artisan::output(), $found);
        $this->setNew($found[1])->assertOk();

        $this->assertSame(1, Artisan::call('app:reset-password', ['email' => 'nobody@neu.test']));
        User::factory()->create(['email' => 'gone@neu.test', 'is_active' => false]);
        $this->assertSame(1, Artisan::call('app:reset-password', ['email' => 'gone@neu.test']));
        $this->assertStringContainsString('deactivated', Artisan::output());
    }
}

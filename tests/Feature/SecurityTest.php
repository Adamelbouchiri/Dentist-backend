<?php

namespace Tests\Feature;

use App\Models\PatientNote;
use App\Models\User;
use App\Notifications\CustomResetPasswordNotification;
use Database\Seeders\AdminSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\User as SocialUser;
use Tests\TestCase;

class SecurityTest extends TestCase
{
    use RefreshDatabase;

    private const NONCE = 'nonce-nonce-nonce-nonce-nonce-nonce';

    private const FORM = [
        'gender' => 'Male', 'ageRange' => '26-35', 'insurance' => 'CNSS', 'medication' => 'Yes',
        'medicationName' => 'Aspirin', 'medicalHistory' => ['Diabetes'], 'contactMethod' => 'Phone',
        'phone' => '+212600000000', 'emergencyContact' => 'Sara',
    ];

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        config([
            'app.frontend_url' => 'https://clinic.test',
            'services.google' => ['client_id' => 'x', 'client_secret' => 'x', 'redirect' => 'https://api.test/cb'],
            'services.facebook' => ['client_id' => 'x', 'client_secret' => 'x', 'redirect' => 'https://api.test/cb'],
        ]);
    }

    /** Runs redirect + callback and returns the query sent to the frontend. */
    private function oauth(string $provider, array $profile): array
    {
        $location = $this->get("/api/auth/$provider/redirect?nonce=".self::NONCE)->assertRedirect()->headers->get('Location');
        parse_str(parse_url($location, PHP_URL_QUERY), $sent);

        $user = (new SocialUser)->setRaw($profile)->map([
            'id' => $profile['sub'], 'name' => 'Real Owner', 'email' => $profile['email'] ?? null, 'avatar' => null,
        ]);
        Socialite::shouldReceive('driver->stateless->user')->andReturn($user);

        $back = $this->get("/api/auth/$provider/callback?code=abc&state={$sent['state']}")->assertRedirect()->headers->get('Location');
        Socialite::clearResolvedInstances();
        app()->forgetInstance(\Laravel\Socialite\Contracts\Factory::class);
        $this->assertStringStartsWith("https://clinic.test/$provider-auth-success?", $back);
        $this->assertStringNotContainsString('token', $back);
        parse_str(parse_url($back, PHP_URL_QUERY), $result);

        return $result;
    }

    public function test_oauth_code_is_single_use_and_bound_to_the_browser(): void
    {
        $profile = ['sub' => 'g1', 'email' => 'new@test.com', 'email_verified' => true];

        $code = $this->oauth('google', $profile)['code'];
        $this->postJson('/api/auth/exchange', ['code' => $code, 'nonce' => str_repeat('z', 32)])->assertStatus(422);
        $this->postJson('/api/auth/exchange', ['code' => $code, 'nonce' => self::NONCE])->assertStatus(422);

        $code = $this->oauth('google', $profile)['code'];
        $token = $this->postJson('/api/auth/exchange', ['code' => $code, 'nonce' => self::NONCE])->assertOk()->json('token');
        $this->withToken($token)->getJson('/api/user')->assertOk()->assertJsonPath('email', 'new@test.com');
        $this->postJson('/api/auth/exchange', ['code' => $code, 'nonce' => self::NONCE])->assertStatus(422);
        $this->assertSame(1, User::count());
    }

    public function test_oauth_rejects_unknown_state_and_missing_nonce(): void
    {
        $this->get('/api/auth/google/callback?code=abc&state=forged')
            ->assertRedirect('https://clinic.test/google-auth-success?error=invalid_state');
        $this->getJson('/api/auth/google/redirect')->assertStatus(422);
        $this->get('/api/auth/github/redirect')->assertNotFound();
    }

    public function test_attacker_who_preregistered_an_email_is_locked_out(): void
    {
        $token = $this->postJson('/api/register', [
            'name' => 'Attacker', 'email' => 'victim@test.com',
            'password' => 'attacker-pass', 'password_confirmation' => 'attacker-pass',
        ])->assertOk()->json('token');

        $this->assertArrayHasKey('code', $this->oauth('google', ['sub' => 'g2', 'email' => 'victim@test.com', 'email_verified' => true]));

        $this->postJson('/api/login', ['email' => 'victim@test.com', 'password' => 'attacker-pass'])->assertStatus(401);
        $this->app['auth']->forgetGuards();
        $this->withToken($token)->getJson('/api/user')->assertUnauthorized();
    }

    public function test_verified_account_keeps_its_password_when_google_is_linked(): void
    {
        User::factory()->create(['email' => 'me@test.com']);
        $this->oauth('google', ['sub' => 'g3', 'email' => 'me@test.com', 'email_verified' => true]);
        $this->postJson('/api/login', ['email' => 'me@test.com', 'password' => 'password'])->assertOk();
    }

    public function test_unproven_emails_and_admins_are_never_linked(): void
    {
        User::factory()->create(['email' => 'me@test.com']);
        User::factory()->create(['email' => 'boss@test.com', 'role' => 'admin']);

        $this->assertSame(['error' => 'account_exists'], $this->oauth('facebook', ['sub' => 'f1', 'email' => 'me@test.com']));
        $this->assertSame(['error' => 'account_exists'], $this->oauth('google', ['sub' => 'g4', 'email' => 'me@test.com', 'email_verified' => false]));
        $this->assertSame(['error' => 'account_exists'], $this->oauth('google', ['sub' => 'g5', 'email' => 'boss@test.com', 'email_verified' => true]));
    }

    public function test_facebook_without_email_can_sign_in(): void
    {
        $this->assertArrayHasKey('code', $this->oauth('facebook', ['sub' => 'f2']));
        $this->assertNull(User::first()->email);
    }

    public function test_login_is_limited_and_does_not_reveal_emails(): void
    {
        User::factory()->create(['email' => 'me@test.com']);
        $known = $this->postJson('/api/login', ['email' => 'me@test.com', 'password' => 'wrong'])->assertStatus(401);
        $unknown = $this->postJson('/api/login', ['email' => 'no@test.com', 'password' => 'wrong'])->assertStatus(401);
        $this->assertSame($known->json(), $unknown->json());

        for ($i = 0; $i < 4; $i++) {
            $this->postJson('/api/login', ['email' => 'me@test.com', 'password' => 'wrong'])->assertStatus(401);
        }
        $this->postJson('/api/login', ['email' => 'me@test.com', 'password' => 'password'])->assertStatus(429);
    }

    public function test_forgot_password_gives_one_answer_and_still_sends(): void
    {
        $user = User::factory()->create(['email' => 'me+x@test.com']);
        $a = $this->postJson('/api/forgot-password', ['email' => 'me+x@test.com'])->assertOk();
        $b = $this->postJson('/api/forgot-password', ['email' => 'no@test.com'])->assertOk();
        $this->assertSame($a->json(), $b->json());
        Notification::assertSentTo($user, CustomResetPasswordNotification::class, fn ($n) => str_contains($n->url, 'email=me%2Bx%40test.com'));
    }

    public function test_password_changes_revoke_tokens(): void
    {
        $user = User::factory()->create(['email' => 'me@test.com']);
        $user->createToken('old phone');
        $current = $user->createToken('laptop')->plainTextToken;

        $this->withToken($current)->postJson('/api/update-password', [
            'currentPassword' => 'password', 'password' => 'new-password', 'password_confirmation' => 'new-password',
        ])->assertOk();
        $this->assertSame(['laptop'], $user->tokens()->pluck('name')->all());

        $this->postJson('/api/reset-password', [
            'token' => Password::createToken($user), 'email' => 'me@test.com',
            'password' => 'third-password', 'password_confirmation' => 'third-password',
        ])->assertOk();
        $this->assertSame(0, $user->tokens()->count());
        $this->assertTrue(Hash::check('third-password', $user->fresh()->password));
    }

    public function test_tokens_expire(): void
    {
        $token = User::factory()->create()->createToken('t')->plainTextToken;
        $this->travel(6)->days();
        $this->withToken($token)->getJson('/api/user')->assertOk();
        $this->app['auth']->forgetGuards();
        $this->travel(2)->days();
        $this->withToken($token)->getJson('/api/user')->assertUnauthorized();
    }

    public function test_medical_data_is_encrypted_at_rest_and_readable_through_the_api(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user, 'sanctum')->postJson('/api/second-registration', self::FORM)->assertSuccessful();
        $this->actingAs($user, 'sanctum')->postJson('/api/second-registration', self::FORM)->assertSuccessful();
        $this->assertSame(1, DB::table('second_registrations')->count());

        $raw = json_encode(DB::table('second_registrations')->first());
        foreach (['Aspirin', 'Diabetes', '+212600000000', 'CNSS', 'Sara'] as $secret) {
            $this->assertStringNotContainsString($secret, $raw);
        }
        $this->getJson('/api/user-second-registration')->assertOk()
            ->assertJsonPath('medicalHistory', ['Diabetes'])->assertJsonPath('medicationName', 'Aspirin');
        $this->assertSame('+212600000000', $user->fresh()->routeNotificationForWhatsApp());
    }

    public function test_migration_encrypts_existing_rows_once(): void
    {
        $user = User::factory()->create();
        DB::table('second_registrations')->insert([
            ...self::FORM, 'medicalHistory' => json_encode(['Diabetes']), 'user_id' => $user->id,
        ]);
        DB::table('patient_notes')->insert(['user_id' => $user->id, 'author_id' => $user->id, 'body' => 'Old note']);

        $migration = require database_path('migrations/2026_12_25_000001_encrypt_patient_medical_data.php');
        $migration->up();
        $migration->up();

        $this->assertSame(['Diabetes'], $user->secondRegistration->medicalHistory);
        $this->assertSame('Old note', PatientNote::first()->body);
        $this->assertStringNotContainsString('Old note', DB::table('patient_notes')->value('body'));

        $migration->down();
        $this->assertSame('Old note', DB::table('patient_notes')->value('body'));
    }

    public function test_admin_comes_from_env_only(): void
    {
        config(['services.clinic.admin_email' => null, 'services.clinic.admin_password' => null]);
        $this->seed(AdminSeeder::class);
        $this->assertSame(0, User::count());

        config(['services.clinic.admin_email' => 'a@test.com', 'services.clinic.admin_password' => 'a-long-password']);
        $this->seed(AdminSeeder::class);
        $this->assertTrue(User::first()->isAdmin());
        $this->postJson('/api/login', ['email' => 'a@test.com', 'password' => 'a-long-password'])->assertOk();
    }

    public function test_avatar_extension_comes_from_the_content(): void
    {
        $user = User::factory()->create();
        $image = UploadedFile::fake()->image('a.png'); // keep a reference: its temp file dies with it
        $file = new UploadedFile($image->getPathname(), 'evil.html', 'image/png', null, true);
        $this->actingAs($user, 'sanctum')->postJson('/api/update-avatar', ['avatar' => $file])->assertOk();
        $this->assertStringEndsWith('.png', $user->fresh()->avatar);
        @unlink(storage_path('app/public/images/'.$user->fresh()->avatar));
    }
}

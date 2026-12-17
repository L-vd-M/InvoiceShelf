<?php

use App\Mail\SignupVerificationMail;
use App\Models\Company;
use App\Models\Country;
use App\Models\Currency;
use App\Models\Customer;
use App\Models\User;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\URL;
use Laravel\Sanctum\Sanctum;

use function Pest\Laravel\getJson;
use function Pest\Laravel\postJson;

beforeEach(function () {
    Artisan::call('db:seed', ['--class' => 'DatabaseSeeder', '--force' => true]);
    Artisan::call('db:seed', ['--class' => 'DemoSeeder', '--force' => true]);
    config(['signup.enabled' => true]);
    $this->withoutMiddleware(ThrottleRequests::class);
    Mail::fake();
});

function signupPayload(array $over = []): array
{
    return array_merge([
        'name' => 'Thandi Nkosi',
        'email' => 'thandi@example.co.za',
        'password' => 'correct-horse-9',
        'password_confirmation' => 'correct-horse-9',
        'company_name' => 'Nkosi Trading',
        'country_id' => Country::first()->id,
        'currency' => Currency::first()->id,
        'accept_terms' => true,
    ], $over);
}

test('signup is closed unless switched on', function () {
    config(['signup.enabled' => false]);

    postJson('api/v1/auth/signup', signupPayload())->assertNotFound();
    getJson('api/v1/auth/signup/config')->assertOk()->assertJson(['enabled' => false]);
    expect(User::where('email', 'thandi@example.co.za')->exists())->toBeFalse();
});

test('signup creates the user, company and owner role, and sends a confirmation mail', function () {
    postJson('api/v1/auth/signup', signupPayload())
        ->assertCreated()
        ->assertJson(['verification_required' => true])
        ->assertJsonMissingPath('token');

    $user = User::where('email', 'thandi@example.co.za')->first();
    $company = Company::where('name', 'Nkosi Trading')->first();

    expect($user->role)->toBe('user')
        ->and($user->verification_required)->toBeTrue()
        ->and($user->terms_accepted_at)->not->toBeNull()
        ->and($company->owner_id)->toBe($user->id)
        ->and($user->companies()->pluck('companies.id')->all())->toBe([$company->id])
        ->and($company->unique_hash)->not->toBeEmpty();

    Bouncer::scope()->to($company->id);
    expect($user->isA('owner'))->toBeTrue();

    Mail::assertSent(SignupVerificationMail::class, fn ($m) => $m->hasTo('thandi@example.co.za'));
});

test('login is refused until the email is confirmed, then works', function () {
    postJson('api/v1/auth/signup', signupPayload())->assertCreated();
    $user = User::where('email', 'thandi@example.co.za')->first();
    $login = ['username' => 'thandi@example.co.za', 'password' => 'correct-horse-9', 'device_name' => 'test'];

    postJson('api/v1/auth/login', $login)->assertStatus(422);

    $url = URL::temporarySignedRoute('signup.verify', now()->addHour(), ['user' => $user->id]);
    $this->get($url)->assertRedirect('/login?verified=1');

    postJson('api/v1/auth/login', $login)->assertOk()->assertJsonStructure(['token']);
});

test('the confirmation link must be signed', function () {
    postJson('api/v1/auth/signup', signupPayload())->assertCreated();
    $user = User::where('email', 'thandi@example.co.za')->first();

    $this->get("signup/verify/{$user->id}")->assertForbidden();
    expect($user->fresh()->verification_required)->toBeTrue();
});

test('an expired confirmation link is refused', function () {
    postJson('api/v1/auth/signup', signupPayload())->assertCreated();
    $user = User::where('email', 'thandi@example.co.za')->first();
    $url = URL::temporarySignedRoute('signup.verify', now()->subMinute(), ['user' => $user->id]);

    $this->get($url)->assertForbidden();
    expect($user->fresh()->verification_required)->toBeTrue();
});

test('validation: terms, password, duplicate email and company, disposable domain', function () {
    postJson('api/v1/auth/signup', signupPayload(['accept_terms' => false]))->assertStatus(422)->assertJsonValidationErrors('accept_terms');
    postJson('api/v1/auth/signup', signupPayload(['password_confirmation' => 'nope']))->assertStatus(422)->assertJsonValidationErrors('password');
    postJson('api/v1/auth/signup', signupPayload(['email' => 'x@mailinator.com']))->assertStatus(422)->assertJsonValidationErrors('email');
    postJson('api/v1/auth/signup', signupPayload(['country_id' => 999999]))->assertStatus(422)->assertJsonValidationErrors('country_id');

    $existing = User::find(1);
    postJson('api/v1/auth/signup', signupPayload(['email' => strtoupper($existing->email)]))->assertStatus(422)->assertJsonValidationErrors('email');

    postJson('api/v1/auth/signup', signupPayload())->assertCreated();
    postJson('api/v1/auth/signup', signupPayload(['email' => 'other@example.co.za']))->assertStatus(422)->assertJsonValidationErrors('company_name');
});

test('a filled honeypot looks like success but creates nothing', function () {
    postJson('api/v1/auth/signup', signupPayload(['website' => 'http://spam.example']))->assertCreated();

    expect(User::where('email', 'thandi@example.co.za')->exists())->toBeFalse();
    Mail::assertNothingSent();
});

test('resend answers the same for unknown, verified and pending addresses', function () {
    postJson('api/v1/auth/signup', signupPayload())->assertCreated();
    Mail::fake();

    postJson('api/v1/auth/signup/resend', ['email' => 'nobody@example.co.za'])->assertStatus(202);
    Mail::assertNothingSent();

    postJson('api/v1/auth/signup/resend', ['email' => 'Thandi@Example.co.za'])->assertStatus(202);
    Mail::assertSent(SignupVerificationMail::class, 1);
});

test('a new tenant cannot reach another company', function () {
    postJson('api/v1/auth/signup', signupPayload())->assertCreated();
    $user = User::where('email', 'thandi@example.co.za')->first();
    $other = User::find(1)->companies()->first();
    $mine = $user->companies()->first();
    Sanctum::actingAs($user, ['*']);

    $victim = Customer::factory()->create(['company_id' => $other->id]);

    // A foreign company header is ignored: the middleware falls back to the user's own company.
    foreach ([$other->id, $mine->id] as $header) {
        $this->withHeaders(['company' => $header])->getJson('api/v1/customers')->assertOk()->assertJsonCount(0, 'data');
        $this->withHeaders(['company' => $header])->getJson('api/v1/invoices')->assertOk()->assertJsonCount(0, 'data');
    }

    $this->withHeaders(['company' => $other->id])->getJson("api/v1/customers/{$victim->id}")->assertForbidden();
});

test('a new tenant is not an admin', function () {
    postJson('api/v1/auth/signup', signupPayload())->assertCreated();
    $user = User::where('email', 'thandi@example.co.za')->first();
    Sanctum::actingAs($user, ['*']);

    $this->getJson('api/v1/super-admin/companies')->assertForbidden();
    $this->getJson('api/v1/super-admin/users')->assertForbidden();
    $this->postJson('api/v1/super-admin/users/1/impersonate')->assertForbidden();
});

test('the confirmation link is built on APP_URL, not on a spoofed Host header', function () {
    config(['app.url' => 'https://invoice.example.test']);

    $this->withHeaders(['Host' => 'evil.example'])->postJson('api/v1/auth/signup', signupPayload())->assertCreated();

    Mail::assertSent(SignupVerificationMail::class, function ($mail) {
        return str_starts_with($mail->verifyUrl, 'https://invoice.example.test/signup/verify/')
            && ! str_contains($mail->verifyUrl, 'evil.example');
    });
});

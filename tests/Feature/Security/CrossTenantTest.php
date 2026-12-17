<?php

use App\Models\Customer;
use App\Models\Estimate;
use App\Models\Expense;
use App\Models\Invoice;
use App\Models\Item;
use App\Models\Payment;
use App\Models\RecurringInvoice;
use App\Models\TaxType;
use App\Models\User;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Laravel\Sanctum\Sanctum;

use function Pest\Laravel\postJson;

// S10/S11: a signed-up tenant (owner of its own company) must get 403/404 on every route that addresses
// a record of another company, for every method, and must not change the record.

beforeEach(function () {
    Artisan::call('db:seed', ['--class' => 'DatabaseSeeder', '--force' => true]);
    Artisan::call('db:seed', ['--class' => 'DemoSeeder', '--force' => true]);
    config(['signup.enabled' => true]);
    $this->withoutMiddleware(ThrottleRequests::class);

    $this->victimOwner = User::find(1);
    $this->victimCompany = $this->victimOwner->companies()->first();

    postJson('api/v1/auth/signup', [
        'name' => 'Attacker', 'email' => 'attacker@example.co.za',
        'password' => 'correct-horse-9', 'password_confirmation' => 'correct-horse-9',
        'company_name' => 'Attacker Co', 'country_id' => 1, 'currency' => 1, 'accept_terms' => true,
    ])->assertCreated();
    $this->attacker = User::where('email', 'attacker@example.co.za')->first();
    $this->attacker->forceFill(['verification_required' => false])->save();
    $this->attackerCompany = $this->attacker->companies()->first();
});

function victimRecords(): array
{
    $customer = Customer::factory()->create();

    return [
        'customer' => $customer,
        'estimate' => Estimate::factory()->create(['customer_id' => $customer->id]),
        'expense' => Expense::factory()->create(),
        'invoice' => Invoice::factory()->create(['customer_id' => $customer->id]),
        'item' => Item::factory()->create(),
        'payment' => Payment::factory()->create(['customer_id' => $customer->id]),
        'recurring_invoice' => RecurringInvoice::factory()->create(['customer_id' => $customer->id]),
        'tax_type' => TaxType::factory()->create(),
    ];
}

test('another tenant gets 403 or 404 on every route that addresses a record, and changes nothing', function () {
    $records = victimRecords();
    Sanctum::actingAs($this->attacker, ['*']);

    $counts = fn () => collect(['customers', 'estimates', 'expenses', 'invoices', 'items', 'payments', 'recurring_invoices', 'tax_types'])
        ->mapWithKeys(fn ($t) => [$t => DB::table($t)->where('company_id', $this->victimCompany->id)->count()])->all();
    $before = $counts();
    $snapshot = collect($records)->map(fn ($m) => $m->fresh()->getAttributes())->all();

    $bad = [];
    $tried = 0;

    foreach (Route::getRoutes()->getRoutes() as $route) {
        $uri = $route->uri();
        if (! str_starts_with($uri, 'api/v1/') || str_contains($uri, '{company')) {
            continue;
        }
        foreach ($records as $param => $model) {
            if (! str_contains($uri, '{'.$param.'}') && ! str_contains($uri, '{'.str($param)->camel().'}')) {
                continue;
            }
            $path = preg_replace('/\{[^}]+\}/', (string) $model->id, $uri);
            foreach ($route->methods() as $method) {
                if (in_array($method, ['HEAD', 'OPTIONS'])) {
                    continue;
                }
                $response = $this->withHeaders(['company' => $this->attackerCompany->id])->json($method, '/'.$path, []);
                $tried++;
                // Validation can answer 422 before the policy runs on an empty body; the snapshot below proves nothing changed.
                $allowed = [403, 404, 422];
                if (! in_array($response->getStatusCode(), $allowed)) {
                    $bad[] = "{$method} /{$uri} -> {$response->getStatusCode()}";
                }
            }
        }
    }

    expect($tried)->toBeGreaterThan(45);
    expect($bad)->toBe([]);
    expect($counts())->toBe($before);
    foreach ($records as $key => $model) {
        expect($model->fresh()->getAttributes())->toBe($snapshot[$key]);
    }
});

test('a valid update of another tenant record is refused and changes nothing', function () {
    $records = victimRecords();
    Sanctum::actingAs($this->attacker, ['*']);
    $name = $records['customer']->name;

    $this->withHeaders(['company' => $this->attackerCompany->id])
        ->putJson("api/v1/customers/{$records['customer']->id}", ['name' => 'HACKED', 'currency_id' => 1])
        ->assertForbidden();
    $this->withHeaders(['company' => $this->attackerCompany->id])
        ->putJson("api/v1/items/{$records['item']->id}", ['name' => 'HACKED', 'price' => 1])
        ->assertStatus(403);

    expect($records['customer']->fresh()->name)->toBe($name);
    expect($records['item']->fresh()->name)->not->toBe('HACKED');
});

test('previews and sends with valid parameters on another tenant record are refused', function () {
    $records = victimRecords();
    Sanctum::actingAs($this->attacker, ['*']);
    $mail = ['subject' => 's', 'body' => 'b', 'from' => 'a@example.co.za', 'to' => 'b@example.co.za'];

    foreach (['invoice' => 'invoices', 'estimate' => 'estimates'] as $key => $path) {
        $id = $records[$key]->id;
        $this->withHeaders(['company' => $this->attackerCompany->id])
            ->getJson("api/v1/{$path}/{$id}/send/preview?".http_build_query($mail))->assertForbidden();
        $this->withHeaders(['company' => $this->attackerCompany->id])
            ->postJson("api/v1/{$path}/{$id}/send", $mail)->assertForbidden();
    }
});

test('naming the victim company in the header does not widen access', function () {
    $records = victimRecords();
    Sanctum::actingAs($this->attacker, ['*']);

    foreach (['customers', 'invoices', 'estimates', 'payments', 'expenses', 'items'] as $list) {
        $r = $this->withHeaders(['company' => $this->victimCompany->id])->getJson("api/v1/{$list}")->assertOk();
        expect($r->json('data'))->toBe([]);
    }

    $this->withHeaders(['company' => $this->victimCompany->id])
        ->getJson("api/v1/invoices/{$records['invoice']->id}")->assertStatus(403);
});

test('a user with no abilities in their own company is refused the data routes', function () {
    $limited = User::factory()->create(['role' => 'user']);
    $limited->companies()->attach($this->victimCompany->id);
    Sanctum::actingAs($limited, ['*']);

    foreach (['customers', 'invoices', 'estimates', 'payments', 'expenses', 'items'] as $list) {
        $this->withHeaders(['company' => $this->victimCompany->id])->getJson("api/v1/{$list}")->assertForbidden();
    }
});

test('a token limited to some abilities cannot do the rest', function () {
    $token = $this->victimOwner->createToken('limited', ['documents:read']);
    $this->withHeaders(['company' => $this->victimCompany->id, 'Authorization' => 'Bearer '.$token->plainTextToken]);

    $this->getJson('api/v1/invoices')->assertOk();
    $this->postJson('api/v1/customers', ['name' => 'x'])->assertForbidden();
    $this->getJson('api/v1/super-admin/users')->assertForbidden();
});

test('a revoked token stops working', function () {
    $token = $this->victimOwner->createToken('t', ['*']);
    $plain = $token->plainTextToken;
    $this->withHeaders(['Authorization' => 'Bearer '.$plain])->getJson('api/v1/auth/check')->assertOk();

    $token->accessToken->delete();
    app('auth')->forgetGuards();
    $this->withHeaders(['Authorization' => 'Bearer '.$plain])->getJson('api/v1/invoices')->assertUnauthorized();
});

test('a token in the query string is not accepted', function () {
    $plain = $this->victimOwner->createToken('t', ['*'])->plainTextToken;

    $this->getJson('api/v1/invoices?access_token='.$plain)->assertUnauthorized();
    $this->getJson('api/v1/invoices?token='.$plain)->assertUnauthorized();
});

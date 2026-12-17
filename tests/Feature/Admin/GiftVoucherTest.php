<?php

use App\Mail\SendGiftVoucherMail;
use App\Models\GiftVoucher;
use App\Models\GiftVoucherCode;
use App\Models\Item;
use App\Models\User;
use App\Services\Document\GiftVoucherService;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Mail;
use Laravel\Sanctum\Sanctum;

use function Pest\Laravel\get;
use function Pest\Laravel\getJson;
use function Pest\Laravel\postJson;
use function Pest\Laravel\putJson;

beforeEach(function () {
    Artisan::call('db:seed', ['--class' => 'DatabaseSeeder', '--force' => true]);
    Artisan::call('db:seed', ['--class' => 'DemoSeeder', '--force' => true]);
    $this->user = User::find(1);
    $this->company = $this->user->companies()->first();
    $this->withHeaders(['company' => $this->company->id]);
    Sanctum::actingAs($this->user, ['*']);
});

test('creates gap-free numbered vouchers with a unique redeem code', function () {
    $a = postJson('api/v1/gift-vouchers', ['amount' => 50000, 'recipient_name' => 'Thandi'])->assertCreated();
    $b = postJson('api/v1/gift-vouchers', ['amount' => 20000])->assertCreated();

    $a->assertJsonPath('data.voucher_number', 'GV-000001')->assertJsonPath('data.status', 'ACTIVE');
    $b->assertJsonPath('data.voucher_number', 'GV-000002');
    expect($a->json('data.redeem_code'))->toMatch('/^[A-Z2-9]{4}-[A-Z2-9]{4}-[A-Z2-9]{4}$/')
        ->not->toBe($b->json('data.redeem_code'));
});

test('a voucher linked to a service takes its name and value from the item', function () {
    $item = Item::create(['name' => 'Haircut', 'price' => 25000, 'company_id' => $this->company->id, 'creator_id' => 1]);

    postJson('api/v1/gift-vouchers', ['item_id' => $item->id, 'quantity' => 2])->assertCreated()
        ->assertJsonPath('data.item_name', 'Haircut')
        ->assertJsonPath('data.amount', 50000);
});

test('a voucher needs an amount or an item', function () {
    postJson('api/v1/gift-vouchers', ['recipient_name' => 'X'])->assertUnprocessable();
});

test('claim, double claim, unclaim and void', function () {
    $id = postJson('api/v1/gift-vouchers', ['amount' => 10000])->json('data.id');

    postJson("api/v1/gift-vouchers/{$id}/claim", ['note' => 'Used at till 2'])->assertOk()
        ->assertJsonPath('data.status', 'CLAIMED')->assertJsonPath('data.claimed_note', 'Used at till 2');
    postJson("api/v1/gift-vouchers/{$id}/claim")->assertUnprocessable();
    postJson("api/v1/gift-vouchers/{$id}/unclaim")->assertOk()->assertJsonPath('data.status', 'ACTIVE');
    postJson("api/v1/gift-vouchers/{$id}/void")->assertOk()->assertJsonPath('data.status', 'VOID');
    postJson("api/v1/gift-vouchers/{$id}/claim")->assertUnprocessable();
});

test('an expired voucher cannot be claimed and lists as EXPIRED', function () {
    $id = postJson('api/v1/gift-vouchers', ['amount' => 10000, 'expires_at' => now()->subDay()->toDateString()])->json('data.id');

    postJson("api/v1/gift-vouchers/{$id}/claim")->assertUnprocessable();
    getJson('api/v1/gift-vouchers?status=EXPIRED')->assertJsonCount(1, 'data');
    getJson('api/v1/gift-vouchers?status=ACTIVE')->assertJsonCount(0, 'data');
});

test('sending emails the voucher with the PDF attached and records it', function () {
    Mail::fake();
    $id = postJson('api/v1/gift-vouchers', ['amount' => 10000, 'recipient_email' => 'gift@example.com'])->json('data.id');

    postJson("api/v1/gift-vouchers/{$id}/send")->assertOk()->assertJsonPath('data.sent_to', 'gift@example.com');

    Mail::assertSent(SendGiftVoucherMail::class, fn ($m) => $m->hasTo('gift@example.com') && str_starts_with($m->pdf, '%PDF'));
    expect(GiftVoucher::find($id)->sent_at)->not->toBeNull();
});

test('pdf renders', function () {
    $id = postJson('api/v1/gift-vouchers', ['amount' => 10000, 'heading' => 'Happy birthday'])->json('data.id');

    getJson("api/v1/gift-vouchers/{$id}/pdf")->assertOk()->assertHeader('Content-Type', 'application/pdf');
});

test('the public page shows a voucher by its code only', function () {
    $code = postJson('api/v1/gift-vouchers', ['amount' => 10000, 'recipient_name' => 'Thandi'])->json('data.redeem_code');

    get("/voucher/{$code}")->assertOk()->assertSee($code)->assertSee('Thandi');
    get('/voucher/AAAA-BBBB-CCCC')->assertNotFound();
});

test('a voucher of another company is not reachable', function () {
    $voucher = GiftVoucher::create([
        'company_id' => 9999, 'sequence_number' => 1, 'voucher_number' => 'GV-000001', 'redeem_code' => 'ZZZZ-ZZZZ-ZZZZ', 'amount' => 100,
    ]);

    getJson("api/v1/gift-vouchers/{$voucher->id}")->assertNotFound();
    postJson("api/v1/gift-vouchers/{$voucher->id}/claim")->assertNotFound();
});

test('presentation fields can be edited, value cannot', function () {
    $id = postJson('api/v1/gift-vouchers', ['amount' => 10000])->json('data.id');

    putJson("api/v1/gift-vouchers/{$id}", ['heading' => 'Thanks', 'amount' => 999999])->assertOk()
        ->assertJsonPath('data.heading', 'Thanks')->assertJsonPath('data.amount', 10000);
});

test('public check shows validity without personal data and needs no login', function () {
    $v = postJson('api/v1/gift-vouchers', ['amount' => 50000, 'recipient_name' => 'Thandi', 'recipient_email' => 't@example.com'])->json('data');
    app('auth')->forgetGuards();
    $this->app['auth']->shouldUse('web');
    $res = $this->withHeaders(['company' => null])->getJson('api/v1/public/gift-vouchers/'.strtolower($v['redeem_code']))->assertOk();
    $res->assertJsonPath('data.valid', true)->assertJsonPath('data.amount', 50000);
    expect(json_encode($res->json()))->not->toContain('Thandi')->not->toContain('example.com');
    getJson('api/v1/public/gift-vouchers/ZZZZ-ZZZZ-ZZZZ')->assertNotFound();
});

test('redeem by code claims once, lookup finds it, scoped token limited to voucher abilities', function () {
    $v = postJson('api/v1/gift-vouchers', ['amount' => 1000])->json('data');
    getJson('api/v1/gift-vouchers/lookup/'.$v['redeem_code'])->assertOk()->assertJsonPath('data.status', 'ACTIVE');
    postJson('api/v1/gift-vouchers/redeem', ['code' => $v['redeem_code'], 'note' => 'Booking 42'])->assertOk()->assertJsonPath('data.status', 'CLAIMED');
    postJson('api/v1/gift-vouchers/redeem', ['code' => $v['redeem_code']])->assertStatus(422);
    postJson('api/v1/gift-vouchers/redeem', ['code' => 'NOPE-NOPE-NOPE'])->assertNotFound();

    $token = $this->user->createToken('site', ['company:'.$this->company->id, 'vouchers:read'])->plainTextToken;
    app('auth')->forgetGuards();
    $w = $this->withHeaders(['Authorization' => 'Bearer '.$token]);
    $w->getJson('api/v1/gift-vouchers/lookup/'.$v['redeem_code'])->assertOk();
    $w->postJson('api/v1/gift-vouchers/redeem', ['code' => $v['redeem_code']])->assertForbidden();
    $w->getJson('api/v1/gift-vouchers')->assertForbidden();
});

test('every issued code is registered once, survives voucher deletion and is never reused', function () {
    $a = postJson('api/v1/gift-vouchers', ['amount' => 1000])->json('data');
    $reg = GiftVoucherCode::where('code', $a['redeem_code'])->first();
    expect($reg)->not->toBeNull()->and($reg->gift_voucher_id)->toBe($a['id'])->and($reg->company_id)->toBe($this->company->id);

    get('voucher/'.$a['redeem_code'])->assertOk();
    get('voucher/'.strtolower($a['redeem_code']))->assertOk();
    expect($reg->refresh()->scan_count)->toBe(2)->and($reg->last_scanned_at)->not->toBeNull();

    GiftVoucher::whereKey($a['id'])->delete();
    expect(GiftVoucherCode::where('code', $a['redeem_code'])->exists())->toBeTrue();
    expect(fn () => GiftVoucherCode::create(['code' => $a['redeem_code'], 'company_id' => 999]))
        ->toThrow(UniqueConstraintViolationException::class);
    expect(fn () => $reg->delete())->toThrow(LogicException::class);
});

test('the public page and the pdf carry a QR code of the public voucher url', function () {
    config(['app.url' => 'https://invoice.example.test']);
    $v = postJson('api/v1/gift-vouchers', ['amount' => 50000])->assertCreated();
    $code = $v->json('data.redeem_code');
    $model = GiftVoucher::where('redeem_code', $code)->firstOrFail();

    $uri = app(GiftVoucherService::class)->qrDataUri($model);
    expect($uri)->toStartWith('data:image/svg+xml;base64,');
    $svg = base64_decode(substr($uri, strlen('data:image/svg+xml;base64,')));
    expect($svg)->toContain('<svg');

    get("voucher/{$code}")->assertOk()->assertSee('data:image/svg+xml;base64,', false);
    get("api/v1/gift-vouchers/{$model->id}/pdf")->assertOk();
});

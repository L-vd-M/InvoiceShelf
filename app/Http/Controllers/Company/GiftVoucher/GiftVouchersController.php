<?php

namespace App\Http\Controllers\Company\GiftVoucher;

use App\Http\Controllers\Controller;
use App\Http\Resources\GiftVoucherResource;
use App\Models\GiftVoucher;
use App\Models\Invoice;
use App\Services\Document\GiftVoucherService;
use Illuminate\Http\Request;

class GiftVouchersController extends Controller
{
    public function __construct(private readonly GiftVoucherService $service) {}

    public function index(Request $request)
    {
        $this->authorize('viewAny', Invoice::class);

        $query = GiftVoucher::whereCompany()->with('customer')->latest('id');

        if ($request->filled('status')) {
            $status = strtoupper($request->input('status'));
            if ($status === 'EXPIRED') {
                $query->where('status', GiftVoucher::STATUS_ACTIVE)->whereDate('expires_at', '<', now()->toDateString());
            } elseif ($status === GiftVoucher::STATUS_ACTIVE) {
                $query->where('status', GiftVoucher::STATUS_ACTIVE)
                    ->where(fn ($q) => $q->whereNull('expires_at')->orWhereDate('expires_at', '>=', now()->toDateString()));
            } else {
                $query->where('status', $status);
            }
        }
        if ($request->filled('search')) {
            $term = '%'.$request->input('search').'%';
            $query->where(fn ($q) => $q->where('voucher_number', 'like', $term)
                ->orWhere('redeem_code', 'like', $term)
                ->orWhere('recipient_name', 'like', $term)
                ->orWhere('recipient_email', 'like', $term));
        }

        return GiftVoucherResource::collection($query->paginate((int) $request->input('limit', 10)));
    }

    public function lookup(string $code)
    {
        $voucher = $this->findByCode($code);
        $this->authorizeVoucher($voucher, 'viewAny');

        return new GiftVoucherResource($voucher->load('customer'));
    }

    public function redeem(Request $request)
    {
        $data = $request->validate([
            'code' => ['required', 'string', 'max:40'],
            'note' => ['nullable', 'string', 'max:250'],
        ]);
        $voucher = $this->findByCode($data['code']);
        $this->authorizeVoucher($voucher, 'create');

        return new GiftVoucherResource($this->service->claim($voucher, $data['note'] ?? null));
    }

    public function store(Request $request)
    {
        $this->authorize('create', Invoice::class);

        $voucher = $this->service->create(
            (int) $request->header('company'),
            $request->user()->id,
            $this->validated($request, true),
        );

        return (new GiftVoucherResource($voucher))->response()->setStatusCode(201);
    }

    public function show(GiftVoucher $giftVoucher)
    {
        $this->authorizeVoucher($giftVoucher, 'viewAny');

        return new GiftVoucherResource($giftVoucher->load('customer'));
    }

    public function update(Request $request, GiftVoucher $giftVoucher)
    {
        $this->authorizeVoucher($giftVoucher, 'create');

        return new GiftVoucherResource($this->service->update($giftVoucher, $this->validated($request, false)));
    }

    public function claim(Request $request, GiftVoucher $giftVoucher)
    {
        $this->authorizeVoucher($giftVoucher, 'create');
        $data = $request->validate(['note' => ['nullable', 'string', 'max:250']]);

        return new GiftVoucherResource($this->service->claim($giftVoucher, $data['note'] ?? null));
    }

    public function unclaim(GiftVoucher $giftVoucher)
    {
        $this->authorizeVoucher($giftVoucher, 'create');

        return new GiftVoucherResource($this->service->unclaim($giftVoucher));
    }

    public function void(GiftVoucher $giftVoucher)
    {
        $this->authorizeVoucher($giftVoucher, 'create');

        return new GiftVoucherResource($this->service->void($giftVoucher));
    }

    public function send(Request $request, GiftVoucher $giftVoucher)
    {
        $this->authorizeVoucher($giftVoucher, 'create');
        $data = $request->validate([
            'to' => ['nullable', 'email'],
            'subject' => ['nullable', 'string', 'max:190'],
            'body' => ['nullable', 'string', 'max:2000'],
        ]);
        $to = $data['to'] ?? $giftVoucher->recipient_email;
        abort_if(! $to, 422, 'No recipient email on the voucher.');

        return new GiftVoucherResource($this->service->send($giftVoucher, $to, $data['subject'] ?? null, $data['body'] ?? null));
    }

    public function pdf(GiftVoucher $giftVoucher)
    {
        $this->authorizeVoucher($giftVoucher, 'viewAny');

        return response()->make($this->service->getPdfData($giftVoucher)->output(), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="'.$giftVoucher->voucher_number.'.pdf"',
        ]);
    }

    private function findByCode(string $code): GiftVoucher
    {
        return GiftVoucher::whereCompany()->where('redeem_code', GiftVoucher::normaliseCode($code))->firstOrFail();
    }

    private function authorizeVoucher(GiftVoucher $voucher, string $ability): void
    {
        abort_unless((int) $voucher->company_id === (int) request()->header('company'), 404);
        $this->authorize($ability, Invoice::class);
    }

    private function validated(Request $request, bool $creating): array
    {
        $rules = [
            'customer_id' => ['nullable', 'integer'],
            'recipient_name' => ['nullable', 'string', 'max:190'],
            'recipient_email' => ['nullable', 'email', 'max:190'],
            'sender_name' => ['nullable', 'string', 'max:190'],
            'heading' => ['nullable', 'string', 'max:120'],
            'message' => ['nullable', 'string', 'max:1000'],
            'theme_color' => ['nullable', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'expires_at' => ['nullable', 'date'],
        ];
        if ($creating) {
            $rules += [
                'item_id' => ['nullable', 'integer'],
                'quantity' => ['nullable', 'numeric', 'gt:0'],
                'amount' => ['nullable', 'integer', 'min:0'],
            ];
        }

        return $request->validate($rules);
    }
}

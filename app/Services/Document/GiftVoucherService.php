<?php

namespace App\Services\Document;

use App\Mail\SendGiftVoucherMail;
use App\Models\Company;
use App\Models\CompanySetting;
use App\Models\GiftVoucher;
use App\Models\Item;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;

class GiftVoucherService
{
    private const CODE_ALPHABET = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';

    public function create(int $companyId, ?int $creatorId, array $data): GiftVoucher
    {
        $item = null;
        if (! empty($data['item_id'])) {
            $item = Item::where('company_id', $companyId)->findOrFail($data['item_id']);
        }

        $quantity = (float) ($data['quantity'] ?? 1);
        $amount = isset($data['amount']) ? (int) $data['amount'] : ($item ? (int) round($item->price * $quantity) : 0);

        if (! $item && $amount <= 0) {
            throw ValidationException::withMessages(['amount' => ['A voucher needs an amount or a service/product.']]);
        }

        return DB::transaction(function () use ($companyId, $creatorId, $data, $item, $quantity, $amount) {
            Company::whereKey($companyId)->lockForUpdate()->first();
            $sequence = (int) GiftVoucher::where('company_id', $companyId)->max('sequence_number') + 1;

            return GiftVoucher::create([
                'company_id' => $companyId,
                'creator_id' => $creatorId,
                'customer_id' => $data['customer_id'] ?? null,
                'item_id' => $item?->id,
                'item_name' => $item?->name,
                'currency_id' => CompanySetting::getSetting('currency', $companyId),
                'quantity' => $quantity,
                'amount' => $amount,
                'sequence_number' => $sequence,
                'voucher_number' => sprintf('GV-%06d', $sequence),
                'redeem_code' => $this->newCode(),
                'recipient_name' => $data['recipient_name'] ?? null,
                'recipient_email' => $data['recipient_email'] ?? null,
                'sender_name' => $data['sender_name'] ?? null,
                'heading' => $data['heading'] ?? null,
                'message' => $data['message'] ?? null,
                'theme_color' => $data['theme_color'] ?? '#4f46e5',
                'status' => GiftVoucher::STATUS_ACTIVE,
                'expires_at' => $data['expires_at'] ?? null,
            ]);
        });
    }

    /** Only the presentation and recipient fields change after creation; value and number never do. */
    public function update(GiftVoucher $voucher, array $data): GiftVoucher
    {
        $this->assertOpen($voucher);
        $voucher->update(array_intersect_key($data, array_flip([
            'customer_id', 'recipient_name', 'recipient_email', 'sender_name', 'heading', 'message', 'theme_color', 'expires_at',
        ])));

        return $voucher->refresh();
    }

    public function claim(GiftVoucher $voucher, ?string $note = null): GiftVoucher
    {
        return DB::transaction(function () use ($voucher, $note) {
            $locked = GiftVoucher::whereKey($voucher->id)->lockForUpdate()->firstOrFail();

            if ($locked->status === GiftVoucher::STATUS_CLAIMED) {
                throw ValidationException::withMessages(['status' => ['Voucher is already claimed.']]);
            }
            $this->assertOpen($locked);
            if ($locked->is_expired) {
                throw ValidationException::withMessages(['status' => ['Voucher has expired.']]);
            }

            $locked->update(['status' => GiftVoucher::STATUS_CLAIMED, 'claimed_at' => now(), 'claimed_note' => $note]);

            return $locked->refresh();
        });
    }

    /** For a tick made by mistake. */
    public function unclaim(GiftVoucher $voucher): GiftVoucher
    {
        if ($voucher->status !== GiftVoucher::STATUS_CLAIMED) {
            throw ValidationException::withMessages(['status' => ['Voucher is not claimed.']]);
        }
        $voucher->update(['status' => GiftVoucher::STATUS_ACTIVE, 'claimed_at' => null, 'claimed_note' => null]);

        return $voucher->refresh();
    }

    public function void(GiftVoucher $voucher): GiftVoucher
    {
        $this->assertOpen($voucher);
        $voucher->update(['status' => GiftVoucher::STATUS_VOID]);

        return $voucher->refresh();
    }

    public function send(GiftVoucher $voucher, string $to, ?string $subject = null, ?string $body = null): GiftVoucher
    {
        $this->assertOpen($voucher);
        $company = Company::find($voucher->company_id);

        Mail::to($to)->send(new SendGiftVoucherMail(
            voucher: $voucher,
            company: $company,
            pdf: $this->getPdfData($voucher)->output(),
            subjectLine: $subject ?: 'Your gift voucher from '.$company->name,
            body: $body,
        ));

        $voucher->update(['sent_at' => now(), 'sent_to' => $to]);

        return $voucher->refresh();
    }

    public function getPdfData(GiftVoucher $voucher)
    {
        $company = Company::find($voucher->company_id);
        App::setLocale(CompanySetting::getSetting('language', $company->id) ?? 'en');

        return Pdf::loadView('app.pdf.gift-voucher.gift-voucher', $this->viewData($voucher, $company));
    }

    public function viewData(GiftVoucher $voucher, Company $company): array
    {
        return [
            'voucher' => $voucher->loadMissing('item', 'currency'),
            'company' => $company,
            'logo' => $company->logo_path ?? null,
        ];
    }

    private function assertOpen(GiftVoucher $voucher): void
    {
        if ($voucher->status === GiftVoucher::STATUS_VOID) {
            throw ValidationException::withMessages(['status' => ['Voucher is void.']]);
        }
    }

    private function newCode(): string
    {
        do {
            $raw = '';
            for ($i = 0; $i < 12; $i++) {
                $raw .= self::CODE_ALPHABET[random_int(0, strlen(self::CODE_ALPHABET) - 1)];
            }
            $code = implode('-', str_split($raw, 4));
        } while (GiftVoucher::where('redeem_code', $code)->exists());

        return $code;
    }
}

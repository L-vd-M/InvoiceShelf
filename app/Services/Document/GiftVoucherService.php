<?php

namespace App\Services\Document;

use App\Mail\SendGiftVoucherMail;
use App\Models\Company;
use App\Models\CompanySetting;
use App\Models\GiftVoucher;
use App\Models\GiftVoucherCode;
use App\Models\Item;
use BaconQrCode\Common\ErrorCorrectionLevel;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Database\UniqueConstraintViolationException;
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

            $code = $this->issueCode($companyId);

            $voucher = GiftVoucher::create([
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
                'redeem_code' => $code,
                'recipient_name' => $data['recipient_name'] ?? null,
                'recipient_email' => $data['recipient_email'] ?? null,
                'sender_name' => $data['sender_name'] ?? null,
                'heading' => $data['heading'] ?? null,
                'message' => $data['message'] ?? null,
                'theme_color' => $data['theme_color'] ?? '#4f46e5',
                'status' => GiftVoucher::STATUS_ACTIVE,
                'expires_at' => $data['expires_at'] ?? null,
            ]);

            GiftVoucherCode::where('code', $code)->update(['gift_voucher_id' => $voucher->id]);

            return $voucher;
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
            'qr' => $this->qrDataUri($voucher),
        ];
    }

    /**
     * QR code of the public voucher page, as an inline SVG data URI (error correction level Q, same as the
     * hub's segno codes). The URL is built on APP_URL, never on the request Host header.
     */
    public function qrDataUri(GiftVoucher $voucher): string
    {
        $url = rtrim((string) config('app.url'), '/').'/voucher/'.$voucher->redeem_code;
        $writer = new Writer(new ImageRenderer(new RendererStyle(240, 1), new SvgImageBackEnd));
        $svg = $writer->writeString($url, 'UTF-8', ErrorCorrectionLevel::Q());

        return 'data:image/svg+xml;base64,'.base64_encode($svg);
    }

    private function assertOpen(GiftVoucher $voucher): void
    {
        if ($voucher->status === GiftVoucher::STATUS_VOID) {
            throw ValidationException::withMessages(['status' => ['Voucher is void.']]);
        }
    }

    /**
     * Reserve a fresh code in the register. The unique index decides, not a prior existence check,
     * so two requests at once can never end up with the same code.
     */
    private function issueCode(int $companyId): string
    {
        for ($attempt = 0; $attempt < 20; $attempt++) {
            $raw = '';
            for ($i = 0; $i < 12; $i++) {
                $raw .= self::CODE_ALPHABET[random_int(0, strlen(self::CODE_ALPHABET) - 1)];
            }
            $code = implode('-', str_split($raw, 4));

            try {
                DB::transaction(fn () => GiftVoucherCode::create(['code' => $code, 'company_id' => $companyId]));

                return $code;
            } catch (UniqueConstraintViolationException) {
                continue;
            }
        }

        throw new \RuntimeException('Could not issue a unique voucher code.');
    }
}

<?php

namespace App\Http\Controllers\Company\GiftVoucher;

use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Models\Currency;
use App\Models\GiftVoucher;

/** Read-only validity check a website or booking widget can call without credentials. */
class PublicGiftVoucherController extends Controller
{
    public function __invoke(string $code)
    {
        $voucher = GiftVoucher::where('redeem_code', GiftVoucher::normaliseCode($code))->first();
        abort_unless($voucher, 404);

        return response()->json(['data' => [
            'voucher_number' => $voucher->voucher_number,
            'valid' => $voucher->display_status === GiftVoucher::STATUS_ACTIVE,
            'status' => $voucher->display_status,
            'amount' => $voucher->amount,
            'currency' => Currency::find($voucher->currency_id)?->code,
            'item_name' => $voucher->item_name,
            'expires_at' => $voucher->expires_at?->format('Y-m-d'),
            'issuer' => Company::find($voucher->company_id)?->name,
        ]])->header('Cache-Control', 'no-store');
    }
}

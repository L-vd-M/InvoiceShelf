<?php

namespace App\Mail;

use App\Models\Company;
use App\Models\GiftVoucher;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;

class SendGiftVoucherMail extends Mailable
{
    use Queueable;
    use SerializesModels;

    public function __construct(
        public GiftVoucher $voucher,
        public Company $company,
        public string $pdf,
        public string $subjectLine,
        public ?string $body = null,
    ) {}

    public function build()
    {
        return $this->subject($this->subjectLine)
            ->markdown('emails.send.gift-voucher', [
                'voucher' => $this->voucher,
                'company' => $this->company,
                'body' => $this->body,
                'url' => route('gift-voucher.public', ['code' => $this->voucher->redeem_code]),
            ])
            ->attachData($this->pdf, $this->voucher->voucher_number.'.pdf', ['mime' => 'application/pdf']);
    }
}

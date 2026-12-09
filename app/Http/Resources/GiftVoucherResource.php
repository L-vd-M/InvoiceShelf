<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class GiftVoucherResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'voucher_number' => $this->voucher_number,
            'redeem_code' => $this->redeem_code,
            'status' => $this->status,
            'display_status' => $this->display_status,
            'is_expired' => $this->is_expired,
            'amount' => $this->amount,
            'quantity' => $this->quantity,
            'currency_id' => $this->currency_id,
            'item_id' => $this->item_id,
            'item_name' => $this->item_name,
            'customer_id' => $this->customer_id,
            'customer' => $this->whenLoaded('customer', fn () => new CustomerResource($this->customer)),
            'recipient_name' => $this->recipient_name,
            'recipient_email' => $this->recipient_email,
            'sender_name' => $this->sender_name,
            'heading' => $this->heading,
            'message' => $this->message,
            'theme_color' => $this->theme_color,
            'expires_at' => $this->expires_at?->format('Y-m-d'),
            'sent_at' => $this->sent_at,
            'sent_to' => $this->sent_to,
            'claimed_at' => $this->claimed_at,
            'claimed_note' => $this->claimed_note,
            'public_url' => route('gift-voucher.public', ['code' => $this->redeem_code]),
            'created_at' => $this->created_at,
        ];
    }
}

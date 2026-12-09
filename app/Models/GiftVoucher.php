<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A digital or printed voucher a business sells or gives away for a rand value and/or a service or
 * product from its item list. `voucher_number` is gap-free per company (GV-000001); `redeem_code` is the
 * unguessable code printed on the voucher and shown on its public page. Claiming is a status change the
 * business ticks off; it books nothing (money handling stays in the normal invoice/payment flow).
 */
class GiftVoucher extends Model
{
    use HasFactory;

    public const STATUS_ACTIVE = 'ACTIVE';

    public const STATUS_CLAIMED = 'CLAIMED';

    public const STATUS_VOID = 'VOID';

    protected $guarded = ['id'];

    protected $appends = ['is_expired', 'display_status'];

    protected function casts(): array
    {
        return [
            'amount' => 'integer',
            'quantity' => 'float',
            'sequence_number' => 'integer',
            'expires_at' => 'date:Y-m-d',
            'sent_at' => 'datetime',
            'claimed_at' => 'datetime',
        ];
    }

    public function getIsExpiredAttribute(): bool
    {
        return $this->status === self::STATUS_ACTIVE
            && $this->expires_at !== null
            && $this->expires_at->endOfDay()->isPast();
    }

    public function getDisplayStatusAttribute(): string
    {
        return $this->is_expired ? 'EXPIRED' : $this->status;
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class);
    }

    public function currency(): BelongsTo
    {
        return $this->belongsTo(Currency::class);
    }

    public function scopeWhereCompany($query)
    {
        $query->where('gift_vouchers.company_id', request()->header('company'));
    }

    public static function normaliseCode(string $code): string
    {
        return strtoupper(preg_replace('/\s+/', '', $code));
    }
}

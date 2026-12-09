<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** One issued redeem/QR code. Never updated except for scan counts, never deleted: see the migration. */
class GiftVoucherCode extends Model
{
    public $timestamps = false;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['issued_at' => 'datetime', 'last_scanned_at' => 'datetime', 'scan_count' => 'integer'];
    }

    public function delete()
    {
        throw new \LogicException('Issued voucher codes are never deleted.');
    }
}

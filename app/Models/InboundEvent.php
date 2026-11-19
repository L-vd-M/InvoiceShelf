<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * A signed event received from another TARCZA application (spec 00 section 3.2). One row per webhook-id:
 * the dedupe key. `parked` rows kept their payload because the document is not (yet) payable.
 */
class InboundEvent extends Model
{
    public const PROCESSED = 'processed';

    public const PARKED = 'parked';

    protected $guarded = ['id'];

    protected $casts = ['processed_at' => 'datetime'];
}

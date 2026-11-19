<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

namespace App\Console\Commands;

use App\Services\Events\InboundEventService;
use Illuminate\Console\Command;

class ReplayParkedEvents extends Command
{
    protected $signature = 'events:replay-parked';

    protected $description = 'Retry inbound events that could not be booked yet (quote not invoiced, unknown document)';

    public function handle(InboundEventService $events): int
    {
        [$done, $left] = $events->replayParked();
        $this->info("booked {$done}, still parked {$left}");

        return self::SUCCESS;
    }
}

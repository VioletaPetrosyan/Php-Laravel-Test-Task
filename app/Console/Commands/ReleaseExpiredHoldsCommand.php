<?php

namespace App\Console\Commands;

use App\Services\CryptoBalanceService;
use Illuminate\Console\Command;

class ReleaseExpiredHoldsCommand extends Command
{
    protected $signature = 'crypto:release-expired-holds';

    protected $description = 'Release risk holds that have passed their hold_until timestamp';

    public function handle(CryptoBalanceService $balanceService): int
    {
        $count = $balanceService->releaseExpiredHolds();

        $this->info("Released {$count} expired hold(s).");

        return self::SUCCESS;
    }
}

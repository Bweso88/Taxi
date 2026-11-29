<?php

namespace App\Modules\Revenue\Actions;

use App\Modules\Identity\Models\User;
use App\Modules\Revenue\Models\DailyRevenue;

class CancelRevenue
{
    public function __construct(private UpdateRevenue $update) {}

    public function __invoke(DailyRevenue $revenue, string $reason, User $by): void
    {
        $this->update->assertEditable($revenue);
        $revenue->cancel($by, $reason);
    }
}

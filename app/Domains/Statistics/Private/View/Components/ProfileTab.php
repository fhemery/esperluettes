<?php

namespace App\Domains\Statistics\Private\View\Components;

use App\Domains\Statistics\Private\Services\MemberStatisticsService;
use App\Domains\Statistics\Private\Support\MemberStatistics;
use Illuminate\Contracts\View\View as ViewContract;
use Illuminate\View\Component;

/**
 * Statistiques tab of a member's profile.
 *
 * Self-hydrating: Profile hands it only the owner. Who may see it is decided
 * by StatisticsTabVisibility before this renders; the figures are the same
 * for every viewer.
 */
class ProfileTab extends Component
{
    public MemberStatistics $stats;

    public function __construct(
        MemberStatisticsService $service,
        public int $ownerUserId,
    ) {
        $this->stats = $service->forMember($this->ownerUserId);
    }

    public function render(): ViewContract
    {
        return view('statistics::components.profile-tab');
    }
}

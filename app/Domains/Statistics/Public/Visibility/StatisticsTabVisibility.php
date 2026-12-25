<?php

namespace App\Domains\Statistics\Public\Visibility;

use App\Domains\Auth\Public\Api\AuthPublicApi;
use App\Domains\Auth\Public\Api\Roles;
use App\Domains\Profile\Public\Contracts\ProfileTabVisibility;
use App\Domains\Settings\Public\Api\SettingsPublicApi;
use App\Domains\Statistics\Public\Providers\StatisticsServiceProvider;

/**
 * Who may see a member's Statistiques tab — the only enforcement point of the
 * rule, applied by Profile to both the tab strip and the direct URL.
 *
 * Guest: no. Owner: yes. Staff: yes, even when hidden. Not confirmed: no.
 * Otherwise: yes unless the owner turned on hide-statistics-tab.
 * Runs no counting query.
 */
class StatisticsTabVisibility implements ProfileTabVisibility
{
    private const STAFF_ROLES = [Roles::MODERATOR, Roles::ADMIN, Roles::TECH_ADMIN];

    public function __construct(
        private readonly AuthPublicApi $authApi,
        private readonly SettingsPublicApi $settingsApi,
    ) {
    }

    public function isVisible(int $ownerUserId, ?int $viewerId): bool
    {
        if ($viewerId === null) {
            return false;
        }

        if ($viewerId === $ownerUserId) {
            return true;
        }

        $roles = array_map(
            fn ($role) => $role->slug,
            $this->authApi->getRolesByUserIds([$viewerId])[$viewerId] ?? [],
        );

        if (array_intersect($roles, self::STAFF_ROLES) !== []) {
            return true;
        }

        if (!in_array(Roles::USER_CONFIRMED, $roles, true)) {
            return false;
        }

        return !(bool) $this->settingsApi->getValue(
            $ownerUserId,
            StatisticsServiceProvider::TAB_PROFILE,
            StatisticsServiceProvider::KEY_HIDE_STATISTICS_TAB,
        );
    }
}

<?php

namespace App\Services;

use App\Models\PricingProfile;
use App\Models\User;

class PricingProfileService
{
    /**
     * Taux horaires proposés par défaut selon la devise.
     */
    public const DEFAULT_RATES = ['XOF' => 10000, 'EUR' => 50, 'USD' => 55];

    public function defaultFor(User $user): PricingProfile
    {
        $profile = $user->pricingProfiles()->where('is_default', true)->first()
            ?? $user->pricingProfiles()->first();

        if ($profile === null) {
            $profile = $user->pricingProfiles()->create([
                'name' => 'Mon profil',
                'currency' => 'XOF',
                'hourly_rate' => self::DEFAULT_RATES['XOF'],
                'minimum_margin' => 0.20,
                'target_margin' => 0.35,
                'premium_margin' => 0.50,
                'default_risk_reserve' => 0.10,
                'default_revision_hours' => 0,
                'is_default' => true,
                'company_name' => $user->name,
                'quote_validity_days' => 30,
            ]);
        } elseif (! $profile->is_default) {
            $profile->update(['is_default' => true]);
        }

        return $profile;
    }
}

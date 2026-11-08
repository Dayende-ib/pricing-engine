<?php

namespace App\Services;

use App\DTOs\Pricing\PricingInput;
use App\DTOs\Pricing\PricingResult;
use App\Models\PricingProfile;
use App\Models\Project;
use App\Services\Pricing\PricingEngine;

class ProjectPricingService
{
    public function __construct(
        private readonly PricingEngine $engine,
        private readonly PricingProfileService $profiles,
    ) {}

    public function calculate(Project $project): PricingResult
    {
        $project->unsetRelation('features');
        $project->unsetRelation('externalCosts');
        $project->unsetRelation('pricingAdjustments');
        $project->load(['features', 'externalCosts', 'pricingAdjustments', 'pricingProfile']);

        if (! $project->pricingProfile instanceof PricingProfile) {
            $profile = $this->profiles->defaultFor($project->user);
            $project->update(['pricing_profile_id' => $profile->id]);
            $project->load('pricingProfile');
        }

        return $this->engine->calculate(PricingInput::fromProject($project));
    }
}

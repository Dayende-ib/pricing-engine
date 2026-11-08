<?php

namespace App\DTOs\AI;

use App\Enums\ComplexityLevel;
use App\Enums\RiskLevel;

readonly class AnalysisResult
{
    /**
     * @param  array<DetectedFeature>  $features
     * @param  array<SuggestedCost>  $externalCosts
     * @param  array<string>  $riskReasons
     * @param  array<string>  $warnings
     */
    public function __construct(
        public string $projectTypeKey,
        public string $projectTypeLabel,
        public array $features,
        public array $externalCosts,
        public ComplexityLevel $complexity,
        public RiskLevel $riskLevel,
        public int $durationMonths,
        public float $confidence,
        public string $summary,
        public array $riskReasons = [],
        public array $warnings = [],
    ) {}

    public function totalHours(): float
    {
        return array_sum(array_map(fn (DetectedFeature $f) => $f->totalHours(), $this->features));
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'project_type' => ['key' => $this->projectTypeKey, 'label' => $this->projectTypeLabel],
            'features' => array_map(fn (DetectedFeature $f) => $f->toArray(), $this->features),
            'external_costs' => array_map(fn (SuggestedCost $c) => $c->toArray(), $this->externalCosts),
            'complexity' => $this->complexity->value,
            'risk_level' => $this->riskLevel->value,
            'duration_months' => $this->durationMonths,
            'confidence' => $this->confidence,
            'summary' => $this->summary,
            'risk_reasons' => $this->riskReasons,
            'warnings' => $this->warnings,
            'total_hours' => $this->totalHours(),
        ];
    }
}

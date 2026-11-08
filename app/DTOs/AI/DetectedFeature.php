<?php

namespace App\DTOs\AI;

use App\Enums\ComplexityLevel;
use App\Enums\EstimationSource;

readonly class DetectedFeature
{
    public function __construct(
        public string $key,
        public string $name,
        public string $description,
        public int $quantity,
        public float $hoursPerUnit,
        public ComplexityLevel $complexity,
        public EstimationSource $source,
    ) {}

    public function totalHours(): float
    {
        return $this->hoursPerUnit * $this->quantity;
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'key' => $this->key,
            'name' => $this->name,
            'description' => $this->description,
            'quantity' => $this->quantity,
            'hours_per_unit' => $this->hoursPerUnit,
            'complexity' => $this->complexity->value,
            'source' => $this->source->value,
        ];
    }
}

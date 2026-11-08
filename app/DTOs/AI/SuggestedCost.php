<?php

namespace App\DTOs\AI;

use App\Enums\ExternalCostFrequency;

readonly class SuggestedCost
{
    public function __construct(
        public string $name,
        public float $amount,
        public ExternalCostFrequency $frequency,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'name' => $this->name,
            'amount' => $this->amount,
            'frequency' => $this->frequency->value,
        ];
    }
}

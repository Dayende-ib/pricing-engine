<?php

namespace App\Contracts;

use App\DTOs\AI\AnalysisResult;
use Carbon\CarbonInterface;

interface ProjectAnalyzer
{
    public function analyze(
        string $name,
        ?string $description,
        string $currency = 'XOF',
        ?CarbonInterface $deadline = null,
    ): AnalysisResult;
}

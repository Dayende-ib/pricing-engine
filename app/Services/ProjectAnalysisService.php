<?php

namespace App\Services;

use App\Contracts\ProjectAnalyzer;
use App\DTOs\AI\AnalysisResult;
use App\Enums\AIAnalysisStatus;
use App\Enums\EstimationSource;
use App\Enums\ProjectStatus;
use App\Models\AIAnalysis;
use App\Models\Project;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class ProjectAnalysisService
{
    public const PROVIDER = 'local';

    public const MODEL = 'regles-fr';

    public const PROMPT_VERSION = 'v1';

    public function __construct(private readonly ProjectAnalyzer $analyzer) {}

    /**
     * Analyse la description du projet et alimente fonctionnalités, coûts, complexité et risque.
     *
     * @param  bool  $replace  true : remplace les lignes générées par l'IA ; false : n'ajoute que ce qui manque.
     */
    public function analyze(Project $project, bool $replace = false): AIAnalysis
    {
        $result = $this->analyzer->analyze(
            $project->name,
            $project->description,
            $project->currency,
            $project->deadline,
        );

        return DB::transaction(function () use ($project, $result, $replace) {
            if ($replace) {
                $project->features()
                    ->whereIn('estimation_source', [EstimationSource::AI->value, EstimationSource::Template->value])
                    ->delete();
            }

            $this->applyFeatures($project, $result);
            $this->applyCosts($project, $result);

            $project->update([
                'complexity' => $result->complexity,
                'risk_level' => $result->riskLevel,
                'duration_months' => $project->duration_months ?: $result->durationMonths,
                'project_type' => $project->project_type ?: $result->projectTypeKey,
                'status' => in_array($project->status, [ProjectStatus::Draft, ProjectStatus::Analyzing], true)
                    ? ProjectStatus::Review
                    : $project->status,
            ]);

            return $project->aiAnalyses()->create([
                'provider' => self::PROVIDER,
                'model' => self::MODEL,
                'prompt_version' => self::PROMPT_VERSION,
                'input' => $project->description,
                'output' => json_encode($result->toArray(), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                'status' => AIAnalysisStatus::Completed,
                'confidence' => $result->confidence,
            ]);
        });
    }

    private function applyFeatures(Project $project, AnalysisResult $result): void
    {
        $existing = $project->features()->pluck('name')->map(fn (string $n) => Str::lower($n))->all();

        foreach ($result->features as $feature) {
            if (in_array(Str::lower($feature->name), $existing, true)) {
                continue;
            }

            $project->features()->create([
                'name' => $feature->name,
                'description' => $feature->description,
                'quantity' => $feature->quantity,
                'estimated_hours' => $feature->hoursPerUnit,
                'complexity' => $feature->complexity,
                'priority' => 'normal',
                'estimation_source' => $feature->source,
            ]);
        }
    }

    private function applyCosts(Project $project, AnalysisResult $result): void
    {
        $existing = $project->externalCosts()->pluck('name')->map(fn (string $n) => Str::lower($n))->all();

        foreach ($result->externalCosts as $cost) {
            if (in_array(Str::lower($cost->name), $existing, true)) {
                continue;
            }

            $project->externalCosts()->create([
                'name' => $cost->name,
                'description' => 'Suggéré par l\'analyse automatique',
                'amount' => $cost->amount,
                'frequency' => $cost->frequency,
                'quantity' => 1,
            ]);
        }
    }

    public function latest(Project $project): ?array
    {
        $analysis = $project->aiAnalyses()->latest('id')->first();

        if ($analysis === null || $analysis->output === null) {
            return null;
        }

        $data = json_decode($analysis->output, true);

        return is_array($data) ? $data : null;
    }
}

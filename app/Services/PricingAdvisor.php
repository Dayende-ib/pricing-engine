<?php

namespace App\Services;

use App\DTOs\Pricing\PricingResult;
use App\Enums\EstimationSource;
use App\Models\Project;
use App\Support\Money;

/**
 * Conseiller de prix local : produit des recommandations lisibles à partir des chiffres.
 */
class PricingAdvisor
{
    /**
     * @return array<int, array{level: string, text: string}>
     */
    public function advise(Project $project, PricingResult $result, ?float $confidence = null): array
    {
        $tips = [];
        $currency = $result->currency;
        $budgetMax = $project->budget_max !== null ? (float) $project->budget_max : null;
        $budgetMin = $project->budget_min !== null ? (float) $project->budget_min : null;

        if ($result->totalHours <= 0) {
            return [['level' => 'info', 'text' => 'Ajoutez des fonctionnalités ou lancez l\'analyse automatique pour obtenir un prix.']];
        }

        if ($budgetMax !== null && $budgetMax > 0) {
            if ($result->floorPrice > $budgetMax) {
                $tips[] = ['level' => 'warning', 'text' => 'Même le prix plancher ('.Money::format($result->floorPrice, $currency).') dépasse le budget du client ('.Money::format($budgetMax, $currency).'). '.$this->scopeCut($project, $result, $budgetMax)];
            } elseif ($result->targetPrice > $budgetMax) {
                $tips[] = ['level' => 'warning', 'text' => 'Le prix cible dépasse le budget du client. Proposez le prix plancher ('.Money::format($result->floorPrice, $currency).') ou réduisez le périmètre. '.$this->scopeCut($project, $result, $budgetMax)];
            } elseif ($result->premiumPrice <= $budgetMax) {
                $tips[] = ['level' => 'success', 'text' => 'Le budget du client couvre même le prix premium : vous pouvez viser le haut de la fourchette.'];
            } else {
                $tips[] = ['level' => 'success', 'text' => 'Le prix cible reste dans le budget du client.'];
            }
        } elseif ($budgetMin !== null && $result->floorPrice < $budgetMin) {
            $tips[] = ['level' => 'info', 'text' => 'Le budget minimum annoncé est supérieur à votre prix plancher : vous avez de la marge de négociation.'];
        }

        $effectiveRate = $result->targetPrice / $result->totalHours;
        $tips[] = ['level' => 'info', 'text' => 'Au prix cible, votre taux horaire effectif est de '.Money::format($effectiveRate, $currency).' par heure travaillée.'];

        if ($result->totalHours > 300) {
            $tips[] = ['level' => 'info', 'text' => 'Projet de plus de 300 heures : découpez-le en deux phases (version de départ puis évolutions) pour limiter le risque et faciliter la décision du client.'];
        }

        if ($project->deadline !== null && $project->deadline->isFuture()) {
            $workDays = max(1, now()->diffInDays($project->deadline) * 5 / 7);
            $needed = $result->totalHours / (float) config('ai_catalog.hours_per_day', 6);

            if ($needed > $workDays) {
                $tips[] = ['level' => 'warning', 'text' => sprintf('La charge (%.0f jours de travail) dépasse le temps disponible avant l\'échéance (%.0f jours ouvrés). Prévoyez un renfort ou majorez le prix pour urgence.', $needed, $workDays)];
            }
        }

        $aiHours = $project->features->filter(fn ($f) => $f->estimation_source === EstimationSource::AI || $f->estimation_source === EstimationSource::Template)->sum(fn ($f) => $f->getTotalHours());
        if ($aiHours > 0 && $result->totalHours > 0 && $aiHours / $result->totalHours > 0.8) {
            $tips[] = ['level' => 'info', 'text' => 'Plus de 80 % des heures viennent de l\'estimation automatique. Ajustez les heures qui vous semblent trop hautes ou trop basses.'];
        }

        if ($confidence !== null && $confidence < 0.5) {
            $tips[] = ['level' => 'warning', 'text' => 'Confiance de l\'analyse faible ('.round($confidence * 100).' %). Précisez la description du projet pour améliorer l\'estimation.'];
        }

        return $tips;
    }

    private function scopeCut(Project $project, PricingResult $result, float $budget): string
    {
        $price = $result->targetPrice;
        $hours = $result->totalHours;

        if ($hours <= 0 || $price <= $budget) {
            return '';
        }

        $candidates = $project->features
            ->filter(fn ($f) => ! in_array($f->name, ['Comptes utilisateurs et authentification', 'Tests et recette', 'Mise en production et formation'], true))
            ->sortByDesc(fn ($f) => $f->getTotalHours());

        $perHour = $price / $hours;
        $cut = [];
        $remaining = $price;

        foreach ($candidates as $feature) {
            if ($remaining <= $budget) {
                break;
            }
            $cut[] = $feature->name;
            $remaining -= $feature->getTotalHours() * $perHour;
        }

        if ($remaining > $budget || $cut === []) {
            return 'Le budget semble très en dessous de la charge réelle : renégociez le périmètre.';
        }

        return 'Pour tenir le budget, vous pourriez reporter : '.implode(', ', $cut).'.';
    }
}

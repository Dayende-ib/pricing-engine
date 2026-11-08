<?php

namespace App\Services;

use App\DTOs\Pricing\PricingResult;
use App\Enums\PricingTier;
use App\Enums\ProjectStatus;
use App\Enums\QuoteStatus;
use App\Models\Project;
use App\Models\Quote;
use App\Support\Money;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class QuoteGenerator
{
    public function __construct(private readonly ProjectPricingService $pricing) {}

    /**
     * Génère un devis dont le total est exactement le prix du palier choisi.
     * Marge, réserve de risque et ajustements sont répartis dans les lignes :
     * le client voit un prix par fonctionnalité, jamais la marge interne.
     */
    public function generate(Project $project, PricingTier $tier = PricingTier::Target, float $discount = 0.0, ?string $notes = null): Quote
    {
        $result = $this->pricing->calculate($project);
        $profile = $project->pricingProfile;
        $currency = $result->currency;

        return DB::transaction(function () use ($project, $result, $tier, $discount, $notes, $currency, $profile) {
            $quote = $project->quotes()->create([
                'quote_number' => $this->nextNumber(),
                'status' => QuoteStatus::Draft,
                'subtotal' => 0,
                'adjustments_total' => 0,
                'external_costs_total' => 0,
                'discount' => $discount,
                'total' => 0,
                'currency' => $currency,
                'valid_until' => now()->addDays((int) ($profile->quote_validity_days ?? 30)),
                'notes' => $notes ?? $profile->quote_terms,
                'tier' => $tier,
                'share_token' => Str::random(40),
            ]);

            $lines = $this->buildLines($project, $result, $tier);

            $subtotal = 0.0;
            $externalTotal = 0.0;

            foreach ($lines as $line) {
                $quote->items()->create([
                    'feature_id' => $line['feature_id'],
                    'description' => $line['description'],
                    'quantity' => 1,
                    'unit_price' => $line['price'],
                    'total' => $line['price'],
                ]);

                if ($line['feature_id'] === null) {
                    $externalTotal += $line['price'];
                } else {
                    $subtotal += $line['price'];
                }
            }

            $quote->update([
                'subtotal' => $subtotal,
                'external_costs_total' => $externalTotal,
                'total' => max(0, $subtotal + $externalTotal - $discount),
            ]);

            $project->update(['status' => ProjectStatus::Quoted]);

            return $quote->fresh('items');
        });
    }

    /**
     * @return array<int, array{feature_id: int|null, description: string, price: float}>
     */
    private function buildLines(Project $project, PricingResult $result, PricingTier $tier): array
    {
        $price = $result->getPrice($tier);
        $cost = $result->costBeforeMargin;
        $currency = $result->currency;
        $ratio = $cost > 0 ? $price / $cost : 0.0;

        $input = $project->pricingProfile;
        $rate = (float) $input->hourly_rate;
        $factor = $project->getComplexityFactor() * $project->getRiskFactor();
        $devCost = $result->baseDevelopmentCost;

        // Part des ajustements et de la réserve rattachée à chaque ligne de développement, au prorata.
        $overheadShare = $devCost > 0 ? ($result->adjustmentsTotal + $result->riskReserve) / $devCost : 0.0;

        $months = max(1, (int) ($project->duration_months ?: 1));
        $lines = [];

        foreach ($project->features as $feature) {
            $featureCost = $feature->getTotalHours() * $factor * $rate;
            $featureCost *= 1 + $overheadShare;

            $label = $feature->name.($feature->quantity > 1 ? " (x{$feature->quantity})" : '');
            $lines[] = ['feature_id' => $feature->id, 'description' => $label, 'price' => Money::round($featureCost * $ratio, $currency)];
        }

        foreach ($project->externalCosts as $externalCost) {
            $lines[] = [
                'feature_id' => null,
                'description' => $externalCost->name.' ('.$externalCost->frequency->label().')',
                'price' => Money::round($externalCost->getTotalCost($months) * $ratio, $currency),
            ];
        }

        // Corrige l'écart d'arrondi sur la plus grosse ligne pour que la somme soit exacte.
        if ($lines !== []) {
            $sum = array_sum(array_column($lines, 'price'));
            $gap = Money::round($price - $sum, $currency);
            $maxIndex = array_search(max(array_column($lines, 'price')), array_column($lines, 'price'), true);
            $lines[$maxIndex]['price'] = Money::round($lines[$maxIndex]['price'] + $gap, $currency);
        }

        return $lines;
    }

    private function nextNumber(): string
    {
        $prefix = 'DEV-'.now()->format('Y').'-';
        $last = Quote::query()->where('quote_number', 'like', $prefix.'%')->orderByDesc('quote_number')->value('quote_number');
        $next = $last ? ((int) substr($last, strlen($prefix))) + 1 : 1;

        return $prefix.str_pad((string) $next, 4, '0', STR_PAD_LEFT);
    }
}

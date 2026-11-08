<?php

namespace App\Services\AI;

use App\Contracts\ProjectAnalyzer;
use App\DTOs\AI\AnalysisResult;
use App\DTOs\AI\DetectedFeature;
use App\DTOs\AI\SuggestedCost;
use App\Enums\ComplexityLevel;
use App\Enums\EstimationSource;
use App\Enums\ExternalCostFrequency;
use App\Enums\RiskLevel;
use Carbon\CarbonInterface;
use Illuminate\Support\Str;

/**
 * Moteur d'analyse 100 % local : aucune connexion, aucun service externe.
 *
 * Il lit la description d'un projet en français (ou en anglais courant),
 * repère les fonctionnalités connues du catalogue (config/ai_catalog.php),
 * estime les heures, la complexité, le risque, la durée et les coûts externes.
 */
class LocalAnalyzer implements ProjectAnalyzer
{
    private const NUMBER_WORDS = [
        'un' => 1, 'une' => 1, 'deux' => 2, 'trois' => 3, 'quatre' => 4, 'cinq' => 5, 'six' => 6,
        'sept' => 7, 'huit' => 8, 'neuf' => 9, 'dix' => 10, 'douze' => 12, 'quinze' => 15, 'vingt' => 20,
    ];

    private const LEVELS = [ComplexityLevel::Low, ComplexityLevel::Normal, ComplexityLevel::High, ComplexityLevel::VeryHigh];

    /** @var array<string, mixed> */
    private array $catalog;

    public function __construct()
    {
        $this->catalog = config('ai_catalog');
    }

    public function analyze(
        string $name,
        ?string $description,
        string $currency = 'XOF',
        ?CarbonInterface $deadline = null,
    ): AnalysisResult {
        $rawText = trim($name.'. '.($description ?? ''));
        $text = $this->normalize($rawText);
        $sentences = array_values(array_filter(array_map('trim', preg_split('/[.!?;\n]+/', $text) ?: [])));

        $typeKey = $this->detectProjectType($text);
        $typeLabel = $typeKey !== null ? $this->catalog['project_types'][$typeKey]['label'] : 'Projet sur mesure';

        $features = [];
        $detectedKeys = [];

        foreach ($this->catalog['features'] as $key => $def) {
            $sentence = $this->findSentence($sentences, $def['keywords']);

            if ($sentence === null) {
                continue;
            }

            $detectedKeys[] = $key;
            $features[] = $this->buildFeature($key, $def, $sentence, $text, EstimationSource::AI);
        }

        $warnings = [];
        $detectedCount = count($features);

        if ($typeKey !== null && $detectedCount < 12) {
            foreach ($this->catalog['project_types'][$typeKey]['baseline'] as $key) {
                if (in_array($key, $detectedKeys, true)) {
                    continue;
                }

                $detectedKeys[] = $key;
                $features[] = $this->buildFeature($key, $this->catalog['features'][$key], '', $text, EstimationSource::Template, "Proposé d'après le type « {$typeLabel} ».");
            }
        }

        if ($features === []) {
            $warnings[] = 'La description est trop vague pour détecter des fonctionnalités. Ajoutez des détails (écrans, utilisateurs, paiements...) pour une estimation plus fiable.';
            $features[] = new DetectedFeature(
                'scoping',
                'Cadrage et analyse des besoins',
                'Atelier de cadrage pour définir le périmètre exact du projet.',
                1, 12.0, ComplexityLevel::Normal, EstimationSource::Template,
            );
        } else {
            $features = array_merge($features, $this->buildOverhead($features));
        }

        $totalHours = array_sum(array_map(fn (DetectedFeature $f) => $f->totalHours(), $features));

        $integrations = $this->countFlag($detectedKeys, 'integration');
        $realtime = $this->countFlag($detectedKeys, 'realtime') > 0;
        $complexity = $this->computeComplexity($features, $totalHours, $integrations, $realtime);

        [$risk, $riskReasons] = $this->computeRisk($text, $rawText, $totalHours, $integrations, $detectedKeys, $deadline, $complexity);

        $duration = $this->computeDuration($totalHours, $complexity, $risk, $deadline);

        if (mb_strlen($rawText) < 150 && $detectedCount > 0) {
            $warnings[] = 'La description est courte : les estimations sont à confirmer avec le client.';
        }

        $costs = $this->suggestCosts($detectedKeys, $typeKey, $currency);
        $confidence = $this->computeConfidence($detectedCount, mb_strlen($rawText), $typeKey !== null, count($warnings));

        $summary = sprintf(
            '%s : %d fonctionnalité(s) identifiée(s), environ %s h de travail, complexité %s, risque %s, durée estimée %d mois.',
            $typeLabel,
            count($features),
            number_format($totalHours, 0, ',', ' '),
            Str::lower($complexity->label()),
            Str::lower($risk->label()),
            $duration,
        );

        return new AnalysisResult(
            projectTypeKey: $typeKey ?? 'custom',
            projectTypeLabel: $typeLabel,
            features: $features,
            externalCosts: $costs,
            complexity: $complexity,
            riskLevel: $risk,
            durationMonths: $duration,
            confidence: $confidence,
            summary: $summary,
            riskReasons: $riskReasons,
            warnings: $warnings,
        );
    }

    private function normalize(string $text): string
    {
        $text = str_replace(['’', '‘', '`'], "'", $text);

        return Str::of(Str::ascii(mb_strtolower($text)))->replaceMatches('/[ \t]+/', ' ')->toString();
    }

    private function keywordPattern(string $keyword): string
    {
        return '/(?<![a-z0-9])'.preg_quote($keyword, '/').'(?:s|x)?(?![a-z0-9])/u';
    }

    private function detectProjectType(string $text): ?string
    {
        $best = null;
        $bestScore = 0;

        foreach ($this->catalog['project_types'] as $key => $type) {
            $score = 0;

            foreach ($type['keywords'] as $keyword) {
                $score += preg_match_all($this->keywordPattern($keyword), $text);
            }

            if ($score > $bestScore) {
                $best = $key;
                $bestScore = $score;
            }
        }

        return $best;
    }

    /**
     * @param  array<string>  $sentences
     * @param  array<string>  $keywords
     */
    private function findSentence(array $sentences, array $keywords): ?string
    {
        foreach ($sentences as $sentence) {
            foreach ($keywords as $keyword) {
                if (preg_match($this->keywordPattern($keyword), $sentence)) {
                    return $sentence;
                }
            }
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $def
     */
    private function buildFeature(string $key, array $def, string $sentence, string $text, EstimationSource $source, ?string $note = null): DetectedFeature
    {
        $complexity = ComplexityLevel::from($def['complexity']);
        $hours = (float) $def['hours'];
        $notes = [];

        if ($sentence !== '') {
            foreach ($this->catalog['modifiers']['simplify'] as $word) {
                if (preg_match($this->keywordPattern($word), $sentence)) {
                    $hours *= $this->catalog['modifiers']['simplify_factor'];
                    $complexity = $this->shiftLevel($complexity, -1);
                    $notes[] = 'version simplifiée';

                    break;
                }
            }

            foreach ($this->catalog['modifiers']['complexify'] as $word) {
                if (preg_match($this->keywordPattern($word), $sentence)) {
                    $hours *= $this->catalog['modifiers']['complexify_factor'];
                    $complexity = $this->shiftLevel($complexity, 1);
                    $notes[] = 'version avancée';

                    break;
                }
            }
        }

        $quantity = 1;

        if (isset($def['unit'])) {
            $quantity = $this->extractQuantity($text, $def['unit']) ?? ($def['default_qty'] ?? 1);
            $quantity = max(1, min($quantity, $def['max_qty'] ?? 99));
        }

        $description = $note ?? ($sentence !== '' ? 'Détecté dans la description du projet' : '');

        if ($notes !== [] && $note === null) {
            $description .= ' ('.implode(', ', $notes).')';
        }

        return new DetectedFeature(
            key: $key,
            name: $def['label'],
            description: $description,
            quantity: $quantity,
            hoursPerUnit: round($hours, 1),
            complexity: $complexity,
            source: $source,
        );
    }

    private function shiftLevel(ComplexityLevel $level, int $delta): ComplexityLevel
    {
        $index = array_search($level, self::LEVELS, true);
        $index = max(0, min(count(self::LEVELS) - 1, (int) $index + $delta));

        return self::LEVELS[$index];
    }

    private function extractQuantity(string $text, string $unit): ?int
    {
        $stem = rtrim($unit, 's');
        $numbers = implode('|', array_merge(['\d{1,3}'], array_keys(self::NUMBER_WORDS)));

        if (preg_match('/(?<![a-z0-9])('.$numbers.')\s+(?:[a-z]+\s+){0,2}'.preg_quote($stem, '/').'s?(?![a-z0-9])/u', $text, $m)) {
            return is_numeric($m[1]) ? (int) $m[1] : self::NUMBER_WORDS[$m[1]];
        }

        return null;
    }

    /**
     * @param  array<DetectedFeature>  $features
     * @return array<DetectedFeature>
     */
    private function buildOverhead(array $features): array
    {
        $devHours = array_sum(array_map(fn (DetectedFeature $f) => $f->totalHours(), $features));
        $overhead = [];

        foreach ($this->catalog['overhead'] as $key => $def) {
            $hours = max((float) $def['min_hours'], round($devHours * $def['percent']));
            $overhead[] = new DetectedFeature(
                $key,
                $def['label'],
                'Prestation transverse calculée à '.round($def['percent'] * 100).' % des heures de développement.',
                1,
                $hours,
                ComplexityLevel::from($def['complexity']),
                EstimationSource::Template,
            );
        }

        return $overhead;
    }

    /**
     * @param  array<string>  $keys
     */
    private function countFlag(array $keys, string $flag): int
    {
        return count(array_filter($keys, fn (string $key) => ! empty($this->catalog['features'][$key][$flag])));
    }

    /**
     * @param  array<DetectedFeature>  $features
     */
    private function computeComplexity(array $features, float $hours, int $integrations, bool $realtime): ComplexityLevel
    {
        $points = match (true) {
            $hours >= 500 => 3,
            $hours >= 250 => 2,
            $hours >= 100 => 1,
            default => 0,
        };

        $points += min(2, $integrations);
        $points += $realtime ? 1 : 0;
        $points += count(array_filter($features, fn (DetectedFeature $f) => $f->complexity === ComplexityLevel::VeryHigh));

        return match (true) {
            $points <= 1 => ComplexityLevel::Low,
            $points <= 3 => ComplexityLevel::Normal,
            $points <= 5 => ComplexityLevel::High,
            default => ComplexityLevel::VeryHigh,
        };
    }

    /**
     * @param  array<string>  $detectedKeys
     * @return array{0: RiskLevel, 1: array<string>}
     */
    private function computeRisk(string $text, string $rawText, float $hours, int $integrations, array $detectedKeys, ?CarbonInterface $deadline, ComplexityLevel $complexity): array
    {
        $points = 0;
        $reasons = [];

        $riskWords = 0;
        foreach ($this->catalog['risk_words'] as $word) {
            if (preg_match($this->keywordPattern($word), $text)) {
                $riskWords++;
            }
        }
        if ($riskWords > 0) {
            $points += min(2, $riskWords);
            $reasons[] = 'La description mentionne des contraintes sensibles (urgence, migration, conformité...).';
        }

        if (mb_strlen($rawText) < 150) {
            $points++;
            $reasons[] = 'Description succincte : le périmètre peut évoluer.';
        }

        if ($integrations >= 2) {
            $points++;
            $reasons[] = $integrations.' dépendances à des services tiers (paiement, SMS, cartes...).';
        }

        if (in_array('migration', $detectedKeys, true)) {
            $points++;
            $reasons[] = 'Reprise de données ou d\'un système existant.';
        }

        if ($deadline !== null && $deadline->isFuture()) {
            $workDays = max(1, now()->diffInDays($deadline) * 5 / 7);
            $needed = ($hours * $complexity->factor()) / (float) $this->catalog['hours_per_day'];
            $ratio = $needed / $workDays;

            if ($ratio > 1) {
                $points += 2;
                $reasons[] = 'Échéance très serrée par rapport à la charge estimée.';
            } elseif ($ratio > 0.7) {
                $points++;
                $reasons[] = 'Échéance serrée : peu de marge en cas d\'imprévu.';
            }
        }

        $level = match (true) {
            $points <= 1 => RiskLevel::Low,
            $points <= 3 => RiskLevel::Medium,
            default => RiskLevel::High,
        };

        return [$level, $reasons];
    }

    private function computeDuration(float $hours, ComplexityLevel $complexity, RiskLevel $risk, ?CarbonInterface $deadline): int
    {
        if ($deadline !== null && $deadline->isFuture()) {
            return max(1, (int) ceil(now()->diffInDays($deadline) / 30));
        }

        $adjusted = $hours * $complexity->factor() * $risk->factor();

        return max(1, (int) ceil($adjusted / (float) $this->catalog['hours_per_month']));
    }

    /**
     * @param  array<string>  $detectedKeys
     * @return array<SuggestedCost>
     */
    private function suggestCosts(array $detectedKeys, ?string $typeKey, string $currency): array
    {
        $rate = (float) ($this->catalog['currency_rates'][$currency] ?? 1.0);
        $costs = [];

        foreach ($this->catalog['external_costs'] as $def) {
            $triggers = $def['when'];
            $matches = in_array('*', $triggers, true)
                || array_intersect($triggers, $detectedKeys) !== []
                || ($typeKey !== null && in_array('type:'.$typeKey, $triggers, true));

            if (! $matches) {
                continue;
            }

            $amount = $def['amount'] * $rate;
            $amount = $currency === 'XOF' ? round($amount / 500) * 500 : round($amount);

            $costs[] = new SuggestedCost($def['name'], max(1, $amount), ExternalCostFrequency::from($def['frequency']));
        }

        return $costs;
    }

    private function computeConfidence(int $detected, int $length, bool $typeKnown, int $warnings): float
    {
        $score = 0.35 + min(0.4, $detected * 0.05);
        $score += $length > 300 ? 0.1 : ($length > 150 ? 0.05 : 0);
        $score += $typeKnown ? 0.1 : 0;
        $score -= $warnings * 0.1;

        return round(max(0.2, min(0.95, $score)), 2);
    }
}

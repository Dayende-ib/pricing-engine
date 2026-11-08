<?php

namespace Tests\Unit\Services\AI;

use App\Enums\ComplexityLevel;
use App\Enums\EstimationSource;
use App\Enums\RiskLevel;
use App\Services\AI\LocalAnalyzer;
use Tests\TestCase;

class LocalAnalyzerTest extends TestCase
{
    private function analyze(string $name, string $description, string $currency = 'XOF', $deadline = null)
    {
        return (new LocalAnalyzer)->analyze($name, $description, $currency, $deadline);
    }

    private function featureNames($result): array
    {
        return array_map(fn ($f) => $f->name, $result->features);
    }

    public function test_detects_features_and_project_type_from_a_french_description(): void
    {
        $result = $this->analyze('Boutique Awa', 'Boutique en ligne avec catalogue de produits, panier et paiement Orange Money. Espace admin pour gérer les commandes.');

        $names = $this->featureNames($result);

        $this->assertSame('e_commerce', $result->projectTypeKey);
        $this->assertContains('Catalogue de produits', $names);
        $this->assertContains('Panier et commande', $names);
        $this->assertContains('Paiement Mobile Money', $names);
        $this->assertContains('Back-office d\'administration', $names);
        $this->assertContains('Tests et recette', $names);
    }

    public function test_accents_and_case_are_ignored(): void
    {
        $result = $this->analyze('Appli', 'APPLICATION MOBILE avec RÉSERVATION et géolocalisation des salons');

        $names = $this->featureNames($result);

        $this->assertContains('Application mobile (Android / iOS)', $names);
        $this->assertContains('Réservation et prise de rendez-vous', $names);
        $this->assertContains('Cartographie et géolocalisation', $names);
    }

    public function test_quantities_are_extracted_from_the_text(): void
    {
        $result = $this->analyze('Site', 'Site vitrine avec 8 pages et un site en 3 langues.');

        $pages = collect($result->features)->firstWhere('key', 'pages');
        $langs = collect($result->features)->firstWhere('key', 'multilang');

        $this->assertSame(8, $pages->quantity);
        $this->assertSame(3, $langs->quantity);
    }

    public function test_modifiers_change_hours_and_complexity(): void
    {
        $simple = collect($this->analyze('A', 'Un tableau de bord simple pour suivre les ventes.')->features)->firstWhere('key', 'dashboard');
        $advanced = collect($this->analyze('A', 'Un tableau de bord avancé pour suivre les ventes.')->features)->firstWhere('key', 'dashboard');

        $this->assertLessThan($advanced->hoursPerUnit, $simple->hoursPerUnit);
        $this->assertSame(ComplexityLevel::Low, $simple->complexity);
        $this->assertSame(ComplexityLevel::High, $advanced->complexity);
    }

    public function test_vague_descriptions_get_a_scoping_task_and_a_warning(): void
    {
        $result = $this->analyze('Truc', 'Une appli');

        $this->assertCount(1, $result->features);
        $this->assertSame('Cadrage et analyse des besoins', $result->features[0]->name);
        $this->assertNotEmpty($result->warnings);
        $this->assertLessThan(0.5, $result->confidence);
    }

    public function test_template_features_are_flagged_with_their_source(): void
    {
        $result = $this->analyze('Site', 'Site vitrine pour mon entreprise.');

        $sources = collect($result->features)->mapWithKeys(fn ($f) => [$f->key => $f->source]);

        $this->assertSame(EstimationSource::AI, $sources['pages']);
        $this->assertSame(EstimationSource::Template, $sources['testing']);
    }

    public function test_complex_projects_are_rated_higher_than_simple_ones(): void
    {
        $simple = $this->analyze('Site', 'Site vitrine avec 3 pages et un formulaire de contact. Le client souhaite une refonte complète du design et un cahier des charges détaillé.');
        $complex = $this->analyze('Plateforme', 'Marketplace multi-vendeurs avec application mobile, paiement Orange Money, paiement par carte, chat en temps réel, géolocalisation, mode hors ligne, intégration ERP, tableau de bord, facturation, gestion de stock et suivi des livraisons. Migration de l\'ancien système, projet urgent.');

        $this->assertContains($simple->complexity, [ComplexityLevel::Low, ComplexityLevel::Normal]);
        $this->assertContains($complex->complexity, [ComplexityLevel::High, ComplexityLevel::VeryHigh]);
        $this->assertSame(RiskLevel::High, $complex->riskLevel);
        $this->assertGreaterThan($simple->totalHours() * 5, $complex->totalHours());
    }

    public function test_tight_deadline_raises_risk(): void
    {
        $text = 'Boutique en ligne avec catalogue de produits, panier, paiement Orange Money, espace admin, gestion de stock et suivi des livraisons, avec notifications SMS pour les clients.';

        $relaxed = $this->analyze('B', $text, 'XOF', now()->addMonths(8));
        $tight = $this->analyze('B', $text, 'XOF', now()->addDays(10));

        $this->assertContains('Échéance très serrée par rapport à la charge estimée.', $tight->riskReasons);
        $this->assertNotContains('Échéance très serrée par rapport à la charge estimée.', $relaxed->riskReasons);
    }

    public function test_external_costs_are_converted_to_the_project_currency(): void
    {
        $xof = collect($this->analyze('Site', 'Site vitrine avec 3 pages.', 'XOF')->externalCosts)->firstWhere('name', 'Hébergement serveur');
        $eur = collect($this->analyze('Site', 'Site vitrine avec 3 pages.', 'EUR')->externalCosts)->firstWhere('name', 'Hébergement serveur');

        $this->assertSame(12.0, $eur->amount);
        $this->assertGreaterThan(5000, $xof->amount);
    }
}

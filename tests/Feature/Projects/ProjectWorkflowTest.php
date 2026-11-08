<?php

namespace Tests\Feature\Projects;

use App\Enums\EstimationSource;
use App\Enums\PricingTier;
use App\Enums\ProjectStatus;
use App\Enums\QuoteStatus;
use App\Models\Project;
use App\Models\User;
use App\Services\PricingProfileService;
use App\Services\ProjectAnalysisService;
use App\Services\ProjectPricingService;
use App\Services\QuoteGenerator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class ProjectWorkflowTest extends TestCase
{
    use RefreshDatabase;

    private function makeProject(User $user, string $description = 'Boutique en ligne avec catalogue de produits, panier, paiement Orange Money et espace admin.'): Project
    {
        $profile = app(PricingProfileService::class)->defaultFor($user);

        $project = Project::create([
            'user_id' => $user->id,
            'pricing_profile_id' => $profile->id,
            'name' => 'Boutique Awa',
            'description' => $description,
            'currency' => $profile->currency,
            'status' => ProjectStatus::Draft,
        ]);

        app(ProjectAnalysisService::class)->analyze($project);

        return $project->fresh();
    }

    public function test_default_pricing_profile_is_created_on_demand(): void
    {
        $user = User::factory()->create();

        $profile = app(PricingProfileService::class)->defaultFor($user);

        $this->assertTrue($profile->is_default);
        $this->assertSame('XOF', $profile->currency);
        $this->assertSame($profile->id, app(PricingProfileService::class)->defaultFor($user)->id);
    }

    public function test_creating_a_project_runs_the_local_analysis(): void
    {
        $user = User::factory()->create();

        Livewire::actingAs($user)
            ->test('pages::projects.create')
            ->set('name', 'Boutique Awa')
            ->set('description', 'Boutique en ligne avec catalogue de produits, panier, paiement Orange Money et espace admin.')
            ->call('save')
            ->assertHasNoErrors()
            ->assertRedirect();

        $project = Project::firstOrFail();

        $this->assertSame(ProjectStatus::Review, $project->status);
        $this->assertGreaterThan(5, $project->features()->count());
        $this->assertGreaterThan(0, $project->externalCosts()->count());
        $this->assertSame(1, $project->aiAnalyses()->count());
        $this->assertSame('local', $project->aiAnalyses()->first()->provider);
    }

    public function test_description_is_required(): void
    {
        Livewire::actingAs(User::factory()->create())
            ->test('pages::projects.create')
            ->set('name', 'X')
            ->call('save')
            ->assertHasErrors(['description']);
    }

    public function test_reanalysis_keeps_manual_features_and_does_not_duplicate(): void
    {
        $project = $this->makeProject(User::factory()->create());
        $project->features()->create(['name' => 'Module sur mesure', 'quantity' => 1, 'estimated_hours' => 10, 'complexity' => 'normal', 'priority' => 'normal', 'estimation_source' => EstimationSource::Human]);
        $count = $project->features()->count();

        app(ProjectAnalysisService::class)->analyze($project, replace: true);

        $this->assertSame($count, $project->features()->count());
        $this->assertTrue($project->features()->where('name', 'Module sur mesure')->exists());
    }

    public function test_pricing_tiers_are_ordered_and_use_rounded_prices(): void
    {
        $project = $this->makeProject(User::factory()->create());

        $result = app(ProjectPricingService::class)->calculate($project);

        $this->assertGreaterThan(0, $result->floorPrice);
        $this->assertLessThan($result->targetPrice, $result->floorPrice);
        $this->assertLessThan($result->premiumPrice, $result->targetPrice);
        $this->assertGreaterThan($result->costBeforeMargin, $result->floorPrice);
    }

    public function test_quote_total_matches_the_selected_tier_exactly(): void
    {
        $project = $this->makeProject(User::factory()->create());
        $expected = app(ProjectPricingService::class)->calculate($project)->getPrice(PricingTier::Premium);

        $quote = app(QuoteGenerator::class)->generate($project, PricingTier::Premium);

        $this->assertEqualsWithDelta($expected, (float) $quote->total, 0.01);
        $this->assertEqualsWithDelta($expected, (float) $quote->items->sum('total'), 0.01);
        $this->assertSame(ProjectStatus::Quoted, $project->fresh()->status);
        $this->assertMatchesRegularExpression('/^DEV-\d{4}-0001$/', $quote->quote_number);
        $this->assertNotNull($quote->share_token);
    }

    public function test_quote_discount_is_deducted_from_the_total(): void
    {
        $project = $this->makeProject(User::factory()->create());
        $price = app(ProjectPricingService::class)->calculate($project)->targetPrice;

        $quote = app(QuoteGenerator::class)->generate($project, PricingTier::Target, 50000);

        $this->assertEqualsWithDelta($price - 50000, (float) $quote->total, 0.01);
    }

    public function test_quote_numbers_increment(): void
    {
        $project = $this->makeProject(User::factory()->create());

        $first = app(QuoteGenerator::class)->generate($project);
        $second = app(QuoteGenerator::class)->generate($project);

        $this->assertStringEndsWith('0001', $first->quote_number);
        $this->assertStringEndsWith('0002', $second->quote_number);
    }

    public function test_editing_hours_inline_updates_the_price_and_marks_the_source_as_human(): void
    {
        $user = User::factory()->create();
        $project = $this->makeProject($user);
        $feature = $project->features()->where('name', 'Panier et commande')->firstOrFail();
        $before = app(ProjectPricingService::class)->calculate($project)->targetPrice;

        Livewire::actingAs($user)
            ->test('pages::projects.show', ['project' => $project])
            ->set("rows.{$feature->id}.hours", 200);

        $feature->refresh();
        $this->assertEquals(200, $feature->estimated_hours);
        $this->assertSame(EstimationSource::Human, $feature->estimation_source);
        $this->assertGreaterThan($before, app(ProjectPricingService::class)->calculate($project->fresh())->targetPrice);
    }

    public function test_invalid_inline_values_are_rejected(): void
    {
        $user = User::factory()->create();
        $project = $this->makeProject($user);
        $feature = $project->features()->firstOrFail();
        $original = (float) $feature->estimated_hours;

        Livewire::actingAs($user)
            ->test('pages::projects.show', ['project' => $project])
            ->set("rows.{$feature->id}.hours", -5);

        $this->assertEquals($original, (float) $feature->fresh()->estimated_hours);
    }

    public function test_features_costs_and_adjustments_can_be_added_and_removed(): void
    {
        $user = User::factory()->create();
        $project = $this->makeProject($user);
        $featureCount = $project->features()->count();

        $component = Livewire::actingAs($user)->test('pages::projects.show', ['project' => $project])
            ->set('newName', 'Module fidélité')->set('newHours', 12)->call('addFeature')->assertHasNoErrors()
            ->set('costName', 'Licence')->set('costAmount', 25000)->call('addCost')->assertHasNoErrors()
            ->set('adjName', 'Urgence')->set('adjValue', 10)->call('addAdjustment')->assertHasNoErrors();

        $this->assertSame($featureCount + 1, $project->features()->count());
        $this->assertTrue($project->externalCosts()->where('name', 'Licence')->exists());
        $this->assertSame(1, $project->pricingAdjustments()->count());

        $featureId = $project->features()->where('name', 'Module fidélité')->value('id');
        $component->call('removeFeature', $featureId);
        $this->assertSame($featureCount, $project->features()->count());
    }

    public function test_assistant_can_extend_an_existing_project(): void
    {
        $user = User::factory()->create();
        $project = $this->makeProject($user);

        Livewire::actingAs($user)
            ->test('pages::projects.show', ['project' => $project])
            ->set('extraText', 'Le client veut aussi un chat en direct avec ses clients.')
            ->call('askAssistant')
            ->assertHasNoErrors();

        $this->assertTrue($project->features()->where('name', 'Messagerie / chat')->exists());
        $this->assertStringContainsString('chat en direct', $project->fresh()->description);
    }

    public function test_generating_a_quote_from_the_project_page_redirects_to_it(): void
    {
        $user = User::factory()->create();
        $project = $this->makeProject($user);

        Livewire::actingAs($user)
            ->test('pages::projects.show', ['project' => $project])
            ->set('tier', 'floor')
            ->call('generateQuote')
            ->assertHasNoErrors()
            ->assertRedirect();

        $this->assertSame(PricingTier::Floor, $project->quotes()->first()->tier);
    }

    public function test_users_cannot_open_other_users_projects_or_quotes(): void
    {
        $owner = User::factory()->create();
        $project = $this->makeProject($owner);
        $quote = app(QuoteGenerator::class)->generate($project);
        $other = User::factory()->create();

        $this->actingAs($other)->get(route('projects.show', $project))->assertNotFound();
        $this->actingAs($other)->get(route('quotes.show', $quote))->assertNotFound();
        $this->actingAs($other)->get(route('quotes.print', $quote))->assertNotFound();
    }

    public function test_pages_render_for_the_owner(): void
    {
        $user = User::factory()->create();
        $project = $this->makeProject($user);
        $quote = app(QuoteGenerator::class)->generate($project);

        $this->actingAs($user);
        $this->get(route('dashboard'))->assertOk()->assertSee('Boutique Awa');
        $this->get(route('projects.index'))->assertOk()->assertSee('Boutique Awa');
        $this->get(route('projects.create'))->assertOk();
        $this->get(route('projects.show', $project))->assertOk()->assertSee('Analyse de l');
        $this->get(route('quotes.index'))->assertOk()->assertSee($quote->quote_number);
        $this->get(route('quotes.show', $quote))->assertOk()->assertSee($quote->quote_number);
        $this->get(route('quotes.print', $quote))->assertOk()->assertSee($quote->quote_number);
        $this->get(route('pricing.edit'))->assertOk();
    }

    public function test_client_can_view_and_accept_a_quote_from_the_public_link(): void
    {
        $project = $this->makeProject(User::factory()->create());
        $quote = app(QuoteGenerator::class)->generate($project);
        $quote->update(['status' => QuoteStatus::Sent]);

        $this->get(route('quotes.share', $quote->share_token))->assertOk()->assertSee('Accepter le devis');
        $this->assertSame(QuoteStatus::Viewed, $quote->fresh()->status);

        $this->post(route('quotes.accept', $quote->share_token))->assertRedirect();

        $this->assertSame(QuoteStatus::Accepted, $quote->fresh()->status);
        $this->assertSame(ProjectStatus::Accepted, $project->fresh()->status);
        $this->get(route('quotes.share', $quote->share_token))->assertSee('accepté');
    }

    public function test_a_quote_that_was_answered_cannot_be_changed_by_the_client(): void
    {
        $project = $this->makeProject(User::factory()->create());
        $quote = app(QuoteGenerator::class)->generate($project);

        $this->post(route('quotes.decline', $quote->share_token));
        $this->post(route('quotes.accept', $quote->share_token));

        $this->assertSame(QuoteStatus::Rejected, $quote->fresh()->status);
    }

    public function test_unknown_share_token_returns_404(): void
    {
        $this->get(route('quotes.share', 'inconnu'))->assertNotFound();
    }

    public function test_pricing_settings_are_saved_as_fractions(): void
    {
        $user = User::factory()->create();

        Livewire::actingAs($user)
            ->test('pages::settings.pricing')
            ->set('hourly_rate', '15000')
            ->set('minimum_margin', '25')
            ->set('target_margin', '40')
            ->set('premium_margin', '55')
            ->set('company_name', 'Studio Awa')
            ->call('save')
            ->assertHasNoErrors();

        $profile = app(PricingProfileService::class)->defaultFor($user)->fresh();

        $this->assertEquals(15000, $profile->hourly_rate);
        $this->assertEquals(0.40, $profile->target_margin);
        $this->assertSame('Studio Awa', $profile->company_name);
    }

    public function test_pricing_settings_reject_inconsistent_margins(): void
    {
        Livewire::actingAs(User::factory()->create())
            ->test('pages::settings.pricing')
            ->set('minimum_margin', '40')
            ->set('target_margin', '30')
            ->call('save')
            ->assertHasErrors(['target_margin']);
    }
}

<?php

use App\DTOs\Pricing\PricingResult;
use App\Enums\AdjustmentType;
use App\Enums\ComplexityLevel;
use App\Enums\EstimationSource;
use App\Enums\ExternalCostFrequency;
use App\Enums\PricingTier;
use App\Enums\RiskLevel;
use App\Models\Project;
use App\Services\PricingAdvisor;
use App\Services\ProjectAnalysisService;
use App\Services\ProjectPricingService;
use App\Services\QuoteGenerator;
use Flux\Flux;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Component;

new class extends Component {
    public Project $project;

    /** @var array<int, array{name: string, quantity: int|string, hours: float|string, complexity: string}> */
    public array $rows = [];

    /** @var array<int, array{name: string, amount: float|string, quantity: int|string, frequency: string}> */
    public array $costRows = [];

    public string $complexity = 'normal';
    public string $risk = 'low';
    public string $tier = 'target';

    // Formulaires d'ajout
    public string $newName = '';
    public string $newHours = '';
    public string $newQty = '1';
    public string $costName = '';
    public string $costAmount = '';
    public string $costFrequency = 'one_time';
    public string $adjName = '';
    public string $adjType = 'percentage';
    public string $adjValue = '';
    public string $extraText = '';

    // Devis
    public string $discount = '';
    public string $notes = '';

    // Informations du projet
    public string $editName = '';
    public string $editClient = '';
    public string $editEmail = '';
    public ?string $editDeadline = null;
    public ?string $editBudgetMin = null;
    public ?string $editBudgetMax = null;
    public string $editDuration = '';

    public function mount(Project $project): void
    {
        abort_unless($project->user_id === Auth::id(), 404);

        $this->project = $project;
        $this->complexity = $project->complexity->value;
        $this->risk = $project->risk_level->value;
        $this->loadRows();
        $this->fillInfo();
        $this->notes = (string) ($project->pricingProfile?->quote_terms ?? '');
    }

    private function loadRows(): void
    {
        $this->rows = $this->project->features()->orderBy('id')->get()->mapWithKeys(fn ($f) => [
            $f->id => [
                'name' => $f->name,
                'quantity' => $f->quantity,
                'hours' => (float) $f->estimated_hours,
                'complexity' => $f->complexity->value,
            ],
        ])->all();

        $this->costRows = $this->project->externalCosts()->orderBy('id')->get()->mapWithKeys(fn ($c) => [
            $c->id => [
                'name' => $c->name,
                'amount' => (float) $c->amount,
                'quantity' => $c->quantity,
                'frequency' => $c->frequency->value,
            ],
        ])->all();
    }

    private function fillInfo(): void
    {
        $this->editName = $this->project->name;
        $this->editClient = (string) $this->project->client_name;
        $this->editEmail = (string) $this->project->client_email;
        $this->editDeadline = $this->project->deadline?->format('Y-m-d');
        $this->editBudgetMin = $this->project->budget_min !== null ? (string) (float) $this->project->budget_min : null;
        $this->editBudgetMax = $this->project->budget_max !== null ? (string) (float) $this->project->budget_max : null;
        $this->editDuration = (string) ($this->project->duration_months ?? '');
    }

    private function refreshProject(): void
    {
        $this->project->refresh();
        unset($this->result, $this->advice);
    }

    // ---------- Édition en ligne des fonctionnalités et coûts ----------

    public function updated(string $name, mixed $value): void
    {
        $parts = explode('.', $name);

        if (count($parts) === 3 && $parts[0] === 'rows') {
            $this->saveFeatureField((int) $parts[1], $parts[2]);
        } elseif (count($parts) === 3 && $parts[0] === 'costRows') {
            $this->saveCostField((int) $parts[1], $parts[2]);
        }
    }

    private function saveFeatureField(int $id, string $field): void
    {
        $feature = $this->project->features()->find($id);
        $row = $this->rows[$id] ?? null;

        if ($feature === null || $row === null) {
            return;
        }

        $validator = validator($row, [
            'name' => ['required', 'string', 'max:150'],
            'quantity' => ['required', 'integer', 'min:1', 'max:999'],
            'hours' => ['required', 'numeric', 'min:0', 'max:9999'],
            'complexity' => ['required', Rule::enum(ComplexityLevel::class)],
        ]);

        if ($validator->fails()) {
            $this->rows[$id] = [
                'name' => $feature->name,
                'quantity' => $feature->quantity,
                'hours' => (float) $feature->estimated_hours,
                'complexity' => $feature->complexity->value,
            ];
            Flux::toast(variant: 'danger', text: 'Valeur invalide : '.$validator->errors()->first());

            return;
        }

        $data = [
            'name' => $row['name'],
            'quantity' => (int) $row['quantity'],
            'estimated_hours' => (float) $row['hours'],
            'complexity' => $row['complexity'],
        ];

        if ($field === 'hours') {
            $data['estimation_source'] = EstimationSource::Human;
        }

        $feature->update($data);
        $this->refreshProject();
    }

    private function saveCostField(int $id, string $field): void
    {
        $cost = $this->project->externalCosts()->find($id);
        $row = $this->costRows[$id] ?? null;

        if ($cost === null || $row === null) {
            return;
        }

        $validator = validator($row, [
            'name' => ['required', 'string', 'max:150'],
            'amount' => ['required', 'numeric', 'min:0'],
            'quantity' => ['required', 'integer', 'min:1', 'max:999'],
            'frequency' => ['required', Rule::enum(ExternalCostFrequency::class)],
        ]);

        if ($validator->fails()) {
            $this->costRows[$id] = [
                'name' => $cost->name,
                'amount' => (float) $cost->amount,
                'quantity' => $cost->quantity,
                'frequency' => $cost->frequency->value,
            ];
            Flux::toast(variant: 'danger', text: 'Valeur invalide : '.$validator->errors()->first());

            return;
        }

        $cost->update([
            'name' => $row['name'],
            'amount' => (float) $row['amount'],
            'quantity' => (int) $row['quantity'],
            'frequency' => $row['frequency'],
        ]);
        $this->refreshProject();
    }

    public function updatedComplexity(string $value): void
    {
        if (ComplexityLevel::tryFrom($value)) {
            $this->project->update(['complexity' => $value]);
            $this->refreshProject();
        }
    }

    public function updatedRisk(string $value): void
    {
        if (RiskLevel::tryFrom($value)) {
            $this->project->update(['risk_level' => $value]);
            $this->refreshProject();
        }
    }

    // ---------- Ajouts et suppressions ----------

    public function addFeature(): void
    {
        $data = $this->validate([
            'newName' => ['required', 'string', 'max:150'],
            'newHours' => ['required', 'numeric', 'min:0', 'max:9999'],
            'newQty' => ['required', 'integer', 'min:1', 'max:999'],
        ], [], ['newName' => 'nom', 'newHours' => 'heures', 'newQty' => 'quantité']);

        $feature = $this->project->features()->create([
            'name' => $data['newName'],
            'quantity' => (int) $data['newQty'],
            'estimated_hours' => (float) $data['newHours'],
            'complexity' => ComplexityLevel::Normal,
            'priority' => 'normal',
            'estimation_source' => EstimationSource::Human,
        ]);

        $this->rows[$feature->id] = [
            'name' => $feature->name,
            'quantity' => $feature->quantity,
            'hours' => (float) $feature->estimated_hours,
            'complexity' => 'normal',
        ];
        $this->reset('newName', 'newHours');
        $this->newQty = '1';
        $this->refreshProject();
    }

    public function removeFeature(int $id): void
    {
        $this->project->features()->whereKey($id)->delete();
        unset($this->rows[$id]);
        $this->refreshProject();
    }

    public function addCost(): void
    {
        $data = $this->validate([
            'costName' => ['required', 'string', 'max:150'],
            'costAmount' => ['required', 'numeric', 'min:0'],
            'costFrequency' => ['required', Rule::enum(ExternalCostFrequency::class)],
        ], [], ['costName' => 'nom', 'costAmount' => 'montant', 'costFrequency' => 'fréquence']);

        $cost = $this->project->externalCosts()->create([
            'name' => $data['costName'],
            'amount' => (float) $data['costAmount'],
            'frequency' => $data['costFrequency'],
            'quantity' => 1,
        ]);

        $this->costRows[$cost->id] = [
            'name' => $cost->name,
            'amount' => (float) $cost->amount,
            'quantity' => 1,
            'frequency' => $cost->frequency->value,
        ];
        $this->reset('costName', 'costAmount');
        $this->refreshProject();
    }

    public function removeCost(int $id): void
    {
        $this->project->externalCosts()->whereKey($id)->delete();
        unset($this->costRows[$id]);
        $this->refreshProject();
    }

    public function addAdjustment(): void
    {
        $data = $this->validate([
            'adjName' => ['required', 'string', 'max:150'],
            'adjType' => ['required', Rule::enum(AdjustmentType::class)],
            'adjValue' => ['required', 'numeric', 'min:-100000000', 'max:100000000'],
        ], [], ['adjName' => 'nom', 'adjValue' => 'valeur']);

        $this->project->pricingAdjustments()->create([
            'name' => $data['adjName'],
            'type' => $data['adjType'],
            'value' => (float) $data['adjValue'],
        ]);

        $this->reset('adjName', 'adjValue');
        $this->refreshProject();
    }

    public function removeAdjustment(int $id): void
    {
        $this->project->pricingAdjustments()->whereKey($id)->delete();
        $this->refreshProject();
    }

    // ---------- Assistant IA local ----------

    public function askAssistant(): void
    {
        $data = $this->validate(['extraText' => ['required', 'string', 'min:5', 'max:3000']], [], ['extraText' => 'précision']);

        $this->project->update([
            'description' => trim($this->project->description."\n".$data['extraText']),
        ]);

        $before = $this->project->features()->count();
        app(ProjectAnalysisService::class)->analyze($this->project);
        $added = $this->project->features()->count() - $before;

        $this->extraText = '';
        $this->afterAnalysis();
        Flux::toast(variant: 'success', text: $added > 0 ? "{$added} nouvelle(s) fonctionnalité(s) ajoutée(s)." : 'Aucune nouvelle fonctionnalité détectée.');
    }

    public function reanalyze(): void
    {
        app(ProjectAnalysisService::class)->analyze($this->project, replace: true);
        $this->afterAnalysis();
        Flux::toast(variant: 'success', text: 'Estimation automatique recalculée.');
    }

    private function afterAnalysis(): void
    {
        $this->refreshProject();
        $this->complexity = $this->project->complexity->value;
        $this->risk = $this->project->risk_level->value;
        $this->loadRows();
        unset($this->analysis);
    }

    // ---------- Projet et devis ----------

    public function saveInfo(): void
    {
        $data = $this->validate([
            'editName' => ['required', 'string', 'max:150'],
            'editClient' => ['nullable', 'string', 'max:150'],
            'editEmail' => ['nullable', 'email', 'max:150'],
            'editDeadline' => ['nullable', 'date'],
            'editBudgetMin' => ['nullable', 'numeric', 'min:0'],
            'editBudgetMax' => ['nullable', 'numeric', 'min:0'],
            'editDuration' => ['nullable', 'integer', 'min:1', 'max:60'],
        ], [], ['editName' => 'nom', 'editEmail' => 'email', 'editDeadline' => 'échéance', 'editBudgetMin' => 'budget minimum', 'editBudgetMax' => 'budget maximum', 'editDuration' => 'durée']);

        $this->project->update([
            'name' => $data['editName'],
            'client_name' => $data['editClient'] ?: null,
            'client_email' => $data['editEmail'] ?: null,
            'deadline' => $data['editDeadline'] ?: null,
            'budget_min' => $data['editBudgetMin'] ?: null,
            'budget_max' => $data['editBudgetMax'] ?: null,
            'duration_months' => $data['editDuration'] ?: null,
        ]);

        $this->refreshProject();
        Flux::modal('edit-project')->close();
        Flux::toast(variant: 'success', text: 'Projet mis à jour.');
    }

    public function generateQuote(): void
    {
        $data = $this->validate([
            'tier' => ['required', Rule::enum(PricingTier::class)],
            'discount' => ['nullable', 'numeric', 'min:0'],
            'notes' => ['nullable', 'string', 'max:3000'],
        ]);

        if ($this->project->features()->doesntExist()) {
            Flux::toast(variant: 'danger', text: 'Ajoutez au moins une fonctionnalité avant de générer un devis.');

            return;
        }

        $quote = app(QuoteGenerator::class)->generate(
            $this->project,
            PricingTier::from($data['tier']),
            (float) ($data['discount'] ?: 0),
            $data['notes'] ?: null,
        );

        $this->redirectRoute('quotes.show', $quote, navigate: true);
    }

    public function deleteProject(): void
    {
        $this->project->delete();
        $this->redirectRoute('projects.index', navigate: true);
    }

    // ---------- Données calculées ----------

    #[Computed]
    public function result(): PricingResult
    {
        return app(ProjectPricingService::class)->calculate($this->project);
    }

    #[Computed]
    public function analysis(): ?array
    {
        return app(ProjectAnalysisService::class)->latest($this->project);
    }

    #[Computed]
    public function advice(): array
    {
        return app(PricingAdvisor::class)->advise($this->project, $this->result, $this->analysis['confidence'] ?? null);
    }

    #[Computed]
    public function quotes()
    {
        return $this->project->quotes()->latest()->get();
    }
}; ?>

@use('App\Support\Money')
@php
    $result = $this->result;
    $currency = $result->currency;
    $hours = fn ($v) => rtrim(rtrim(number_format((float) $v, 1, ',', ' '), '0'), ',');
    $plain = fn ($label) => str_starts_with($label, 'Heures') || str_starts_with($label, 'Facteur');
    $tierColors = ['floor' => 'amber', 'target' => 'indigo', 'premium' => 'emerald'];
@endphp

<div class="mx-auto flex w-full max-w-6xl flex-col gap-6">
    {{-- En-tête --}}
    <div class="flex flex-wrap items-start justify-between gap-3">
        <div class="min-w-0">
            <flux:button :href="route('projects.index')" wire:navigate variant="subtle" size="sm" icon="arrow-left" class="-ms-2 mb-1">Projets</flux:button>
            <div class="flex flex-wrap items-center gap-3">
                <flux:heading size="xl" level="1">{{ $project->name }}</flux:heading>
                <flux:badge :color="$project->status->color()">{{ $project->status->label() }}</flux:badge>
            </div>
            <flux:text>
                {{ $project->client_name ?: 'Sans client' }}
                @if ($project->deadline) · échéance {{ $project->deadline->translatedFormat('d F Y') }} @endif
                @if ($project->budget_max) · budget client {{ Money::format($project->budget_max, $currency) }} @endif
            </flux:text>
        </div>

        <div class="flex items-center gap-2">
            <flux:modal.trigger name="edit-project">
                <flux:button icon="pencil-square">Infos</flux:button>
            </flux:modal.trigger>
            <flux:dropdown align="end">
                <flux:button icon="ellipsis-horizontal" />
                <flux:menu>
                    <flux:menu.item icon="arrow-path" wire:click="reanalyze" wire:confirm="Recalculer l'estimation automatique ? Vos lignes modifiées à la main sont conservées.">Réanalyser avec l'assistant</flux:menu.item>
                    <flux:menu.item icon="trash" variant="danger" wire:click="deleteProject" wire:confirm="Supprimer définitivement ce projet et ses devis ?">Supprimer le projet</flux:menu.item>
                </flux:menu>
            </flux:dropdown>
        </div>
    </div>

    <div class="grid gap-6 lg:grid-cols-3">
        {{-- Colonne gauche : contenu du projet --}}
        <div class="flex flex-col gap-6 lg:col-span-2">

            {{-- Analyse de l'assistant --}}
            @if ($this->analysis)
                <flux:card class="flex flex-col gap-3">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <div class="flex items-center gap-2">
                            <flux:icon.sparkles class="size-5 text-indigo-500" />
                            <flux:heading>Analyse de l'assistant</flux:heading>
                        </div>
                        @php $conf = (int) round(($this->analysis['confidence'] ?? 0) * 100); @endphp
                        <flux:badge :color="$conf >= 70 ? 'green' : ($conf >= 45 ? 'amber' : 'red')">Confiance {{ $conf }} %</flux:badge>
                    </div>
                    <flux:text>{{ $this->analysis['summary'] }}</flux:text>
                    @foreach (array_merge($this->analysis['risk_reasons'] ?? [], $this->analysis['warnings'] ?? []) as $note)
                        <div class="flex items-start gap-2 text-sm text-amber-700 dark:text-amber-400">
                            <flux:icon.exclamation-triangle class="mt-0.5 size-4 shrink-0" />
                            <span>{{ $note }}</span>
                        </div>
                    @endforeach
                    <form wire:submit="askAssistant" class="mt-1 flex flex-col gap-2">
                        <flux:textarea wire:model="extraText" rows="2" placeholder="Ajouter une précision : « Le client veut aussi un chat en direct et une application mobile »" />
                        <div>
                            <flux:button type="submit" size="sm" icon="plus">
                                <span wire:loading.remove wire:target="askAssistant">Compléter avec l'assistant</span>
                                <span wire:loading wire:target="askAssistant">Analyse...</span>
                            </flux:button>
                        </div>
                    </form>
                </flux:card>
            @endif

            {{-- Fonctionnalités --}}
            <flux:card class="flex flex-col gap-4">
                <div class="flex items-center justify-between">
                    <flux:heading size="lg">Fonctionnalités et heures</flux:heading>
                    <flux:text>{{ $hours($result->totalHours) }} h au total (avec facteurs)</flux:text>
                </div>

                @forelse ($rows as $id => $row)
                    <div wire:key="feature-{{ $id }}" class="flex flex-wrap items-end gap-2 border-b border-zinc-200 pb-3 last:border-0 dark:border-zinc-700">
                        <div class="min-w-48 flex-1">
                            <flux:input wire:model.blur="rows.{{ $id }}.name" size="sm" aria-label="Nom" />
                        </div>
                        <div class="w-16">
                            <flux:input wire:model.blur="rows.{{ $id }}.quantity" type="number" min="1" size="sm" aria-label="Quantité" title="Quantité" />
                        </div>
                        <div class="w-24">
                            <flux:input wire:model.blur="rows.{{ $id }}.hours" type="number" min="0" step="0.5" size="sm" aria-label="Heures par unité" title="Heures par unité" />
                        </div>
                        <div class="w-36">
                            <flux:select wire:model.live="rows.{{ $id }}.complexity" size="sm" aria-label="Complexité">
                                @foreach (ComplexityLevel::cases() as $level)
                                    <flux:select.option :value="$level->value">{{ $level->label() }}</flux:select.option>
                                @endforeach
                            </flux:select>
                        </div>
                        <flux:button size="sm" variant="subtle" icon="x-mark" wire:click="removeFeature({{ $id }})" aria-label="Supprimer" />
                    </div>
                @empty
                    <flux:text>Aucune fonctionnalité. Ajoutez-en une ci-dessous ou laissez l'assistant analyser la description.</flux:text>
                @endforelse

                <div class="text-xs text-zinc-500">Colonnes : nom, quantité, heures par unité, complexité.</div>

                <form wire:submit="addFeature" class="flex flex-wrap items-end gap-2 rounded-lg bg-zinc-50 p-3 dark:bg-zinc-900/50">
                    <div class="min-w-48 flex-1"><flux:input wire:model="newName" size="sm" placeholder="Nouvelle fonctionnalité" aria-label="Nom" /></div>
                    <div class="w-16"><flux:input wire:model="newQty" type="number" min="1" size="sm" aria-label="Quantité" /></div>
                    <div class="w-24"><flux:input wire:model="newHours" type="number" min="0" step="0.5" size="sm" placeholder="Heures" aria-label="Heures" /></div>
                    <flux:button type="submit" size="sm" icon="plus">Ajouter</flux:button>
                </form>
                @error('newName') <flux:text class="text-red-600">{{ $message }}</flux:text> @enderror
                @error('newHours') <flux:text class="text-red-600">{{ $message }}</flux:text> @enderror
            </flux:card>

            {{-- Coûts externes --}}
            <flux:card class="flex flex-col gap-4">
                <flux:heading size="lg">Coûts externes</flux:heading>
                <flux:text>Hébergement, licences, SMS... Les coûts mensuels sont multipliés par la durée du projet ({{ $project->duration_months ?: 1 }} mois).</flux:text>

                @foreach ($costRows as $id => $row)
                    <div wire:key="cost-{{ $id }}" class="flex flex-wrap items-end gap-2 border-b border-zinc-200 pb-3 last:border-0 dark:border-zinc-700">
                        <div class="min-w-48 flex-1"><flux:input wire:model.blur="costRows.{{ $id }}.name" size="sm" aria-label="Nom" /></div>
                        <div class="w-32"><flux:input wire:model.blur="costRows.{{ $id }}.amount" type="number" min="0" step="any" size="sm" aria-label="Montant" /></div>
                        <div class="w-32">
                            <flux:select wire:model.live="costRows.{{ $id }}.frequency" size="sm" aria-label="Fréquence">
                                @foreach (ExternalCostFrequency::cases() as $freq)
                                    <flux:select.option :value="$freq->value">{{ $freq->label() }}</flux:select.option>
                                @endforeach
                            </flux:select>
                        </div>
                        <flux:button size="sm" variant="subtle" icon="x-mark" wire:click="removeCost({{ $id }})" aria-label="Supprimer" />
                    </div>
                @endforeach

                <form wire:submit="addCost" class="flex flex-wrap items-end gap-2 rounded-lg bg-zinc-50 p-3 dark:bg-zinc-900/50">
                    <div class="min-w-48 flex-1"><flux:input wire:model="costName" size="sm" placeholder="Nouveau coût" aria-label="Nom" /></div>
                    <div class="w-32"><flux:input wire:model="costAmount" type="number" min="0" step="any" size="sm" placeholder="Montant" aria-label="Montant" /></div>
                    <div class="w-32">
                        <flux:select wire:model="costFrequency" size="sm" aria-label="Fréquence">
                            @foreach (ExternalCostFrequency::cases() as $freq)
                                <flux:select.option :value="$freq->value">{{ $freq->label() }}</flux:select.option>
                            @endforeach
                        </flux:select>
                    </div>
                    <flux:button type="submit" size="sm" icon="plus">Ajouter</flux:button>
                </form>
                @error('costName') <flux:text class="text-red-600">{{ $message }}</flux:text> @enderror
                @error('costAmount') <flux:text class="text-red-600">{{ $message }}</flux:text> @enderror
            </flux:card>

            {{-- Ajustements --}}
            <flux:card class="flex flex-col gap-4">
                <flux:heading size="lg">Ajustements de prix</flux:heading>
                <flux:text>Majoration pour urgence, remise fidélité... en pourcentage du coût de développement, ou en montant fixe (négatif pour une réduction).</flux:text>

                @foreach ($project->pricingAdjustments as $adjustment)
                    <div wire:key="adj-{{ $adjustment->id }}" class="flex items-center justify-between gap-2 border-b border-zinc-200 pb-2 last:border-0 dark:border-zinc-700">
                        <span>{{ $adjustment->name }}</span>
                        <span class="flex items-center gap-2">
                            <flux:badge>{{ $adjustment->type === AdjustmentType::Percentage ? (float) $adjustment->value.' %' : Money::format($adjustment->value, $currency) }}</flux:badge>
                            <flux:button size="sm" variant="subtle" icon="x-mark" wire:click="removeAdjustment({{ $adjustment->id }})" aria-label="Supprimer" />
                        </span>
                    </div>
                @endforeach

                <form wire:submit="addAdjustment" class="flex flex-wrap items-end gap-2 rounded-lg bg-zinc-50 p-3 dark:bg-zinc-900/50">
                    <div class="min-w-48 flex-1"><flux:input wire:model="adjName" size="sm" placeholder="Ex : Majoration urgence" aria-label="Nom" /></div>
                    <div class="w-32">
                        <flux:select wire:model="adjType" size="sm" aria-label="Type">
                            @foreach (AdjustmentType::cases() as $type)
                                <flux:select.option :value="$type->value">{{ $type->label() }}</flux:select.option>
                            @endforeach
                        </flux:select>
                    </div>
                    <div class="w-28"><flux:input wire:model="adjValue" type="number" step="any" size="sm" placeholder="Valeur" aria-label="Valeur" /></div>
                    <flux:button type="submit" size="sm" icon="plus">Ajouter</flux:button>
                </form>
                @error('adjName') <flux:text class="text-red-600">{{ $message }}</flux:text> @enderror
                @error('adjValue') <flux:text class="text-red-600">{{ $message }}</flux:text> @enderror
            </flux:card>
        </div>

        {{-- Colonne droite : prix --}}
        <div class="flex flex-col gap-4 lg:sticky lg:top-4 lg:self-start">
            <flux:card class="flex flex-col gap-4">
                <flux:heading size="lg">Prix proposé</flux:heading>

                <div class="flex flex-col gap-2">
                    @foreach (PricingTier::cases() as $case)
                        @php $selected = $tier === $case->value; @endphp
                        <button type="button" wire:click="$set('tier', '{{ $case->value }}')" wire:key="tier-{{ $case->value }}"
                            class="rounded-lg border p-3 text-start transition {{ $selected ? 'border-indigo-500 bg-indigo-50 ring-1 ring-indigo-500 dark:bg-indigo-950/40' : 'border-zinc-200 hover:border-zinc-400 dark:border-zinc-700' }}">
                            <div class="flex items-center justify-between">
                                <span class="font-medium">{{ $case->label() }}</span>
                                <flux:badge size="sm" :color="$tierColors[$case->value]">Marge {{ round($result->getMargin($case)) }} %</flux:badge>
                            </div>
                            <div class="text-xl font-semibold">{{ Money::format($result->getPrice($case), $currency) }}</div>
                            <div class="text-xs text-zinc-500">{{ $case->description() }}</div>
                        </button>
                    @endforeach
                </div>

                <div class="grid grid-cols-2 gap-3">
                    <flux:select wire:model.live="complexity" label="Complexité">
                        @foreach (ComplexityLevel::cases() as $level)
                            <flux:select.option :value="$level->value">{{ $level->label() }}</flux:select.option>
                        @endforeach
                    </flux:select>
                    <flux:select wire:model.live="risk" label="Risque">
                        @foreach (RiskLevel::cases() as $level)
                            <flux:select.option :value="$level->value">{{ $level->label() }}</flux:select.option>
                        @endforeach
                    </flux:select>
                </div>

                <flux:modal.trigger name="generate-quote">
                    <flux:button variant="primary" icon="document-text" class="w-full" :disabled="$result->totalHours <= 0">Générer le devis</flux:button>
                </flux:modal.trigger>

                <details class="text-sm">
                    <summary class="cursor-pointer font-medium">Voir le détail du calcul</summary>
                    <div class="mt-2 flex flex-col gap-1">
                        @foreach ($result->breakdown as $line)
                            <div class="flex justify-between gap-3 border-b border-zinc-100 py-1 dark:border-zinc-700">
                                <span>
                                    {{ $line->label }}
                                    @if ($line->detail)<span class="block text-xs text-zinc-500">{{ $line->detail }}</span>@endif
                                </span>
                                <span class="shrink-0 font-medium">{{ $plain($line->label) ? $hours($line->value) : Money::format($line->value, $currency) }}</span>
                            </div>
                        @endforeach
                    </div>
                </details>
            </flux:card>

            <flux:card class="flex flex-col gap-3">
                <div class="flex items-center gap-2">
                    <flux:icon.light-bulb class="size-5 text-amber-500" />
                    <flux:heading>Conseils</flux:heading>
                </div>
                @foreach ($this->advice as $tip)
                    <div class="flex items-start gap-2 text-sm {{ $tip['level'] === 'warning' ? 'text-amber-700 dark:text-amber-400' : ($tip['level'] === 'success' ? 'text-green-700 dark:text-green-400' : 'text-zinc-600 dark:text-zinc-300') }}">
                        <span class="mt-1.5 size-1.5 shrink-0 rounded-full bg-current"></span>
                        <span>{{ $tip['text'] }}</span>
                    </div>
                @endforeach
            </flux:card>

            @if ($this->quotes->isNotEmpty())
                <flux:card class="flex flex-col gap-2">
                    <flux:heading>Devis de ce projet</flux:heading>
                    @foreach ($this->quotes as $quote)
                        <a href="{{ route('quotes.show', $quote) }}" wire:navigate class="flex items-center justify-between gap-2 text-sm hover:opacity-80">
                            <span class="whitespace-nowrap">{{ $quote->quote_number }}</span>
                            <span class="flex items-center gap-2">
                                {{ Money::format($quote->total, $quote->currency) }}
                                <flux:badge size="sm" :color="$quote->status->color()">{{ $quote->status->label() }}</flux:badge>
                            </span>
                        </a>
                    @endforeach
                </flux:card>
            @endif
        </div>
    </div>

    {{-- Modale : générer un devis --}}
    <flux:modal name="generate-quote" class="w-full max-w-md">
        <form wire:submit="generateQuote" class="flex flex-col gap-4">
            <flux:heading size="lg">Générer le devis</flux:heading>
            <flux:text>Le client voit un prix par fonctionnalité. Votre marge n'apparaît jamais sur le document.</flux:text>

            <flux:radio.group wire:model="tier" label="Niveau de prix">
                @foreach (PricingTier::cases() as $case)
                    <flux:radio :value="$case->value" :label="$case->label().' : '.Money::format($result->getPrice($case), $currency)" />
                @endforeach
            </flux:radio.group>

            <flux:input wire:model="discount" type="number" min="0" step="any" label="Remise (optionnel)" :description="'Montant en '.$currency.' déduit du total.'" />
            <flux:textarea wire:model="notes" rows="4" label="Conditions (optionnel)" placeholder="Ex : Acompte de 40 % à la commande, solde à la livraison." />

            <div class="flex justify-end gap-2">
                <flux:modal.close><flux:button variant="ghost">Annuler</flux:button></flux:modal.close>
                <flux:button type="submit" variant="primary">Créer le devis</flux:button>
            </div>
        </form>
    </flux:modal>

    {{-- Modale : informations du projet --}}
    <flux:modal name="edit-project" class="w-full max-w-lg">
        <form wire:submit="saveInfo" class="flex flex-col gap-4">
            <flux:heading size="lg">Informations du projet</flux:heading>
            <flux:input wire:model="editName" label="Nom du projet" />
            <div class="grid gap-3 sm:grid-cols-2">
                <flux:input wire:model="editClient" label="Client" />
                <flux:input wire:model="editEmail" type="email" label="Email du client" />
                <flux:input wire:model="editDeadline" type="date" label="Échéance" />
                <flux:input wire:model="editDuration" type="number" min="1" label="Durée (mois)" description="Sert aux coûts mensuels." />
                <flux:input wire:model="editBudgetMin" type="number" min="0" step="any" label="Budget minimum" />
                <flux:input wire:model="editBudgetMax" type="number" min="0" step="any" label="Budget maximum" />
            </div>
            <div class="flex justify-end gap-2">
                <flux:modal.close><flux:button variant="ghost">Annuler</flux:button></flux:modal.close>
                <flux:button type="submit" variant="primary">Enregistrer</flux:button>
            </div>
        </form>
    </flux:modal>
</div>

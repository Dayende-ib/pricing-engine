<?php

use App\Models\Project;
use App\Services\PricingProfileService;
use App\Services\ProjectAnalysisService;
use Flux\Flux;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Nouveau projet')] class extends Component {
    public string $name = '';
    public string $description = '';
    public string $client_name = '';
    public string $client_email = '';
    public ?string $deadline = null;
    public ?float $budget_max = null;

    public const EXAMPLES = [
        'Boutique en ligne' => "Boutique en ligne de vêtements avec catalogue de produits, panier et paiement par Orange Money et Wave. Espace admin pour gérer les commandes et le stock. Site en français et anglais, avec 6 pages de contenu. Notifications SMS pour les livraisons.",
        'Site vitrine' => "Site vitrine pour un cabinet d'avocats avec 5 pages (accueil, présentation, expertises, équipe, contact), formulaire de contact, blog pour les actualités et référencement SEO.",
        'Application mobile' => "Application mobile Android et iOS de réservation de rendez-vous pour un salon de coiffure. Les clients se connectent, choisissent un créneau dans le calendrier et reçoivent des rappels par notification. Tableau de bord pour le gérant.",
        'Plateforme de gestion' => "Application web de gestion pour une école avec gestion des employés, comptes utilisateurs avec rôles et permissions, facturation des frais de scolarité, tableau de bord de statistiques et export PDF et Excel des rapports.",
    ];

    public function useExample(string $key): void
    {
        $this->description = self::EXAMPLES[$key] ?? $this->description;

        if ($this->name === '') {
            $this->name = $key;
        }
    }

    public function save(): void
    {
        $validated = $this->validate([
            'name' => ['required', 'string', 'max:150'],
            'description' => ['required', 'string', 'min:10', 'max:5000'],
            'client_name' => ['nullable', 'string', 'max:150'],
            'client_email' => ['nullable', 'email', 'max:150'],
            'deadline' => ['nullable', 'date', 'after:today'],
            'budget_max' => ['nullable', 'numeric', 'min:0'],
        ], [], [
            'name' => 'nom du projet',
            'description' => 'description',
            'client_email' => 'email du client',
            'deadline' => 'échéance',
            'budget_max' => 'budget',
        ]);

        $profile = app(PricingProfileService::class)->defaultFor(Auth::user());

        $project = Project::create([
            ...$validated,
            'user_id' => Auth::id(),
            'pricing_profile_id' => $profile->id,
            'currency' => $profile->currency,
            'status' => 'draft',
        ]);

        app(ProjectAnalysisService::class)->analyze($project);

        Flux::toast(variant: 'success', text: 'Projet analysé : '.$project->features()->count().' fonctionnalités estimées.');

        $this->redirectRoute('projects.show', $project, navigate: true);
    }
}; ?>

<div class="mx-auto flex w-full max-w-3xl flex-col gap-6">
    <div>
        <flux:heading size="xl" level="1">Nouveau projet</flux:heading>
        <flux:text>Décrivez simplement le besoin du client. L'assistant fait le reste : fonctionnalités, heures, risques, coûts et prix.</flux:text>
    </div>

    <form wire:submit="save" class="flex flex-col gap-5">
        <flux:input wire:model="name" label="Nom du projet" placeholder="Ex : Boutique en ligne Awa Mode" autofocus />

        <div class="flex flex-col gap-2">
            <flux:textarea wire:model="description" label="Que veut le client ?" rows="8"
                placeholder="Ex : Une boutique en ligne avec catalogue, panier, paiement Orange Money, espace admin pour gérer les commandes..."
                description="Plus vous donnez de détails (écrans, utilisateurs, paiements, intégrations), plus l'estimation est précise." />
            <div class="flex flex-wrap items-center gap-2">
                <flux:text size="sm">Besoin d'inspiration ?</flux:text>
                @foreach (array_keys(self::EXAMPLES) as $key)
                    <flux:button size="xs" type="button" wire:click="useExample('{{ $key }}')">{{ $key }}</flux:button>
                @endforeach
            </div>
        </div>

        <div class="grid gap-4 sm:grid-cols-2">
            <flux:input wire:model="client_name" label="Client (optionnel)" placeholder="Nom du client" />
            <flux:input wire:model="client_email" type="email" label="Email du client (optionnel)" />
        </div>

        <details class="rounded-lg border border-zinc-200 p-4 dark:border-zinc-700">
            <summary class="cursor-pointer font-medium">Options : échéance et budget du client</summary>
            <div class="mt-4 grid gap-4 sm:grid-cols-2">
                <flux:input wire:model="deadline" type="date" label="Échéance souhaitée" />
                <flux:input wire:model="budget_max" type="number" min="0" step="any" label="Budget maximum du client" />
            </div>
        </details>

        <div class="flex items-center gap-3">
            <flux:button type="submit" variant="primary" icon="sparkles">
                <span wire:loading.remove wire:target="save">Analyser et estimer</span>
                <span wire:loading wire:target="save">Analyse en cours...</span>
            </flux:button>
            <flux:button :href="route('projects.index')" wire:navigate variant="ghost">Annuler</flux:button>
        </div>
    </form>
</div>

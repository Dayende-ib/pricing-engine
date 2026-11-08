<?php

use App\Enums\ProjectStatus;
use App\Enums\QuoteStatus;
use App\Models\Project;
use App\Models\Quote;
use App\Services\PricingProfileService;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Tableau de bord')] class extends Component {
    #[Computed]
    public function currency(): string
    {
        return app(PricingProfileService::class)->defaultFor(Auth::user())->currency;
    }

    #[Computed]
    public function stats(): array
    {
        $userId = Auth::id();
        $quotes = Quote::query()->whereHas('project', fn ($q) => $q->where('user_id', $userId));

        $pending = (clone $quotes)->whereIn('status', [QuoteStatus::Draft, QuoteStatus::Sent, QuoteStatus::Viewed])->sum('total');
        $won = (clone $quotes)->where('status', QuoteStatus::Accepted)->sum('total');
        $accepted = (clone $quotes)->where('status', QuoteStatus::Accepted)->count();
        $answered = (clone $quotes)->whereIn('status', [QuoteStatus::Accepted, QuoteStatus::Rejected])->count();

        return [
            'projects' => Project::where('user_id', $userId)->count(),
            'pending' => (float) $pending,
            'won' => (float) $won,
            'rate' => $answered > 0 ? round($accepted / $answered * 100) : null,
        ];
    }

    #[Computed]
    public function recentProjects()
    {
        return Project::where('user_id', Auth::id())->latest()->limit(5)->get();
    }

    #[Computed]
    public function recentQuotes()
    {
        return Quote::query()->with('project')
            ->whereHas('project', fn ($q) => $q->where('user_id', Auth::id()))
            ->latest()->limit(5)->get();
    }
}; ?>

@use('App\Support\Money')

<div class="mx-auto flex w-full max-w-6xl flex-col gap-6">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <flux:heading size="xl" level="1">Bonjour {{ Str::before(auth()->user()->name, ' ') }}</flux:heading>
            <flux:text>Décrivez un projet, l'assistant l'estime et prépare votre devis. Tout fonctionne sans connexion.</flux:text>
        </div>
        <flux:button variant="primary" icon="sparkles" :href="route('projects.create')" wire:navigate>Nouveau projet</flux:button>
    </div>

    @if ($this->stats['projects'] === 0)
        <flux:card class="flex flex-col items-center gap-4 py-12 text-center">
            <flux:icon.sparkles class="size-10 text-indigo-500" />
            <flux:heading size="lg">Créez votre premier devis en 1 minute</flux:heading>
            <flux:text class="max-w-lg">Écrivez en quelques phrases ce que le client veut. L'assistant repère les fonctionnalités, estime les heures, les risques et les coûts, puis calcule trois prix : plancher, cible et premium.</flux:text>
            <flux:button variant="primary" icon="plus" :href="route('projects.create')" wire:navigate>Commencer</flux:button>
        </flux:card>
    @else
        <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
            <flux:card>
                <flux:text>Projets</flux:text>
                <flux:heading size="xl">{{ $this->stats['projects'] }}</flux:heading>
            </flux:card>
            <flux:card>
                <flux:text>Devis en attente</flux:text>
                <flux:heading size="xl">{{ Money::format($this->stats['pending'], $this->currency) }}</flux:heading>
            </flux:card>
            <flux:card>
                <flux:text>Devis gagnés</flux:text>
                <flux:heading size="xl">{{ Money::format($this->stats['won'], $this->currency) }}</flux:heading>
            </flux:card>
            <flux:card>
                <flux:text>Taux d'acceptation</flux:text>
                <flux:heading size="xl">{{ $this->stats['rate'] !== null ? $this->stats['rate'].' %' : 'N/A' }}</flux:heading>
            </flux:card>
        </div>

        <div class="grid gap-4 lg:grid-cols-2">
            <flux:card>
                <div class="mb-3 flex items-center justify-between">
                    <flux:heading size="lg">Projets récents</flux:heading>
                    <flux:link :href="route('projects.index')" wire:navigate>Tout voir</flux:link>
                </div>
                <div class="divide-y divide-zinc-200 dark:divide-zinc-700">
                    @foreach ($this->recentProjects as $project)
                        <a href="{{ route('projects.show', $project) }}" wire:navigate class="flex items-center justify-between gap-3 py-3 hover:opacity-80">
                            <div class="min-w-0">
                                <div class="truncate font-medium">{{ $project->name }}</div>
                                <div class="truncate text-sm text-zinc-500">{{ $project->client_name ?: 'Sans client' }}</div>
                            </div>
                            <flux:badge size="sm" :color="$project->status->color()">{{ $project->status->label() }}</flux:badge>
                        </a>
                    @endforeach
                </div>
            </flux:card>

            <flux:card>
                <div class="mb-3 flex items-center justify-between">
                    <flux:heading size="lg">Derniers devis</flux:heading>
                    <flux:link :href="route('quotes.index')" wire:navigate>Tout voir</flux:link>
                </div>
                @forelse ($this->recentQuotes as $quote)
                    <a href="{{ route('quotes.show', $quote) }}" wire:navigate class="flex items-center justify-between gap-3 border-b border-zinc-200 py-3 last:border-0 hover:opacity-80 dark:border-zinc-700">
                        <div class="min-w-0">
                            <div class="font-medium">{{ $quote->quote_number }}</div>
                            <div class="truncate text-sm text-zinc-500">{{ $quote->project->name }}</div>
                        </div>
                        <div class="text-end">
                            <div class="font-medium">{{ Money::format($quote->total, $quote->currency) }}</div>
                            <flux:badge size="sm" :color="$quote->status->color()">{{ $quote->status->label() }}</flux:badge>
                        </div>
                    </a>
                @empty
                    <flux:text>Aucun devis pour le moment. Ouvrez un projet et cliquez sur « Générer le devis ».</flux:text>
                @endforelse
            </flux:card>
        </div>
    @endif
</div>

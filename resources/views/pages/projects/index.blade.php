<?php

use App\Enums\ProjectStatus;
use App\Models\Project;
use App\Services\ProjectPricingService;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

new #[Title('Projets')] class extends Component {
    use WithPagination;

    #[Url]
    public string $search = '';

    #[Url]
    public string $status = '';

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function updatedStatus(): void
    {
        $this->resetPage();
    }

    #[Computed]
    public function projects()
    {
        return Project::query()
            ->where('user_id', Auth::id())
            ->when($this->search !== '', fn ($q) => $q->where(fn ($q) => $q
                ->where('name', 'like', "%{$this->search}%")
                ->orWhere('client_name', 'like', "%{$this->search}%")))
            ->when($this->status !== '', fn ($q) => $q->where('status', $this->status))
            ->with(['features', 'externalCosts', 'pricingAdjustments', 'pricingProfile'])
            ->latest()
            ->paginate(10);
    }

    public function targetPrice(Project $project): ?float
    {
        if ($project->features->isEmpty() || $project->pricingProfile === null) {
            return null;
        }

        return app(ProjectPricingService::class)->calculate($project)->targetPrice;
    }
}; ?>

@use('App\Support\Money')

<div class="mx-auto flex w-full max-w-6xl flex-col gap-6">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <flux:heading size="xl" level="1">Projets</flux:heading>
        <flux:button variant="primary" icon="plus" :href="route('projects.create')" wire:navigate>Nouveau projet</flux:button>
    </div>

    <div class="flex flex-wrap gap-3">
        <flux:input wire:model.live.debounce.300ms="search" icon="magnifying-glass" placeholder="Rechercher un projet ou un client" class="max-w-sm" />
        <flux:select wire:model.live="status" class="max-w-52">
            <flux:select.option value="">Tous les statuts</flux:select.option>
            @foreach (ProjectStatus::cases() as $case)
                <flux:select.option :value="$case->value">{{ $case->label() }}</flux:select.option>
            @endforeach
        </flux:select>
    </div>

    @if ($this->projects->isEmpty())
        <flux:card class="py-10 text-center">
            <flux:text>Aucun projet trouvé.</flux:text>
        </flux:card>
    @else
        <div class="grid gap-3">
            @foreach ($this->projects as $project)
                <a href="{{ route('projects.show', $project) }}" wire:navigate wire:key="p-{{ $project->id }}">
                    <flux:card class="flex flex-wrap items-center justify-between gap-4 hover:bg-zinc-50 dark:hover:bg-zinc-700/50">
                        <div class="min-w-0">
                            <div class="truncate text-base font-semibold">{{ $project->name }}</div>
                            <div class="truncate text-sm text-zinc-500">
                                {{ $project->client_name ?: 'Sans client' }} · {{ $project->features->count() }} fonctionnalité(s) · modifié {{ $project->updated_at->diffForHumans() }}
                            </div>
                        </div>
                        <div class="flex items-center gap-4">
                            @if (($price = $this->targetPrice($project)) !== null)
                                <div class="text-end">
                                    <div class="text-xs text-zinc-500">Prix cible</div>
                                    <div class="font-semibold">{{ Money::format($price, $project->currency) }}</div>
                                </div>
                            @endif
                            <flux:badge :color="$project->status->color()">{{ $project->status->label() }}</flux:badge>
                        </div>
                    </flux:card>
                </a>
            @endforeach
        </div>

        <flux:pagination :paginator="$this->projects" />
    @endif
</div>

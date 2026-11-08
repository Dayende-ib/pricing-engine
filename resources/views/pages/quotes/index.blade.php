<?php

use App\Enums\QuoteStatus;
use App\Models\Quote;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

new #[Title('Devis')] class extends Component {
    use WithPagination;

    #[Url]
    public string $status = '';

    public function updatedStatus(): void
    {
        $this->resetPage();
    }

    #[Computed]
    public function quotes()
    {
        return Quote::query()
            ->with('project')
            ->whereHas('project', fn ($q) => $q->where('user_id', Auth::id()))
            ->when($this->status !== '', fn ($q) => $q->where('status', $this->status))
            ->latest()
            ->paginate(10);
    }
}; ?>

@use('App\Support\Money')

<div class="mx-auto flex w-full max-w-6xl flex-col gap-6">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <flux:heading size="xl" level="1">Devis</flux:heading>
        <flux:select wire:model.live="status" class="max-w-52">
            <flux:select.option value="">Tous les statuts</flux:select.option>
            @foreach (QuoteStatus::cases() as $case)
                <flux:select.option :value="$case->value">{{ $case->label() }}</flux:select.option>
            @endforeach
        </flux:select>
    </div>

    @if ($this->quotes->isEmpty())
        <flux:card class="py-10 text-center">
            <flux:text>Aucun devis. Ouvrez un projet puis cliquez sur « Générer le devis ».</flux:text>
        </flux:card>
    @else
        <div class="grid gap-3">
            @foreach ($this->quotes as $quote)
                <a href="{{ route('quotes.show', $quote) }}" wire:navigate wire:key="q-{{ $quote->id }}">
                    <flux:card class="flex flex-wrap items-center justify-between gap-4 hover:bg-zinc-50 dark:hover:bg-zinc-700/50">
                        <div class="min-w-0">
                            <div class="font-semibold">{{ $quote->quote_number }}</div>
                            <div class="truncate text-sm text-zinc-500">{{ $quote->project->name }} · {{ $quote->created_at->translatedFormat('d F Y') }}</div>
                        </div>
                        <div class="flex items-center gap-4">
                            <span class="font-semibold">{{ Money::format($quote->total, $quote->currency) }}</span>
                            <flux:badge :color="$quote->status->color()">{{ $quote->status->label() }}</flux:badge>
                        </div>
                    </flux:card>
                </a>
            @endforeach
        </div>
        <flux:pagination :paginator="$this->quotes" />
    @endif
</div>

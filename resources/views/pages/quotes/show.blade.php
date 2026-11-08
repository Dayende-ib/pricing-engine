<?php

use App\Enums\ProjectStatus;
use App\Enums\QuoteStatus;
use App\Models\Quote;
use Flux\Flux;
use Illuminate\Support\Facades\Auth;
use Livewire\Component;

new class extends Component {
    public Quote $quote;

    public function mount(Quote $quote): void
    {
        abort_unless($quote->project->user_id === Auth::id(), 404);

        $this->quote = $quote->load('items', 'project');
    }

    public function markAs(string $status): void
    {
        $new = QuoteStatus::tryFrom($status);

        if ($new === null || $new === QuoteStatus::Draft) {
            return;
        }

        $this->quote->update([
            'status' => $new,
            'responded_at' => in_array($new, [QuoteStatus::Accepted, QuoteStatus::Rejected], true) ? now() : null,
        ]);

        $projectStatus = match ($new) {
            QuoteStatus::Accepted => ProjectStatus::Accepted,
            QuoteStatus::Rejected => ProjectStatus::Rejected,
            default => ProjectStatus::Quoted,
        };
        $this->quote->project->update(['status' => $projectStatus]);

        Flux::toast(variant: 'success', text: 'Statut mis à jour : '.$new->label().'.');
    }

    public function delete(): void
    {
        $project = $this->quote->project;
        $this->quote->delete();

        if ($project->quotes()->doesntExist()) {
            $project->update(['status' => ProjectStatus::Review]);
        }

        $this->redirectRoute('quotes.index', navigate: true);
    }
}; ?>

@use('App\Support\Money')

<div class="mx-auto flex w-full max-w-4xl flex-col gap-6">
    <div class="flex flex-wrap items-start justify-between gap-3">
        <div>
            <flux:button :href="route('quotes.index')" wire:navigate variant="subtle" size="sm" icon="arrow-left" class="-ms-2 mb-1">Devis</flux:button>
            <div class="flex flex-wrap items-center gap-3">
                <flux:heading size="xl" level="1">{{ $quote->quote_number }}</flux:heading>
                <flux:badge :color="$quote->status->color()">{{ $quote->status->label() }}</flux:badge>
            </div>
            <flux:text>
                <a href="{{ route('projects.show', $quote->project) }}" wire:navigate class="underline">{{ $quote->project->name }}</a>
                · niveau {{ strtolower($quote->tier->label()) }}
            </flux:text>
        </div>
        <div class="flex flex-wrap items-center gap-2">
            <flux:button icon="printer" :href="route('quotes.print', $quote)" target="_blank">Aperçu et PDF</flux:button>
            @if ($quote->status === QuoteStatus::Draft)
                <flux:button variant="primary" icon="paper-airplane" wire:click="markAs('sent')">Marquer comme envoyé</flux:button>
            @endif
            <flux:dropdown align="end">
                <flux:button icon="ellipsis-horizontal" />
                <flux:menu>
                    <flux:menu.item icon="check-circle" wire:click="markAs('accepted')">Marquer comme accepté</flux:menu.item>
                    <flux:menu.item icon="x-circle" wire:click="markAs('rejected')">Marquer comme refusé</flux:menu.item>
                    <flux:menu.item icon="clock" wire:click="markAs('expired')">Marquer comme expiré</flux:menu.item>
                    <flux:menu.separator />
                    <flux:menu.item icon="trash" variant="danger" wire:click="delete" wire:confirm="Supprimer ce devis ?">Supprimer</flux:menu.item>
                </flux:menu>
            </flux:dropdown>
        </div>
    </div>

    <flux:card class="flex flex-col gap-2">
        <flux:heading>Lien à envoyer au client</flux:heading>
        <flux:text>Le client peut consulter, accepter ou refuser le devis depuis ce lien, sans compte.</flux:text>
        <flux:input readonly copyable value="{{ route('quotes.share', $quote->share_token) }}" />
    </flux:card>

    <flux:card class="flex flex-col gap-3">
        <div class="divide-y divide-zinc-200 dark:divide-zinc-700">
            @foreach ($quote->items as $item)
                <div class="flex justify-between gap-4 py-2">
                    <span>{{ $item->description }}</span>
                    <span class="shrink-0 font-medium">{{ Money::format($item->total, $quote->currency) }}</span>
                </div>
            @endforeach
        </div>
        @if ($quote->discount > 0)
            <div class="flex justify-between text-zinc-500"><span>Remise</span><span>- {{ Money::format($quote->discount, $quote->currency) }}</span></div>
        @endif
        <div class="flex justify-between border-t border-zinc-300 pt-3 text-lg font-semibold dark:border-zinc-600">
            <span>Total</span><span>{{ Money::format($quote->total, $quote->currency) }}</span>
        </div>
        @if ($quote->valid_until)
            <flux:text size="sm">Valable jusqu'au {{ $quote->valid_until->translatedFormat('d F Y') }}</flux:text>
        @endif
    </flux:card>
</div>

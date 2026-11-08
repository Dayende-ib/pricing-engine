<?php

use App\Services\PricingProfileService;
use App\Support\Money;
use Flux\Flux;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Tarification')] class extends Component {
    public string $name = '';
    public string $currency = 'XOF';
    public string $hourly_rate = '';
    public string $minimum_margin = '';
    public string $target_margin = '';
    public string $premium_margin = '';
    public string $default_risk_reserve = '';
    public string $company_name = '';
    public string $company_details = '';
    public string $quote_validity_days = '30';
    public string $quote_terms = '';

    public function mount(): void
    {
        $profile = app(PricingProfileService::class)->defaultFor(Auth::user());

        $this->name = $profile->name;
        $this->currency = $profile->currency;
        $this->hourly_rate = (string) (float) $profile->hourly_rate;
        $this->minimum_margin = (string) round($profile->minimum_margin * 100, 1);
        $this->target_margin = (string) round($profile->target_margin * 100, 1);
        $this->premium_margin = (string) round($profile->premium_margin * 100, 1);
        $this->default_risk_reserve = (string) round($profile->default_risk_reserve * 100, 1);
        $this->company_name = (string) $profile->company_name;
        $this->company_details = (string) $profile->company_details;
        $this->quote_validity_days = (string) $profile->quote_validity_days;
        $this->quote_terms = (string) $profile->quote_terms;
    }

    public function save(): void
    {
        $data = $this->validate([
            'name' => ['required', 'string', 'max:100'],
            'currency' => ['required', 'in:'.implode(',', array_keys(Money::CURRENCIES))],
            'hourly_rate' => ['required', 'numeric', 'min:1'],
            'minimum_margin' => ['required', 'numeric', 'min:0', 'max:90'],
            'target_margin' => ['required', 'numeric', 'min:0', 'max:90', 'gte:minimum_margin'],
            'premium_margin' => ['required', 'numeric', 'min:0', 'max:90', 'gte:target_margin'],
            'default_risk_reserve' => ['required', 'numeric', 'min:0', 'max:100'],
            'company_name' => ['nullable', 'string', 'max:150'],
            'company_details' => ['nullable', 'string', 'max:500'],
            'quote_validity_days' => ['required', 'integer', 'min:1', 'max:365'],
            'quote_terms' => ['nullable', 'string', 'max:3000'],
        ], [
            'target_margin.gte' => 'La marge cible doit être supérieure ou égale à la marge minimum.',
            'premium_margin.gte' => 'La marge premium doit être supérieure ou égale à la marge cible.',
        ], [
            'hourly_rate' => 'taux horaire',
            'minimum_margin' => 'marge minimum',
            'target_margin' => 'marge cible',
            'premium_margin' => 'marge premium',
            'default_risk_reserve' => 'réserve de risque',
            'quote_validity_days' => 'validité du devis',
        ]);

        app(PricingProfileService::class)->defaultFor(Auth::user())->update([
            'name' => $data['name'],
            'currency' => $data['currency'],
            'hourly_rate' => $data['hourly_rate'],
            'minimum_margin' => $data['minimum_margin'] / 100,
            'target_margin' => $data['target_margin'] / 100,
            'premium_margin' => $data['premium_margin'] / 100,
            'default_risk_reserve' => $data['default_risk_reserve'] / 100,
            'company_name' => $data['company_name'] ?: null,
            'company_details' => $data['company_details'] ?: null,
            'quote_validity_days' => $data['quote_validity_days'],
            'quote_terms' => $data['quote_terms'] ?: null,
        ]);

        Flux::toast(variant: 'success', text: 'Paramètres de tarification enregistrés.');
    }
}; ?>

<section class="w-full">
    @include('partials.settings-heading')

    <flux:heading level="2" class="sr-only">Tarification</flux:heading>

    <x-pages::settings.layout heading="Tarification et société" subheading="Ces valeurs servent de base à tous vos nouveaux projets.">
        <form wire:submit="save" class="my-6 flex w-full flex-col gap-6">
            <flux:input wire:model="name" label="Nom du profil" />

            <div class="grid gap-4 sm:grid-cols-2">
                <flux:select wire:model="currency" label="Devise">
                    @foreach (Money::CURRENCIES as $code => $label)
                        <flux:select.option :value="$code">{{ $label }}</flux:select.option>
                    @endforeach
                </flux:select>
                <flux:input wire:model="hourly_rate" type="number" min="1" step="any" label="Taux horaire" description="Ce que vous facturez pour une heure de travail." />
            </div>

            <div>
                <flux:heading size="sm">Marges (en % du prix de vente)</flux:heading>
                <div class="mt-2 grid gap-4 sm:grid-cols-3">
                    <flux:input wire:model="minimum_margin" type="number" step="any" label="Plancher" />
                    <flux:input wire:model="target_margin" type="number" step="any" label="Cible" />
                    <flux:input wire:model="premium_margin" type="number" step="any" label="Premium" />
                </div>
            </div>

            <flux:input wire:model="default_risk_reserve" type="number" step="any" label="Réserve de risque (%)" description="Pourcentage du coût de développement mis de côté pour les imprévus." />

            <flux:separator />

            <flux:input wire:model="company_name" label="Nom affiché sur les devis" />
            <flux:textarea wire:model="company_details" rows="3" label="Coordonnées" placeholder="Adresse, téléphone, email, numéro d'entreprise" />
            <flux:input wire:model="quote_validity_days" type="number" min="1" label="Validité des devis (jours)" />
            <flux:textarea wire:model="quote_terms" rows="4" label="Conditions par défaut" placeholder="Ex : Acompte de 40 % à la commande, solde à la livraison." />

            <div>
                <flux:button type="submit" variant="primary">Enregistrer</flux:button>
            </div>
        </form>
    </x-pages::settings.layout>
</section>

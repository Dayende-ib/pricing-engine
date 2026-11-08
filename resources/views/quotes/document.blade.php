@use('App\Support\Money')
@use('App\Enums\QuoteStatus')
@php
    $project = $quote->project;
    $profile = $project->pricingProfile;
    $currency = $quote->currency;
    $issuer = $profile?->company_name ?: config('app.name');
    $canRespond = $shared && in_array($quote->status, [QuoteStatus::Draft, QuoteStatus::Sent, QuoteStatus::Viewed], true);
@endphp
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Devis {{ $quote->quote_number }}</title>
    <style>
        :root { --ink:#18181b; --muted:#71717a; --line:#e4e4e7; --accent:#4f46e5; --soft:#f4f4f5; }
        * { box-sizing: border-box; }
        body { margin:0; background:var(--soft); color:var(--ink); font:15px/1.5 ui-sans-serif,system-ui,-apple-system,"Segoe UI",Roboto,sans-serif; }
        .bar { max-width:860px; margin:16px auto 0; padding:0 16px; display:flex; gap:8px; justify-content:flex-end; flex-wrap:wrap; }
        .btn { border:1px solid var(--line); background:#fff; color:var(--ink); padding:8px 14px; border-radius:8px; font:inherit; font-weight:600; cursor:pointer; text-decoration:none; }
        .btn.primary { background:var(--accent); border-color:var(--accent); color:#fff; }
        .btn.danger { color:#b91c1c; }
        .sheet { max-width:860px; margin:16px auto 40px; background:#fff; border:1px solid var(--line); border-radius:12px; padding:48px; }
        header { display:flex; justify-content:space-between; gap:24px; flex-wrap:wrap; border-bottom:2px solid var(--ink); padding-bottom:20px; }
        h1 { margin:0; font-size:28px; letter-spacing:-.02em; }
        h2 { font-size:13px; text-transform:uppercase; letter-spacing:.06em; color:var(--muted); margin:0 0 6px; }
        .muted { color:var(--muted); }
        .pre { white-space:pre-line; }
        .grid { display:grid; grid-template-columns:1fr 1fr; gap:24px; margin:24px 0; }
        table { width:100%; border-collapse:collapse; margin-top:8px; }
        th { text-align:left; font-size:12px; text-transform:uppercase; letter-spacing:.05em; color:var(--muted); border-bottom:1px solid var(--line); padding:8px 0; }
        td { padding:10px 0; border-bottom:1px solid var(--line); vertical-align:top; }
        .num { text-align:right; white-space:nowrap; }
        .totals { margin-left:auto; width:320px; max-width:100%; margin-top:16px; }
        .totals div { display:flex; justify-content:space-between; padding:6px 0; }
        .totals .grand { border-top:2px solid var(--ink); margin-top:6px; padding-top:12px; font-size:20px; font-weight:700; }
        .badge { display:inline-block; padding:2px 10px; border-radius:999px; background:var(--soft); font-size:13px; font-weight:600; }
        .notice { background:#ecfdf5; border:1px solid #a7f3d0; color:#065f46; padding:12px 16px; border-radius:8px; margin-bottom:16px; }
        .notice.bad { background:#fef2f2; border-color:#fecaca; color:#991b1b; }
        footer { margin-top:32px; font-size:13px; }
        @media (max-width:640px) { .sheet { padding:24px; } .grid { grid-template-columns:1fr; } }
        @media print { body { background:#fff; } .bar, .notice { display:none; } .sheet { border:0; margin:0; padding:0; max-width:none; } }
    </style>
</head>
<body>
    <div class="bar">
        @if ($canRespond)
            <form method="POST" action="{{ route('quotes.decline', $quote->share_token) }}" onsubmit="return confirm('Refuser ce devis ?')">@csrf<button class="btn danger">Refuser</button></form>
            <form method="POST" action="{{ route('quotes.accept', $quote->share_token) }}">@csrf<button class="btn primary">Accepter le devis</button></form>
        @endif
        <button class="btn" onclick="window.print()">Imprimer / PDF</button>
    </div>

    <main class="sheet">
        @if ($shared && $quote->status === QuoteStatus::Accepted)
            <div class="notice">Ce devis a été accepté. Merci pour votre confiance.</div>
        @elseif ($shared && $quote->status === QuoteStatus::Rejected)
            <div class="notice bad">Ce devis a été refusé.</div>
        @endif

        <header>
            <div>
                <h1>Devis {{ $quote->quote_number }}</h1>
                <div class="muted">Émis le {{ $quote->created_at->translatedFormat('d F Y') }}
                    @if ($quote->valid_until) · valable jusqu'au {{ $quote->valid_until->translatedFormat('d F Y') }} @endif
                </div>
            </div>
            <div style="text-align:right">
                <strong>{{ $issuer }}</strong>
                @if ($profile?->company_details)
                    <div class="muted pre">{{ $profile->company_details }}</div>
                @endif
            </div>
        </header>

        <section class="grid">
            <div>
                <h2>Client</h2>
                <strong>{{ $project->client_name ?: 'Client' }}</strong>
                @if ($project->client_email)<div class="muted">{{ $project->client_email }}</div>@endif
            </div>
            <div>
                <h2>Projet</h2>
                <strong>{{ $project->name }}</strong>
                @if ($project->deadline)<div class="muted">Échéance souhaitée : {{ $project->deadline->translatedFormat('d F Y') }}</div>@endif
            </div>
        </section>

        <table>
            <thead><tr><th>Prestation</th><th class="num">Montant</th></tr></thead>
            <tbody>
                @foreach ($quote->items as $item)
                    <tr><td>{{ $item->description }}</td><td class="num">{{ Money::format($item->total, $currency) }}</td></tr>
                @endforeach
            </tbody>
        </table>

        <div class="totals">
            @if ($quote->discount > 0)
                <div><span>Sous-total</span><span>{{ Money::format($quote->subtotal + $quote->external_costs_total, $currency) }}</span></div>
                <div><span>Remise</span><span>- {{ Money::format($quote->discount, $currency) }}</span></div>
            @endif
            <div class="grand"><span>Total</span><span>{{ Money::format($quote->total, $currency) }}</span></div>
        </div>

        @if ($quote->notes)
            <footer>
                <h2>Conditions</h2>
                <div class="pre">{{ $quote->notes }}</div>
            </footer>
        @endif
    </main>
</body>
</html>

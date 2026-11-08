<?php

namespace App\Http\Controllers;

use App\Enums\ProjectStatus;
use App\Enums\QuoteStatus;
use App\Models\Quote;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class QuoteDocumentController extends Controller
{
    public function print(Request $request, Quote $quote): View
    {
        abort_unless($quote->project->user_id === $request->user()->id, 404);

        return $this->document($quote, shared: false);
    }

    public function share(string $token): View
    {
        $quote = $this->findByToken($token);

        if ($quote->status === QuoteStatus::Sent) {
            $quote->update(['status' => QuoteStatus::Viewed]);
        }

        return $this->document($quote, shared: true);
    }

    public function accept(string $token): RedirectResponse
    {
        return $this->respond($token, QuoteStatus::Accepted, ProjectStatus::Accepted);
    }

    public function decline(string $token): RedirectResponse
    {
        return $this->respond($token, QuoteStatus::Rejected, ProjectStatus::Rejected);
    }

    private function respond(string $token, QuoteStatus $status, ProjectStatus $projectStatus): RedirectResponse
    {
        $quote = $this->findByToken($token);

        if (in_array($quote->status, [QuoteStatus::Draft, QuoteStatus::Sent, QuoteStatus::Viewed], true)) {
            $quote->update(['status' => $status, 'responded_at' => now()]);
            $quote->project->update(['status' => $projectStatus]);
        }

        return redirect()->route('quotes.share', $token);
    }

    private function findByToken(string $token): Quote
    {
        return Quote::query()->with(['items', 'project.pricingProfile'])->where('share_token', $token)->firstOrFail();
    }

    private function document(Quote $quote, bool $shared): View
    {
        $quote->loadMissing(['items', 'project.pricingProfile']);

        return view('quotes.document', ['quote' => $quote, 'shared' => $shared]);
    }
}

<?php

use App\Http\Controllers\QuoteDocumentController;
use Illuminate\Support\Facades\Route;

Route::view('/', 'welcome')->name('home');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::livewire('dashboard', 'pages::dashboard')->name('dashboard');

    Route::livewire('projects', 'pages::projects.index')->name('projects.index');
    Route::livewire('projects/create', 'pages::projects.create')->name('projects.create');
    Route::livewire('projects/{project}', 'pages::projects.show')->name('projects.show');

    Route::livewire('quotes', 'pages::quotes.index')->name('quotes.index');
    Route::livewire('quotes/{quote}', 'pages::quotes.show')->name('quotes.show');
    Route::get('quotes/{quote}/document', [QuoteDocumentController::class, 'print'])->name('quotes.print');
});

// Page publique de consultation d'un devis par le client (lien secret).
Route::get('d/{token}', [QuoteDocumentController::class, 'share'])->name('quotes.share');
Route::post('d/{token}/accepter', [QuoteDocumentController::class, 'accept'])->name('quotes.accept');
Route::post('d/{token}/refuser', [QuoteDocumentController::class, 'decline'])->name('quotes.decline');

require __DIR__.'/settings.php';

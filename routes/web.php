<?php

use App\Http\Controllers\DashboardController;
use App\Livewire\Groups\Members;
use App\Livewire\Groups\Overview;
use Illuminate\Support\Facades\Route;

Route::view('/', 'welcome')->name('home');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('dashboard', DashboardController::class)->name('dashboard');
    Route::livewire('groups/{group}/members', Members::class)->name('groups.members');
    Route::livewire('groups/{group}', Overview::class)->name('groups.show');
});

require __DIR__.'/settings.php';

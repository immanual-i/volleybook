<?php

use App\Http\Controllers\DashboardController;
use App\Livewire\Bookings\ManageBookings;
use App\Livewire\Bookings\MyBookings;
use App\Livewire\Groups\Members;
use App\Livewire\Groups\Overview;
use App\Livewire\Sessions\SessionEditor;
use App\Livewire\Sessions\SessionIndex;
use App\Livewire\Sessions\SessionShow;
use Illuminate\Support\Facades\Route;

Route::view('/', 'welcome')->name('home');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('dashboard', DashboardController::class)->name('dashboard');
    Route::livewire('my-bookings', MyBookings::class)->name('bookings.mine');
    Route::livewire('manage/sessions/{session}/bookings', ManageBookings::class)->name('manage.sessions.bookings');
    Route::livewire('sessions', SessionIndex::class)->name('sessions.index');
    Route::livewire('sessions/{session}', SessionShow::class)->name('sessions.show');
    Route::livewire('manage/sessions', SessionIndex::class)->defaults('management', true)->name('manage.sessions.index');
    Route::livewire('manage/sessions/create', SessionEditor::class)->name('manage.sessions.create');
    Route::livewire('manage/sessions/{session}/edit', SessionEditor::class)->name('manage.sessions.edit');
    Route::livewire('groups/{group}/members', Members::class)->name('groups.members');
    Route::livewire('groups/{group}', Overview::class)->name('groups.show');
});

require __DIR__.'/settings.php';

<?php

use App\Http\Controllers\FacturacionController;
use App\Http\Controllers\ProfileController;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return view('welcome');
});

Route::get('/dashboard', function () {
    return view('dashboard');
})->middleware(['auth', 'verified'])->name('dashboard');

Route::middleware('auth')->group(function () {
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');
});
Route::get('/facturacion',[FacturacionController::class,'prueba'])->name('facturacion.prueba');
Route::get('/xml',[FacturacionController::class,'xml'])->name('facturacion.xml');
Route::get('/pdf',[FacturacionController::class,'pdf'])->name('facturacion.pdf');

Route::get('prueba');
require __DIR__.'/auth.php';

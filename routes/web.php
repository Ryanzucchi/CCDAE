<?php

use App\Http\Controllers\Api\DistritosGeojsonController;
use App\Http\Controllers\Api\InfraestruturaGeojsonController;
use App\Http\Controllers\Api\InfrastructureBuildingsController;
use App\Http\Controllers\Api\Iptu\BuildingController as IptuBuildingController;
use App\Http\Controllers\Api\Iptu\BuildingLibraryController as IptuBuildingLibraryController;
use App\Http\Controllers\Api\Iptu\BuildingModelController as IptuBuildingModelController;
use App\Http\Controllers\Api\TrafficTimelineController;
use App\Http\Controllers\EnergiaController;
use App\Http\Controllers\InternetController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\TransitoController;
use App\Models\Distrito;
use App\Models\User;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return view('welcome');
});

Route::get('/api/distritos/geojson', DistritosGeojsonController::class)->name('api.distritos.geojson');

Route::get('/export-distritos-temp', function () {
    return response()->json(Distrito::all());
});

Route::get('/dashboard', function () {
    return view('dashboard');
})->middleware(['auth', 'verified'])->name('dashboard');

Route::middleware('auth')->group(function () {
    Route::get('/api/transito/intensidade', [TransitoController::class, 'intensity'])->name('api.transito.intensidade');
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');
});

require __DIR__.'/auth.php';

Route::get('/api/infraestrutura/geojson', InfraestruturaGeojsonController::class)->name('api.infraestrutura.geojson');
Route::get('/api/infrastructure-map/buildings', InfrastructureBuildingsController::class)->name('api.infrastructure-map.buildings');
Route::get('/api/transito/timeline', TrafficTimelineController::class)->name('api.transito.timeline');
Route::middleware('auth')->get('/api/energia/analiticos', [EnergiaController::class, 'analytics'])->name('api.energia.analiticos');
Route::middleware('auth')->get('/api/internet/analiticos', [InternetController::class, 'analytics'])->name('api.internet.analiticos');

Route::middleware('auth')->prefix('api/iptu')->name('api.iptu.')->group(function (): void {
    Route::get('/buildings', [IptuBuildingController::class, 'index'])->name('buildings.index');
    Route::get('/buildings/geojson', [IptuBuildingController::class, 'geojson'])->name('buildings.geojson');
    Route::post('/buildings/calibrate-offset', [IptuBuildingController::class, 'calibrateOffset'])->name('buildings.calibrate-offset');
    Route::get('/buildings/{id}', [IptuBuildingController::class, 'show'])->name('buildings.show');
    Route::patch('/buildings/{id}', [IptuBuildingController::class, 'update'])->name('buildings.update');
    Route::post('/buildings/{id}/reconstruct', [IptuBuildingController::class, 'reconstruct'])->name('buildings.reconstruct');
    Route::get('/models/{buildingModel}/lod/{lod}', [IptuBuildingModelController::class, 'download'])->name('models.download');
    Route::get('/library/catalog', [IptuBuildingLibraryController::class, 'catalog'])->name('library.catalog');
    Route::get('/library/models/{modelId}', [IptuBuildingLibraryController::class, 'download'])->name('library.download');
});

Route::get('/test-login', function () {
    $u = User::where('email', 'ryan@admin.com')->first();
    $attempt = Auth::attempt(['email' => 'ryan@admin.com', 'password' => '12345678']);

    return response()->json([
        'user' => $u,
        'attempt' => $attempt,
        'db_host' => env('DB_HOST'),
        'hash_check' => $u ? Hash::check('12345678', $u->password) : false,
    ]);
});

Route::middleware('auth')->get('/ia/geocollector-districts', [\App\Http\Controllers\Api\GeoCollectorProxyController::class, 'listDistricts'])
    ->name('ia.geocollector.districts');

Route::middleware('auth')->post('/ia/geocollector-districts/{distritoId}/generate-route', [\App\Http\Controllers\Api\GeoCollectorProxyController::class, 'generateDistrictRoadRoute'])
    ->name('ia.geocollector.districts.generate');

Route::middleware('auth')->any('/ia/geocollector-api/{path?}', [\App\Http\Controllers\Api\GeoCollectorProxyController::class, 'proxy'])
    ->where('path', '.*')
    ->name('ia.geocollector.proxy');

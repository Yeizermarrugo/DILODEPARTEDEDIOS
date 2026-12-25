<?php

use App\Http\Controllers\ContactController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DevocionalAdminController;
use App\Http\Controllers\DevocionalAudioFolderController;
use App\Http\Controllers\DevocionalController;
use App\Http\Controllers\DevocionalViewController;
use App\Http\Controllers\ShortUrlController;
use App\Http\Controllers\EnsenanzaController;
use App\Http\Controllers\PdfUploadController;
use App\Http\Controllers\ImageUploadController;
use App\Http\Controllers\PaymentController;
use App\Http\Controllers\PostController;
use App\Http\Controllers\StorageCleanupController;
use App\Http\Controllers\TTSController;
use App\Http\Controllers\YouTubeController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

Route::get('/', function () {
    return Inertia::render('welcome');
})->name('home');

Route::middleware(['auth', 'verified', 'admin'])->group(function () {
    Route::get('dashboard', DashboardController::class)->name('dashboard');
});


Route::middleware(['auth', 'verified', 'admin'])->group(function () {
    // Agregar
    Route::get('devocionalesAgregar', function () {
        return Inertia::render('DevocionalesForm', [
            'mode'        => 'create',
            'tinymce_key' => config('services.tinymce.key'),
        ]);
    })->name('devocionales.create');

    // Editar
    Route::get('/devocionales-editar/{id}', function (string $id) {
        return Inertia::render('DevocionalesForm', [
            'mode'        => 'edit',
            'id'          => $id,
            'tinymce_key' => config('services.tinymce.key'),
        ]);
    })->name('devocionales.editPage');
});


// -----Inicio-----

Route::get('/youtube/latest', [YouTubeController::class, 'latestVideos']);

// ----------

Route::get('/about', function () {
    return Inertia::render('About');
});

Route::get('/devocionales', function () {
    return Inertia::render('Devocionals');
});
Route::get('/devocionals-latest', [DevocionalController::class, 'latest']);
Route::post('/devocionalesadd', [DevocionalAdminController::class, 'store'])->middleware(['auth', 'verified', 'admin']);
Route::post('/upload-image', [ImageUploadController::class, 'store'])->middleware(['auth', 'verified', 'admin']);
Route::get('/devocionales-search', [DevocionalController::class, 'index'])->middleware('throttle:60,1,search');
Route::get('/devocionales-searchCategories', [DevocionalController::class, 'searchCategories']);
Route::get('/devocionales/categoria/{categoria}', [DevocionalController::class, 'porCategoria']);
Route::get('/devocional/{id}', [DevocionalController::class, 'details'])->name('devocional.details');
Route::get('/estudio-biblico/{id}', [DevocionalController::class, 'details'])->name('estudio-biblico.details');

Route::get('/podcast', function () {
    return Inertia::render('Podcast');
});


Route::get('/estudios', function () {
    return Inertia::render('Estudios');
});
Route::get('/estudiosbiblicos', [DevocionalController::class, 'estudios']);

// Redirecciones de /ensenanzas → /series (301 permanente)
Route::redirect('/ensenanzas', '/series', 301);
Route::get('/ensenanzas/{id}', function (string $id) {
    return redirect("/series/{$id}", 301);
});
Route::get('/ensenanzas-search', function (Request $request) {
    return redirect('/series-search?' . $request->getQueryString(), 301);
});

Route::get('/series', function () {
    return Inertia::render('Enseñanzas');
});

Route::get('/series-search', [EnsenanzaController::class, 'index']);
Route::get('/series/{id}', [EnsenanzaController::class, 'details'])
    ->name('ensenanza.details');


Route::middleware(['auth', 'verified', 'admin'])->group(function () {
    Route::get('/api/series', [EnsenanzaController::class, 'listSimple']);
    Route::post('/api/series', [EnsenanzaController::class, 'store']);
    Route::put('/api/series/{id}', [EnsenanzaController::class, 'update']);
});


Route::post('/upload-pdf', [PdfUploadController::class, 'store'])->middleware(['auth', 'verified', 'admin'])->name('upload.pdf');


Route::middleware(['auth', 'verified', 'admin'])->group(function () {
    Route::get('postImage', function () {
        return Inertia::render('PostImage');
    })->name('PostImage');

    Route::get('/storage-cleanup', [StorageCleanupController::class, 'index'])->name('storage.cleanup');
    Route::get('/storage-cleanup/orphaned', [StorageCleanupController::class, 'orphaned'])->name('storage.orphaned');
    Route::delete('/storage-cleanup', [StorageCleanupController::class, 'destroy'])->name('storage.destroy');

    Route::get('/devocionales-audio-folders', [DevocionalAudioFolderController::class, 'index'])->name('audio-folders.index');
    Route::post('/devocionales-audio-folders/generate', [DevocionalAudioFolderController::class, 'generate'])->name('audio-folders.generate');
    Route::post('/devocionales-audio-folders/move', [DevocionalAudioFolderController::class, 'move'])->name('audio-folders.move');
    Route::get('/devocionales-audio-folders/{month}', [DevocionalAudioFolderController::class, 'show'])->whereNumber('month')->name('audio-folders.show');
    Route::get('/devocionales-audio-folders/{month}/zip', [DevocionalAudioFolderController::class, 'downloadZip'])->whereNumber('month')->name('audio-folders.zip');
    Route::get('/devocionales-audio-folders-audio/{id}', [DevocionalAudioFolderController::class, 'downloadAudio'])->name('audio-folders.audio');
    Route::get('/devocionales-audio-folders-audio/{id}/url', [DevocionalAudioFolderController::class, 'audioUrl'])->name('audio-folders.audio-url');
});

Route::post('/upload-post-image', [ImageUploadController::class, 'post'])->middleware(['auth', 'verified', 'admin']);
Route::get('/post-images', [PostController::class, 'index']);
Route::delete('/post-image/{id}', [PostController::class, 'delete'])->middleware(['auth', 'verified', 'admin']);

Route::post('/api/tts', [TTSController::class, 'voiceRss'])->middleware('throttle:60,1,tts');
Route::get('/api/tts/voices', [TTSController::class, 'voices']);


Route::get('/recursos', function () {
    return Inertia::render('Libreria');
});


Route::get('/obras', function () {
    return Inertia::render('Obras');
});

Route::get('/contacto', function () {
    return Inertia::render('Contacto');
});

//Editar o eliminar devocionales

Route::middleware(['auth', 'verified', 'admin'])->group(function () {
    Route::get('/devocionales-edit', [DevocionalAdminController::class, 'adminIndex']);
    Route::get('/devocionales/{id}', [DevocionalAdminController::class, 'showJson'])->name('devocionales.showJson');
    Route::put('/devocionales/{id}', [DevocionalAdminController::class, 'update'])->name('devocionales.update');
    Route::patch('/devocionales/{id}/hidden', [DevocionalAdminController::class, 'toggleHidden'])->name('devocionales.toggleHidden');
    Route::patch('/contact-messages/{id}/read',    [ContactController::class, 'markRead']);
    Route::patch('/contact-messages/{id}/archive', [ContactController::class, 'archive']);
});

// Trackviews
Route::post('/devocionales/{id}/view', [DevocionalViewController::class, 'trackView'])
    ->middleware('throttle:20,1,view');
Route::post('/privacy/accept', [DevocionalViewController::class, 'acceptPrivacy'])->middleware('throttle:10,1,privacy');

Route::get('/content-usage', function () {
    return Inertia::render('PaginaLegal');
});

Route::post('/recaudo/confirmacion', [PaymentController::class, 'confirmation'])->name('epayco.confirmation');
Route::get('/donacion-by-params', [PaymentController::class, 'receipt'])->middleware('throttle:30,1,receipt');

Route::get('/gracias', function () {
    return inertia('ThanksPage');
})->name('payment.thanks');

require __DIR__ . '/settings.php';
require __DIR__ . '/auth.php';

Route::get('/sitemap.xml', [\App\Http\Controllers\SitemapController::class, 'index']);

// Short URL redirect — debe ir al final para no interceptar rutas reales
Route::get('/{code}', [ShortUrlController::class, 'redirect'])
    ->where('code', '[A-Za-z0-9]{8}')
    ->name('short-url.redirect');

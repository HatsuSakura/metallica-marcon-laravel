<?php

use App\Http\Controllers\Api\V1\CerCodeController;
use App\Http\Controllers\Api\V1\JourneyController;
use App\Http\Controllers\Api\V1\OrderController;
use App\Http\Controllers\Api\V1\OrderIntakeController;
use App\Http\Controllers\Api\V1\ReferenceController;
use App\Http\Middleware\AgentWriteRequest;
use App\Http\Middleware\AuthenticateAgent;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->name('agent-api.')->middleware(['auth:sanctum', 'throttle:agent-api'])->group(function () {
    Route::get('cer-codes', [CerCodeController::class, 'index'])->middleware(AuthenticateAgent::class.':cer-codes:read')->name('cer-codes.index');
    Route::get('cer-codes/{cerCode}', [CerCodeController::class, 'show'])->whereNumber('cerCode')->middleware(AuthenticateAgent::class.':cer-codes:read')->name('cer-codes.show');
    Route::get('references/{resource}', [ReferenceController::class, 'index'])->middleware(AuthenticateAgent::class.':reference:read')->name('references.index');
    foreach (['orders' => OrderController::class, 'journeys' => JourneyController::class] as $resource => $controller) {
        $model = $resource === 'orders' ? 'order' : 'journey';
        Route::get($resource, [$controller, 'index'])->middleware(AuthenticateAgent::class.":{$resource}:read")->name($resource.'.index');
        Route::get($resource.'/{'.$model.'}', [$controller, 'show'])->middleware(AuthenticateAgent::class.":{$resource}:read")->name($resource.'.show');
    }
    Route::get('orders/{order}/items', [OrderController::class, 'items'])->middleware(AuthenticateAgent::class.':orders:read')->name('items.index');
    Route::get('orders/{order}/items/{item}', [OrderController::class, 'showItem'])->whereNumber('item')->middleware(AuthenticateAgent::class.':orders:read')->name('items.show');
});

Route::prefix('v1')->name('agent-api.')->middleware(['auth:sanctum', 'throttle:agent-api'])->group(function () {
    $controller = OrderIntakeController::class;
    Route::get('order-drafts', [$controller, 'drafts'])->middleware(AuthenticateAgent::class.':drafts:read')->name('drafts.index');
    Route::get('order-drafts/{draft}', [$controller, 'draft'])->whereNumber('draft')->middleware(AuthenticateAgent::class.':drafts:read')->name('drafts.show');
    Route::post('order-drafts', [$controller, 'storeDraft'])->middleware([AuthenticateAgent::class.':drafts:write', AgentWriteRequest::class])->name('drafts.store');
    Route::patch('order-drafts/{draft}', [$controller, 'patchDraft'])->whereNumber('draft')->middleware([AuthenticateAgent::class.':drafts:write', AgentWriteRequest::class])->name('drafts.update');
    Route::get('order-intake/submissions', [$controller, 'submissions'])->middleware(AuthenticateAgent::class.':submissions:read')->name('submissions.index');
    Route::get('order-intake/submissions/{submission}', [$controller, 'submission'])->whereNumber('submission')->middleware(AuthenticateAgent::class.':submissions:read')->name('submissions.show');
    Route::post('order-intake/submissions', [$controller, 'storeSubmission'])->middleware([AuthenticateAgent::class.':submissions:create', AgentWriteRequest::class])->name('submissions.store');
});

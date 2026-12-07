<?php

declare(strict_types=1);

use App\Http\Controllers\Webhooks\ReceiveWhatsappWebhookController;
use App\Http\Controllers\Webhooks\VerifyWhatsappWebhookController;
use Illuminate\Support\Facades\Route;

/*
| Calls from other services to us. No session, no CSRF and no account: each proves itself with
| its own signature, in its Form Request.
*/
Route::get('webhooks/whatsapp', VerifyWhatsappWebhookController::class)->name('webhooks.whatsapp.verify');
Route::post('webhooks/whatsapp', ReceiveWhatsappWebhookController::class)->name('webhooks.whatsapp.receive');

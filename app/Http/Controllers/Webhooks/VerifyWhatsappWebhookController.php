<?php

declare(strict_types=1);

namespace App\Http\Controllers\Webhooks;

use App\Http\Controllers\Controller;
use App\Http\Requests\Webhooks\VerifyWhatsappWebhookRequest;
use Illuminate\Http\Response;

/**
 * `GET /webhooks/whatsapp`: answers Meta's challenge when it brings our verify token.
 */
final class VerifyWhatsappWebhookController extends Controller
{
    public function __invoke(VerifyWhatsappWebhookRequest $request): Response
    {
        return response($request->challenge())->header('Content-Type', 'text/plain');
    }
}

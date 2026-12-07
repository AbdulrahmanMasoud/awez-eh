<?php

declare(strict_types=1);

namespace App\Http\Controllers\Webhooks;

use App\Domains\Identity\Actions\StoreWhatsappMessages;
use App\Http\Controllers\Controller;
use App\Http\Requests\Webhooks\ReceiveWhatsappWebhookRequest;
use Illuminate\Http\Response;

/**
 * `POST /webhooks/whatsapp`: a signed delivery is stored, queued and answered with 200 at once.
 * It is read by a job, never here, and nothing is sent from the request.
 */
final class ReceiveWhatsappWebhookController extends Controller
{
    public function __invoke(ReceiveWhatsappWebhookRequest $request, StoreWhatsappMessages $storeWhatsappMessages): Response
    {
        $storeWhatsappMessages->handle($request->received());

        return response()->noContent(Response::HTTP_OK);
    }
}

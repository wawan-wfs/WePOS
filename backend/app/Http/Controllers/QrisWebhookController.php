<?php

namespace App\Http\Controllers;

use App\Services\QrisGatewayService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class QrisWebhookController extends Controller
{
    public function __construct(private readonly QrisGatewayService $qris)
    {
    }

    public function handle(Request $request, string $provider): JsonResponse
    {
        if (!in_array($provider, ['manual', 'midtrans', 'xendit', 'duitku'], true)) {
            return response()->json(['message' => 'Provider QRIS tidak dikenal.'], 404);
        }

        $rawBody = (string) $request->getContent();
        $payload = json_decode($rawBody, true);
        if (!is_array($payload)) {
            $payload = $request->all();
        }

        $signature = $request->header('X-WePOS-Signature')
            ?? $request->header('X-Callback-Token')
            ?? $request->header('X-Signature');

        $result = $this->qris->handleWebhook($provider, $payload, $rawBody, $signature);

        return response()->json([
            'success' => $result['ok'],
            'message' => $result['message'],
            ...(isset($result['data']) ? ['data' => $result['data']] : []),
        ], $result['status_code']);
    }
}

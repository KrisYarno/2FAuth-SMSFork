<?php

namespace App\Http\Controllers;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Http;

class SmsInboxController extends Controller
{
    public function __invoke(): JsonResponse
    {
        $key = config('services.tardigrada.key');
        $rental = config('services.tardigrada.rental');
        abort_unless(filled($key) && filled($rental), 404);
        $headers = ['Cache-Control' => 'private, no-store'];
        $unavailable = fn () => response()->json(['message' => 'SMS inbox temporarily unavailable.'], 503, $headers);

        try {
            $response = Http::acceptJson()->withToken($key)->withoutRedirecting()
                ->timeout(6)->get('https://personal.tardigrada.io/api/v1/messages', ['rental_id' => $rental]);
        } catch (ConnectionException) {
            return $unavailable();
        }

        if (! $response->successful() || $response->json('rental_id') !== $rental || ! is_array($response->json('messages'))) {
            return $unavailable();
        }

        $messages = [];
        foreach ($response->json('messages') as $item) {
            if (! is_string($item['id'] ?? null) || ! is_string($item['body'] ?? null) || ! is_string($item['received_at'] ?? null)) {
                return $unavailable();
            }
            $messages[] = [
                'id' => $item['id'],
                'sender' => $item['sender_display'] ?? $item['sender'] ?? 'Sender unavailable',
                'received_at' => $item['received_at'],
                'body' => $item['body'],
            ];
        }

        usort($messages, fn ($a, $b) => strtotime($b['received_at']) <=> strtotime($a['received_at']));

        return response()->json(['messages' => $messages], 200, $headers);
    }
}

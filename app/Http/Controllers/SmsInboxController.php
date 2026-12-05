<?php

namespace App\Http\Controllers;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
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
        $received = [];
        foreach ($response->json('messages') as $item) {
            if (! is_string($item['id'] ?? null) || ! is_string($item['body'] ?? null) || ! is_string($item['received_at'] ?? null)) {
                return $unavailable();
            }
            try {
                $received[$item['id']] = new \DateTimeImmutable($item['received_at']);
            } catch (\DateMalformedStringException) {
                return $unavailable();
            }
            $messages[] = [
                'id' => $item['id'],
                'sender' => $item['sender_display'] ?? $item['sender'] ?? 'Sender unavailable',
                'received_at' => $item['received_at'],
                'body' => $item['body'],
            ];
        }

        $dismissed = [];
        foreach (array_chunk(array_column($messages, 'id'), 400) as $ids) {
            $matches = DB::table('sms_inbox_dismissals')->where('rental_id', $rental)
                ->whereIn('message_id', $ids)->pluck('message_id')->all();
            $dismissed += array_fill_keys($matches, true);
        }
        $messages = array_filter($messages, fn ($message) => ! isset($dismissed[$message['id']]));

        usort($messages, fn ($a, $b) => ($received[$b['id']] <=> $received[$a['id']]) ?: strcmp($a['id'], $b['id']));

        return response()->json(['phone_number' => $response->json('phone_number'), 'messages' => $messages], 200, $headers);
    }

    public function clear(Request $request): JsonResponse
    {
        $rental = config('services.tardigrada.rental');
        abort_unless(filled(config('services.tardigrada.key')) && filled($rental), 404);
        $data = $request->validate([
            'ids' => ['required', 'array', 'list', 'min:1', 'max:1000'],
            'ids.*' => ['required', 'uuid', 'distinct'],
        ]);
        DB::transaction(function () use ($rental, $data) {
            foreach (array_chunk($data['ids'], 300) as $chunk) {
                DB::table('sms_inbox_dismissals')->insertOrIgnore(array_map(
                    fn ($id) => ['rental_id' => $rental, 'message_id' => $id],
                    $chunk
                ));
            }
        });

        return response()->json(['cleared' => true], 200, ['Cache-Control' => 'private, no-store']);
    }
}

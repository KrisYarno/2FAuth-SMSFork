<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Support\Facades\Http;
use Tests\FeatureTestCase;

class SmsInboxTest extends FeatureTestCase
{
    public function test_guest_cannot_read_or_trigger_provider_request(): void
    {
        Http::fake();
        $this->getJson('/sms-inbox/messages')->assertUnauthorized();
        Http::assertNothingSent();
    }

    public function test_member_reads_only_the_configured_rental(): void
    {
        config(['services.tardigrada.key' => 'fixture', 'services.tardigrada.rental' => 'company']);
        $message = ['id' => 'test', 'sender_display' => 'Test sender', 'body' => "First\n<second>", 'received_at' => '2026-12-01T08:00:00Z'];
        Http::fake(['https://personal.tardigrada.io/api/v1/messages?rental_id=company' => Http::response(['rental_id' => 'company', 'messages' => [$message]])]);
        $this->actingAs(User::factory()->create())->getJson('/sms-inbox/messages?rental_id=other')
            ->assertOk()->assertJsonPath('messages.0.body', $message['body'])
            ->assertJsonPath('messages.0.sender', 'Test sender');
    }
}

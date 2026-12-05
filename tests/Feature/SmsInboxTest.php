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
        Http::fake(['https://personal.tardigrada.io/api/v1/messages?rental_id=company' => Http::response(['rental_id' => 'company', 'phone_number' => '+12025550123', 'messages' => [$message]])]);
        $this->actingAs(User::factory()->create())->getJson('/sms-inbox/messages?rental_id=other')
            ->assertOk()->assertJsonPath('phone_number', '+12025550123')->assertJsonPath('messages.0.body', $message['body'])
            ->assertJsonPath('messages.0.sender', 'Test sender');
    }

    public function test_close_arrivals_use_precise_instants_and_stable_ties(): void
    {
        config(['services.tardigrada.key' => 'fixture', 'services.tardigrada.rental' => 'company']);
        $messages = [];
        foreach (['c' => '12:00:00.000200Z', 'a' => '11:00:00.000200-01:00', 'b' => '12:00:00.000900Z'] as $id => $time) {
            $messages[] = ['id' => $id, 'received_at' => '2026-12-01T'.$time, 'body' => 'Synthetic text'];
        }
        Http::fake(['*' => Http::response(['rental_id' => 'company', 'messages' => $messages])]);
        $result = $this->actingAs(User::factory()->create())->getJson('/sms-inbox/poll')->assertOk();
        $this->assertSame(['b', 'a', 'c'], array_column($result->json('messages'), 'id'));
    }

    public function test_clearing_is_shared_idempotent_and_preserves_new_arrivals(): void
    {
        $rental = '00000000-0000-4000-8000-000000000001';
        config(['services.tardigrada.key' => 'fixture', 'services.tardigrada.rental' => $rental]);
        $old = ['id' => '00000000-0000-4000-8000-000000000002', 'received_at' => '2026-12-01T08:00:00Z', 'body' => 'old'];
        $new = ['id' => '00000000-0000-4000-8000-000000000003', 'received_at' => '2026-12-01T08:01:00Z', 'body' => 'new'];
        Http::fake(['*' => Http::response(['rental_id' => $rental, 'messages' => [$old, $new]])]);
        $this->deleteJson('/sms-inbox/messages', ['ids' => [$old['id']]])->assertUnauthorized();
        $this->actingAs(User::factory()->create());
        for ($attempt = 0; $attempt < 2; $attempt++) {
            $this->deleteJson('/sms-inbox/messages', ['ids' => [$old['id']]])->assertOk();
        }
        $this->actingAs(User::factory()->create())->getJson('/sms-inbox/messages')
            ->assertOk()->assertJsonCount(1, 'messages')->assertJsonPath('messages.0.id', $new['id']);
    }
}

<?php

namespace Tests\Feature\API;

use App\Models\ChatConversation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ChatTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'services.gemini.key' => 'test-api-key',
            'services.gemini.model' => 'gemini-2.5-flash',
            'ai.retries' => 1,
        ]);

        Http::preventStrayRequests();
    }

    protected function fakeGemini(string $text = 'Angkor Wat is in Siem Reap.'): void
    {
        Http::fake([
            'generativelanguage.googleapis.com/*' => Http::response([
                'candidates' => [[
                    'content' => ['parts' => [['text' => $text]]],
                    'finishReason' => 'STOP',
                ]],
            ]),
        ]);
    }

    protected function fakeGeminiSequence(array $texts): void
    {
        $sequence = Http::fakeSequence();

        foreach ($texts as $text) {
            $sequence->push([
                'candidates' => [[
                    'content' => ['parts' => [['text' => $text]]],
                    'finishReason' => 'STOP',
                ]],
            ], 200);
        }
    }

    /** @test */
    public function guest_can_chat_without_saving_conversation(): void
    {
        $this->fakeGemini();

        $response = $this->postJson('/api/ai/chat', [
            'message' => 'Where is Angkor Wat?',
        ]);

        $response->assertOk()
            ->assertJsonPath('conversation_id', null)
            ->assertJsonPath('user_message', 'Where is Angkor Wat?')
            ->assertJsonPath('ai_response', 'Angkor Wat is in Siem Reap.');

        $this->assertDatabaseCount('chat_conversations', 0);
        $this->assertDatabaseCount('chat_messages', 0);
    }

    /** @test */
    public function authenticated_user_can_send_message_and_create_conversation(): void
    {
        $this->fakeGemini();
        Sanctum::actingAs(User::factory()->create());

        $response = $this->postJson('/api/ai/chat', [
            'message' => 'Where is Angkor Wat?',
        ]);

        $response->assertOk()
            ->assertJsonPath('ai_response', 'Angkor Wat is in Siem Reap.')
            ->assertJsonStructure(['conversation_id', 'user_message', 'ai_response']);

        $this->assertNotNull($response->json('conversation_id'));
        $this->assertDatabaseCount('chat_conversations', 1);
        $this->assertDatabaseCount('chat_messages', 2);
    }

    /** @test */
    public function authenticated_user_can_continue_existing_conversation(): void
    {
        $this->fakeGeminiSequence([
            'Angkor Wat is in Siem Reap.',
            'Angkor Wat is the main attraction.',
        ]);
        Sanctum::actingAs(User::factory()->create());

        $first = $this->postJson('/api/ai/chat', [
            'message' => 'I want to visit Siem Reap.',
        ])->assertOk();

        $this->postJson('/api/ai/chat', [
            'conversation_id' => $first->json('conversation_id'),
            'message' => 'What should I see there?',
        ])->assertOk()->assertJsonPath('ai_response', 'Angkor Wat is the main attraction.');

        Http::assertSent(function (Request $request) {
            $contents = data_get($request->data(), 'contents', []);

            return collect($contents)->contains(fn ($content) => data_get($content, 'role') === 'model'
                && data_get($content, 'parts.0.text') === 'Angkor Wat is in Siem Reap.');
        });

        $this->assertDatabaseCount('chat_messages', 4);
    }

    /** @test */
    public function guest_cannot_continue_a_conversation(): void
    {
        $this->postJson('/api/ai/chat', [
            'conversation_id' => 1,
            'message' => 'Hello',
        ])->assertStatus(422)->assertJsonValidationErrors('conversation_id');
    }

    /** @test */
    public function message_validation_works(): void
    {
        $this->postJson('/api/ai/chat', [
            'message' => '',
        ])->assertStatus(422)->assertJsonValidationErrors('message');
    }

    /** @test */
    public function authenticated_user_can_list_conversations(): void
    {
        $this->fakeGemini();
        Sanctum::actingAs(User::factory()->create());

        $this->postJson('/api/ai/chat', ['message' => 'Tell me about Cambodia'])->assertOk();

        $this->getJson('/api/ai/conversations')
            ->assertOk()
            ->assertJsonPath('data.0.title', 'Tell me about Cambodia')
            ->assertJsonPath('data.0.messages_count', 2)
            ->assertJsonPath('data.0.last_message.message', 'Angkor Wat is in Siem Reap.');
    }

    /** @test */
    public function authenticated_user_can_get_conversation_with_messages(): void
    {
        $this->fakeGemini();
        Sanctum::actingAs(User::factory()->create());

        $response = $this->postJson('/api/ai/chat', ['message' => 'Tell me about Cambodia'])->assertOk();

        $this->getJson('/api/ai/conversations/'.$response->json('conversation_id'))
            ->assertOk()
            ->assertJsonPath('data.messages.0.role', 'user')
            ->assertJsonPath('data.messages.1.role', 'assistant')
            ->assertJsonCount(2, 'data.messages');
    }

    /** @test */
    public function conversation_of_another_user_returns_404(): void
    {
        $conversation = ChatConversation::create([
            'user_id' => User::factory()->create()->id,
            'title' => 'Another user conversation',
        ]);

        Sanctum::actingAs(User::factory()->create());

        $this->getJson('/api/ai/conversations/'.$conversation->id)->assertNotFound();
    }

    /** @test */
    public function ai_service_failure_returns_error_response_without_saving_messages(): void
    {
        Sanctum::actingAs(User::factory()->create());

        Http::fake([
            'generativelanguage.googleapis.com/*' => Http::response([], 500),
        ]);

        $this->postJson('/api/ai/chat', ['message' => 'Hello'])
            ->assertStatus(500)
            ->assertJsonPath('code', 'AI_SERVICE_ERROR');

        $this->assertDatabaseCount('chat_conversations', 0);
        $this->assertDatabaseCount('chat_messages', 0);
    }
}

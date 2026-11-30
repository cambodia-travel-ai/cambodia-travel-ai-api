<?php

namespace Tests\Unit\Services;

use App\Services\AI\GeminiService;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use InvalidArgumentException;
use RuntimeException;
use Tests\TestCase;

class GeminiServiceTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config([
            'services.gemini.key' => 'test-api-key',
            'services.gemini.model' => 'gemini-2.5-flash',
            'ai.timeout' => 5,
            'ai.retries' => 2,
            'ai.max_output_tokens' => 2048,
            'ai.temperature' => 0.7,
        ]);

        Http::preventStrayRequests();
    }

    protected function fakeSuccessResponse(): void
    {
        Http::fake([
            'generativelanguage.googleapis.com/*' => Http::response([
                'candidates' => [[
                    'content' => ['parts' => [['text' => 'Hello from Gemini']]],
                    'finishReason' => 'STOP',
                ]],
            ]),
        ]);
    }

    /** @test */
    public function it_validates_empty_prompt()
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Prompt cannot be empty');

        (new GeminiService)->generateText('');
    }

    /** @test */
    public function it_prompt_with_only_whitespace_is_invalid()
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Prompt cannot be empty');

        (new GeminiService)->generateText('   ');
    }

    /** @test */
    public function it_returns_text_from_a_valid_response()
    {
        $this->fakeSuccessResponse();

        $result = (new GeminiService)->generateText('  Hello World  ');

        $this->assertSame('Hello from Gemini', $result);
    }

    /** @test */
    public function it_sends_system_instruction_in_the_gemini_payload()
    {
        $this->fakeSuccessResponse();

        (new GeminiService)->generateText('Test prompt', 'You are a helpful assistant');

        Http::assertSent(function (Request $request) {
            return data_get($request->data(), 'systemInstruction.parts.0.text') === 'You are a helpful assistant'
                && data_get($request->data(), 'contents.0.parts.0.text') === 'Test prompt';
        });
    }

    /** @test */
    public function it_converts_assistant_history_to_the_model_role()
    {
        $this->fakeSuccessResponse();

        (new GeminiService)->generateText('Tell me more', 'You are AI', [
            ['role' => 'user', 'message' => 'I like elephants'],
            ['role' => 'assistant', 'message' => 'Cambodia has many elephants.'],
        ]);

        Http::assertSent(function (Request $request) {
            return data_get($request->data(), 'contents.0.role') === 'user'
                && data_get($request->data(), 'contents.1.role') === 'model'
                && data_get($request->data(), 'contents.2.role') === 'user';
        });
    }

    /** @test */
    public function it_sends_the_api_key_in_the_header_and_not_in_the_url()
    {
        $this->fakeSuccessResponse();

        (new GeminiService)->generateText('Hello');

        Http::assertSent(function (Request $request) {
            return $request->hasHeader('x-goog-api-key', 'test-api-key')
                && ! str_contains($request->url(), 'key=');
        });
    }

    /** @test */
    public function it_retries_rate_limited_requests()
    {
        Http::fakeSequence()
            ->push(['error' => ['code' => 429, 'message' => 'Rate limit exceeded']], 429)
            ->push([
                'candidates' => [[
                    'content' => ['parts' => [['text' => 'Hello from Gemini']]],
                    'finishReason' => 'STOP',
                ]],
            ], 200);

        $result = (new GeminiService)->generateText('Hello');

        $this->assertSame('Hello from Gemini', $result);
        Http::assertSentCount(2);
    }

    /** @test */
    public function it_uses_the_configured_model_in_the_request_url()
    {
        $this->fakeSuccessResponse();

        (new GeminiService)->generateText('Hello');

        Http::assertSent(function (Request $request) {
            return str_contains($request->url(), '/models/gemini-2.5-flash:generateContent');
        });
    }

    /** @test */
    public function it_requires_a_configured_api_key()
    {
        config(['services.gemini.key' => null]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Gemini API key not configured');

        (new GeminiService)->generateText('Hello');
    }
}

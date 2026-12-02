<?php

namespace App\Services\AI;

use GuzzleHttp\Exception\ConnectException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use InvalidArgumentException;
use RuntimeException;
use Throwable;

class GeminiService
{
    protected string $apiKey;

    protected string $model;

    protected int $timeout;

    protected int $retries;

    protected int $maxOutputTokens;

    protected float $temperature;

    public function __construct()
    {
        $this->apiKey = (string) config('services.gemini.key', '');
        $this->model = (string) config('services.gemini.model', 'gemini-2.5-flash');
        $this->timeout = max(1, (int) config('ai.timeout', 30));
        $this->retries = max(1, (int) config('ai.retries', 3));
        $this->maxOutputTokens = max(1, (int) config('ai.max_output_tokens', 2048));
        $this->temperature = (float) config('ai.temperature', 0.7);
    }

    public function generateText(
        string $prompt,
        ?string $systemInstruction = null,
        array $history = []
    ): string {
        if ($this->apiKey === '') {
            throw new RuntimeException('Gemini API key not configured');
        }

        if (trim($prompt) === '') {
            throw new InvalidArgumentException('Prompt cannot be empty');
        }

        $payload = $this->buildPayload($prompt, $systemInstruction, $history);
        $lastException = null;

        for ($attempt = 1; $attempt <= $this->retries; $attempt++) {
            try {
                $response = Http::withHeaders([
                    'x-goog-api-key' => $this->apiKey,
                    'Content-Type' => 'application/json',
                ])
                    ->withoutVerifying()
                    ->timeout($this->timeout)
                    ->post(
                        "https://generativelanguage.googleapis.com/v1beta/models/{$this->model}:generateContent",
                        $payload
                    );

                if ($response->failed()) {
                    $this->handleHttpError($response);
                }

                return $this->processResponse($response);
            } catch (Throwable $e) {
                $lastException = $e;

                if (! $this->isRetryable($e) || $attempt === $this->retries) {
                    break;
                }

                usleep(100_000 * $attempt);
            }
        }

        throw $lastException ?? new RuntimeException('Gemini API request failed after all retries');
    }

    protected function buildPayload(
        string $prompt,
        ?string $systemInstruction,
        array $history
    ): array {
        $contents = [];

        foreach ($history as $message) {
            if (! is_array($message)) {
                continue;
            }

            $content = (string) ($message['message'] ?? '');

            if (trim($content) === '') {
                continue;
            }

            $role = ($message['role'] ?? 'user') === 'assistant' ? 'model' : 'user';
            $contents[] = [
                'role' => $role,
                'parts' => [['text' => $content]],
            ];
        }

        $contents[] = [
            'role' => 'user',
            'parts' => [['text' => $prompt]],
        ];

        $payload = [
            'contents' => $contents,
            'generationConfig' => [
                'temperature' => $this->temperature,
                'maxOutputTokens' => $this->maxOutputTokens,
                'topP' => 1,
                'topK' => 1,
            ],
        ];

        if ($systemInstruction !== null && trim($systemInstruction) !== '') {
            $payload['systemInstruction'] = [
                'parts' => [['text' => $systemInstruction]],
            ];
        }

        return $payload;
    }

    protected function processResponse(Response $response): string
    {
        $data = $response->json();

        if (! is_array($data)) {
            throw new RuntimeException('Invalid JSON response from Gemini API');
        }

        if (isset($data['error']) && is_array($data['error'])) {
            $error = $data['error'];
            $this->handleGeminiError(
                (int) ($error['code'] ?? 0),
                (string) ($error['message'] ?? 'Unknown Gemini API error')
            );
        }

        if (empty($data['candidates']) || ! is_array($data['candidates'])) {
            throw new RuntimeException('No candidates in Gemini response');
        }

        $candidate = $data['candidates'][0];

        if (isset($candidate['finishReason'])) {
            if ($candidate['finishReason'] === 'SAFETY') {
                throw new RuntimeException('Gemini response was blocked by safety filter');
            }

            if ($candidate['finishReason'] === 'MAX_OUTPUT_TOKENS') {
                throw new RuntimeException('Gemini response hit max output tokens limit');
            }
        }

        $parts = $candidate['content']['parts'] ?? [];

        if (! is_array($parts)) {
            throw new RuntimeException('No text content in Gemini candidate');
        }

        $texts = [];

        foreach ($parts as $part) {
            $text = is_array($part) ? ($part['text'] ?? null) : null;

            if (is_string($text) && trim($text) !== '') {
                $texts[] = $text;
            }
        }

        if (empty($texts)) {
            throw new RuntimeException('No text content in Gemini candidate');
        }

        return implode("\n", $texts);
    }

    protected function handleHttpError(Response $response): never
    {
        $status = $response->status();

        if ($status === 400) {
            throw new InvalidArgumentException('Bad request to Gemini API');
        }

        if ($status === 401 || $status === 403) {
            throw new RuntimeException('Invalid Gemini API key');
        }

        if ($status === 429) {
            throw new RuntimeException('Gemini API rate limit exceeded');
        }

        if (in_array($status, [500, 502, 503, 504], true)) {
            throw new RuntimeException('Gemini API server error');
        }

        throw new RuntimeException("Gemini API returned status {$status}");
    }

    protected function handleGeminiError(int $code, string $message): never
    {
        if ($code === 400) {
            throw new InvalidArgumentException('Gemini API bad request: '.$message);
        }

        if ($code === 401 || $code === 403) {
            throw new RuntimeException('Gemini API key invalid or unauthorized');
        }

        if ($code === 429) {
            throw new RuntimeException('Gemini API rate limit exceeded');
        }

        if (in_array($code, [500, 503], true)) {
            throw new RuntimeException('Gemini API server error');
        }

        throw new RuntimeException('Gemini API error ('.$code.'): '.$message);
    }

    protected function isRetryable(Throwable $e): bool
    {
        if ($e instanceof ConnectionException || $e instanceof ConnectException) {
            return true;
        }

        if ($e instanceof RequestException && $e->response !== null) {
            return in_array($e->response->status(), [408, 429, 500, 502, 503, 504], true);
        }

        if ($e instanceof RuntimeException) {
            $message = strtolower($e->getMessage());

            return str_contains($message, 'rate limit')
                || str_contains($message, 'timeout')
                || str_contains($message, 'server error')
                || str_contains($message, 'temporary');
        }

        return false;
    }
}

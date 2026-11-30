<?php

namespace App\Services\AI;

use RuntimeException;

class AIService
{
    public function generateText(
        string $prompt,
        ?string $systemInstruction = null,
        array $history = []
    ): string {
        return $this->provider()->generateText($prompt, $systemInstruction, $history);
    }

    public function availableProviders(): array
    {
        return ['gemini'];
    }

    protected function provider(): GeminiService
    {
        $provider = config('ai.provider', 'gemini');

        if ($provider !== 'gemini') {
            throw new RuntimeException("AI provider [{$provider}] is not supported.");
        }

        return new GeminiService;
    }
}

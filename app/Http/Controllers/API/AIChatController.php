<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\ChatRequest;
use App\Http\Resources\ConversationResource;
use App\Models\ChatConversation;
use App\Models\ChatMessage;
use App\Services\AI\AIService;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use InvalidArgumentException;
use RuntimeException;
use Throwable;

class AIChatController extends Controller
{
    protected AIService $ai;

    public function __construct(AIService $ai)
    {
        $this->ai = $ai;
    }

    public function store(ChatRequest $request): JsonResponse
    {
        $validated = $request->validated();
        $conversationId = $validated['conversation_id'] ?? null;
        $isAuthenticated = auth()->check();
        $history = [];

        if ($isAuthenticated && $conversationId !== null) {
            $conversation = ChatConversation::where('id', $conversationId)
                ->where('user_id', auth()->id())
                ->with(['messages' => fn ($query) => $query->reorder('id', 'desc')->limit(20)])
                ->firstOrFail();

            $history = $conversation->messages
                ->reverse()
                ->map(fn (ChatMessage $message) => [
                    'role' => $message->role,
                    'message' => $message->message,
                ])
                ->all();
        }

        try {
            $aiResponse = $this->ai->generateText(
                $validated['message'],
                'You are Cambodia Travel AI, a helpful assistant for tourists visiting Cambodia. Answer in the same language as the user and give practical, accurate travel advice.',
                $history
            );

            if (! $isAuthenticated) {
                return response()->json([
                    'conversation_id' => null,
                    'user_message' => $validated['message'],
                    'ai_response' => $aiResponse,
                ]);
            }

            DB::transaction(function () use (&$conversationId, $validated, $aiResponse) {
                if ($conversationId === null) {
                    $conversation = ChatConversation::create([
                        'user_id' => auth()->id(),
                        'title' => Str::limit($validated['message'], 50),
                    ]);

                    $conversationId = $conversation->id;
                }

                ChatMessage::create([
                    'conversation_id' => $conversationId,
                    'role' => 'user',
                    'message' => $validated['message'],
                ]);

                ChatMessage::create([
                    'conversation_id' => $conversationId,
                    'role' => 'assistant',
                    'message' => $aiResponse,
                ]);
            });

            return response()->json([
                'conversation_id' => $conversationId,
                'user_message' => $validated['message'],
                'ai_response' => $aiResponse,
            ]);
        } catch (InvalidArgumentException $e) {
            return response()->json([
                'error' => $e->getMessage(),
                'code' => 'INVALID_PROMPT',
            ], 422);
        } catch (RuntimeException $e) {
            Log::error('AI chat service failure: '.get_class($e));

            return response()->json([
                'error' => 'Unable to generate AI response at this time. Please try again.',
                'code' => 'AI_SERVICE_ERROR',
            ], 500);
        } catch (Throwable $e) {
            Log::error('AI chat failure: '.get_class($e));

            return response()->json([
                'error' => 'Unable to complete the chat request. Please try again.',
                'code' => 'CHAT_ERROR',
            ], 500);
        }
    }

    public function index(): JsonResponse
    {
        if (! auth()->check()) {
            return response()->json([
                'data' => [],
            ]);
        }

        $conversations = ChatConversation::where('user_id', auth()->id())
            ->withCount('messages')
            ->with('lastMessage')
            ->latest('updated_at')
            ->paginate(10);

        return response()->json([
            'data' => ConversationResource::collection($conversations),
        ]);
    }

    public function show($id): JsonResponse
    {
        if (! auth()->check()) {
            return response()->json([
                'data' => null,
            ]);
        }

        $conversation = ChatConversation::where('id', $id)
            ->where('user_id', auth()->id())
            ->with('messages')
            ->firstOrFail();

        return response()->json([
            'data' => new ConversationResource($conversation),
        ]);
    }
}

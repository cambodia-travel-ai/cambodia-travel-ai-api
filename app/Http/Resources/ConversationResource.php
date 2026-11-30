<?php

namespace App\Http\Resources;

use Illuminate\Http\Resources\Json\JsonResource;

class ConversationResource extends JsonResource
{
    public function toArray($request)
    {
        return [
            'id' => $this->id,
            'title' => $this->title,
            'last_message' => $this->when(
                $this->relationLoaded('lastMessage') || $this->relationLoaded('messages'),
                function () {
                    $message = $this->relationLoaded('lastMessage')
                        ? $this->lastMessage
                        : $this->messages->last();

                    if (! $message) {
                        return null;
                    }

                    return [
                        'role' => $message->role,
                        'message' => $message->message,
                        'created_at' => $message->created_at?->toISOString(),
                    ];
                }
            ),
            'messages_count' => $this->whenCounted('messages'),
            'updated_at' => $this->updated_at?->toISOString(),
            'messages' => $this->whenLoaded('messages', function () {
                return ChatMessageResource::collection($this->messages);
            }),
        ];
    }

    public function with($request)
    {
        return [
            'meta' => [
                'resource_type' => 'conversation',
            ],
        ];
    }
}

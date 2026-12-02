<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class CommentResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'uuid' => $this->uuid,
            'card_id' => $this->card_id,
            'body' => $this->body,
            'mentions' => $this->whenLoaded('mentions', fn () => $this->mentions->map(fn ($user) => ['uuid' => $user->uuid, 'name' => $user->name])),
            'user' => $this->whenLoaded('user', fn () => $this->user ? new UserResource($this->user) : null),
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}

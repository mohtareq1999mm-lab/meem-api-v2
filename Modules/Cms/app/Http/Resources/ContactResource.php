<?php

namespace Modules\Cms\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

// Parity port of Marvel\Http\Resources\ContactResource
// (legacy packages/marvel/src/Http/Resources/ContactResource.php).
class ContactResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'email' => $this->email,
            'subject' => $this->subject,
            'message' => $this->message,
            'is_read' => (bool) $this->is_read,
            'is_replay' => (bool) $this->is_replay,
            'created_at' => $this->created_at,
        ];
    }
}

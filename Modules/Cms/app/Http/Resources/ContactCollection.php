<?php

namespace Modules\Cms\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\ResourceCollection;
use Illuminate\Pagination\LengthAwarePaginator;

// Parity port of Marvel\Http\Resources\ContactCollection
// (legacy packages/marvel/src/Http/Resources/ContactCollection.php). Own `links` block, not the 13-key envelope.
class ContactCollection extends ResourceCollection
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var LengthAwarePaginator<int, mixed> $paginator */
        $paginator = $this->resource;

        return [
            'data' => ContactResource::collection($this->collection),
            'links' => [
                'current_page' => $paginator->currentPage(),
                'from' => $paginator->firstItem(),
                'to' => $paginator->lastItem(),
                'last_page' => $paginator->lastPage(),
                'path' => $request->url(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
                'next_page_url' => $paginator->nextPageUrl(),
                'prev_page_url' => $paginator->previousPageUrl(),
                'last_page_url' => $paginator->url($paginator->lastPage()),
                'first_page_url' => $paginator->url(1),
            ],
        ];
    }
}

<?php

namespace Modules\Product\Events;

use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;
use Modules\Product\Models\Review;

// Parity port of legacy app/Events/ReviewRejected.php. The customer notification listener lands with B6.
class ReviewRejected
{
    use Dispatchable, SerializesModels;

    public function __construct(
        public Review $review,
    ) {}
}

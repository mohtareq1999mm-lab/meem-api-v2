<?php

namespace Modules\Product\Repositories;

use Exception;
use Modules\Product\Events\ReviewApproved;
use Modules\Product\Events\ReviewRejected;
use Modules\Product\Models\Review;
use Symfony\Component\HttpKernel\Exception\HttpException;

// Parity port of Marvel\Database\Repositories\ReviewRepository
// (legacy packages/marvel/src/Database/Repositories/ReviewRepository.php).
// Plain class instead of the Prettus BaseRepository (ADR 0024). Only toggleApprove is ported: storeReview and
// updateReview have no live route (the storefront create/update go through ProductService, legacy lines 546-599).
class ReviewRepository
{
    public function toggleApprove(int|string $id): Review
    {
        try {
            $review = Review::findOrFail($id);
            $wasApproved = (bool) $review->approved;
            $review->approved = ! $review->approved;
            $review->save();

            if (! $wasApproved && $review->approved) {
                event(new ReviewApproved($review));
            } elseif ($wasApproved && ! $review->approved) {
                event(new ReviewRejected($review));
            }

            return $review;
        } catch (Exception $e) {
            throw new HttpException(400, SOMETHING_WENT_WRONG);
        }
    }
}

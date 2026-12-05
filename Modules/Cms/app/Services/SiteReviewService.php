<?php

namespace Modules\Cms\Services;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Modules\Cms\Enums\SiteReviewStatus;
use Modules\Cms\Models\SiteReview;
use Modules\Users\Models\User;

// Parity port of App\Services\SiteReview\SiteReviewService
// (legacy app/Services/SiteReview/SiteReviewService.php).
class SiteReviewService
{
    /**
     * Every new review is created as pending and never shown publicly until approved.
     *
     * @param  array<string, mixed>  $data
     */
    public function createReview(User $customer, array $data): SiteReview
    {
        return SiteReview::create([
            'user_id' => $customer->getKey(),
            'rating' => (int) $data['rating'],
            'title' => $data['title'] ?? null,
            'comment' => $data['comment'],
            'status' => SiteReviewStatus::PENDING,
            'moderated_by' => null,
            'moderated_at' => null,
        ]);
    }

    /**
     * Public list: only approved reviews.
     *
     * @return Collection<int, SiteReview>
     */
    public function getApprovedReviews(): Collection
    {
        return SiteReview::query()
            ->with('user')
            ->where('status', SiteReviewStatus::APPROVED)
            ->latest()
            ->get();
    }

    public function getAllReviews(?string $status, int $limit = 15): LengthAwarePaginator
    {
        $query = SiteReview::query()
            ->with(['user', 'moderator'])
            ->latest();

        if ($status !== null && $status !== 'all' && in_array($status, SiteReviewStatus::values(), true)) {
            $query->where('status', $status);
        }

        return $query->paginate($limit);
    }

    public function findReview(int $id): ?SiteReview
    {
        return SiteReview::query()
            ->with(['user', 'moderator'])
            ->find($id);
    }

    /**
     * Only the pending -> approved transition is supported; null when missing or already moderated.
     */
    public function approveReview(int $id, User $admin): ?SiteReview
    {
        return $this->moderate($id, $admin, SiteReviewStatus::APPROVED);
    }

    /**
     * Only the pending -> rejected transition is supported; null when missing or already moderated.
     */
    public function rejectReview(int $id, User $admin): ?SiteReview
    {
        return $this->moderate($id, $admin, SiteReviewStatus::REJECTED);
    }

    private function moderate(int $id, User $admin, SiteReviewStatus $targetStatus): ?SiteReview
    {
        return DB::transaction(function () use ($id, $admin, $targetStatus) {
            $review = SiteReview::query()->find($id);

            if (! $review || $review->status !== SiteReviewStatus::PENDING) {
                return null;
            }

            $review->update([
                'status' => $targetStatus,
                'moderated_by' => $admin->getKey(),
                'moderated_at' => now(),
            ]);

            return $review->load(['user', 'moderator']);
        });
    }
}

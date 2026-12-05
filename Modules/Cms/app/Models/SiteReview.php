<?php

namespace Modules\Cms\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Cms\Enums\SiteReviewStatus;
use Modules\Users\Models\User;

/**
 * @property int $id
 * @property int $user_id
 * @property int $rating
 * @property SiteReviewStatus $status
 * @property int|null $moderated_by
 */
// Parity port of App\Models\SiteReview (legacy app/Models/SiteReview.php).
class SiteReview extends Model
{
    use HasFactory;

    protected $table = 'site_reviews';

    protected $fillable = [
        'user_id',
        'rating',
        'title',
        'comment',
        'status',
        'moderated_by',
        'moderated_at',
    ];

    protected $casts = [
        'rating' => 'integer',
        'status' => SiteReviewStatus::class,
        'moderated_at' => 'datetime',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function moderator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'moderated_by');
    }
}

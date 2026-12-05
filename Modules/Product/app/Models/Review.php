<?php

namespace Modules\Product\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Modules\Users\Models\User;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;

/**
 * @property int $id
 * @property int $user_id
 * @property int $product_id
 * @property string $comment
 * @property float|null $rating
 * @property bool $approved
 */
// Parity port of Marvel\Database\Models\Review (legacy packages/marvel/src/Database/Models/Review.php).
// The feedbacks/abusive_reports morph relations and their accessors are not ported: their models and
// tables are not part of any live route.
class Review extends Model implements HasMedia
{
    use InteractsWithMedia, SoftDeletes;

    protected $table = 'reviews';

    protected $fillable = [
        'user_id',
        'product_id',
        'comment',
        'rating',
        'approved',
    ];

    /**
     * @return BelongsTo<Product, $this>
     */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class, 'product_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /**
     * @param  Builder<Review>  $query
     * @return Builder<Review>
     */
    public function scopeApproved(Builder $query): Builder
    {
        return $query->where('approved', true);
    }

    /**
     * @param  Builder<Review>  $query
     * @return Builder<Review>
     */
    public function scopeNotApproved(Builder $query): Builder
    {
        return $query->where('approved', false);
    }
}

<?php

namespace Modules\Marketing\Repositories;

use Illuminate\Http\Request;
use Modules\Marketing\Models\Wishlist;
use Symfony\Component\HttpKernel\Exception\HttpException;

// Parity port of Marvel\Database\Repositories\WishlistRepository
// (legacy packages/marvel/src/Database/Repositories/WishlistRepository.php, all lines).
// Plain class instead of the Prettus BaseRepository (ADR 0024); only the storeWishlist and
// toggleWishlist methods the controller uses are ported, with the controller's other
// repository calls (where/get/first/delete) written as Wishlist queries.
class WishlistRepository
{
    /**
     * @var array<int, string>
     */
    protected array $dataArray = [
        'user_id',
        'product_id',
        'product_variant_id',
    ];

    public function storeWishlist(Request $request): Wishlist
    {
        $userId = $request->user()->id;
        $wishlist = $this->findUserWishlistItem($userId, $request['product_id'], $request['product_variant_id'] ?? null);
        if (empty($wishlist)) {
            $request['user_id'] = $userId;

            return Wishlist::create($request->only($this->dataArray));
        }
        throw new HttpException(400, ALREADY_ADDED_TO_WISHLIST_FOR_THIS_PRODUCT);
    }

    public function toggleWishlist(Request $request): bool
    {
        $userId = $request->user()->id;
        $wishlist = $this->findUserWishlistItem($userId, $request['product_id'], $request['product_variant_id'] ?? null);
        if (empty($wishlist)) {
            $request['user_id'] = $userId;
            Wishlist::create($request->only($this->dataArray));

            return true;
        }
        $wishlist->delete();

        return false;
    }

    // Explicit whereNull for simple products: `= NULL` never matches in SQL.
    private function findUserWishlistItem(int $userId, mixed $productId, mixed $productVariantId): ?Wishlist
    {
        $query = Wishlist::query()
            ->where('user_id', $userId)
            ->where('product_id', $productId);

        if (! empty($productVariantId)) {
            $query->where('product_variant_id', $productVariantId);
        } else {
            $query->whereNull('product_variant_id');
        }

        return $query->first();
    }
}

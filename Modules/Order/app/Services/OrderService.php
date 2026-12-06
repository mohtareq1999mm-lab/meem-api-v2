<?php

namespace Modules\Order\Services;

// Parity port of legacy app/Services/General/OrderService.php (918 lines).
// B8i2c carries the calculation surface: the authoritative tax point (withTaxes), coupon pricing,
// cart price refresh, promotion eligibility, the shipping-quote delegates, the cart-product guard and
// the flow-aware status targets. The checkout doors (calcInvoicePrice, addItemsInOrder) and the read
// surface (paginateForUser, getOrderForUser) land with their own collaborators in B8i2d/B8i3/B8i4.

use App\DTOs\CheckoutTotals;
use App\DTOs\Tax\TaxBreakdown;
use App\Enums\ShippingMethod;
use App\Models\Settings;
use App\Services\Pricing\ProductPricingService;
use App\Services\Shipping\ShippingQuoteService;
use App\Services\Tax\TaxCalculator;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Marketing\Models\Coupon;
use Modules\Marketing\Services\Coupon\CouponCalculator;
use Modules\Marketing\Services\Coupon\CouponOrchestrator;
use Modules\Marketing\Services\PromotionService;
use Modules\Order\Models\Cart;
use Modules\Order\Models\Order;
use Modules\Order\Models\OrderFlow;
use Modules\Product\Models\Product;

/**
 * F-13 global lock ordering (deadlock prevention):
 * Transaction → Order → Cart → Coupon → CouponTargeting → CouponAssignment
 * → CouponReservation → CouponClaim → Usage rows → Order side-effects.
 */
class OrderService
{
    public function __construct(
        private PromotionService $promotionService,
        private ShippingQuoteService $shippingQuoteService,
    ) {}

    public function eligiblePromotionsForUser(): ?array
    {
        $cart = $this->getCartUser();
        if (! $cart || ! $cart->items()->exists()) {
            return null;
        }

        return $this->promotionService->eligiblePromotionsPayload($cart);
    }

    public function getGovernorateShippingInfo(?int $governorateId): array
    {
        return $this->shippingQuoteService->governorateShippingInfo($governorateId);
    }

    /** Kept for legacy reflection-based tests; quote authority lives in ShippingQuoteService. */
    private function resolveShippingPrice(?int $governorateId): array
    {
        return $this->shippingQuoteService->governorateShippingInfo($governorateId);
    }

    public function resolveFreeShippingByThreshold(float $subtotal, ?float $freeShippingOver, float $shippingPrice): float
    {
        return $this->shippingQuoteService->applyFreeShippingThreshold($subtotal, $freeShippingOver, $shippingPrice);
    }

    /**
     * D4 — shipping exists only for PHYSICAL lines.
     * Kept as a thin delegate: quote behavior belongs to ShippingQuoteService.
     */
    public function resolveShippingChargeForCart(Cart $cart, CheckoutTotals $checkoutTotals, array $shippingInfo): float
    {
        return $this->shippingQuoteService->shippingForCart($cart, $shippingInfo);
    }

    public function resolveFreeShippingByCoupon(?string $couponDiscountType, float $shippingPrice): float
    {
        return $this->shippingQuoteService->applyCouponWaiver($couponDiscountType, $shippingPrice);
    }

    private function getCartUser()
    {
        return Cart::query()
            ->where('user_id', auth()->id())
            ->where('status', 'active')
            ->with(['items' => fn ($q) => $q->where('shipping_method', ShippingMethod::SCHEDULED), 'items.product.flash_sales' => fn ($q) => $q->valid(), 'items.productVariant'])
            ->first();
    }

    private function calculatePriceByCoupon($cart, $totalPrice): array
    {
        if ($cart->coupon === null) {
            return [
                'finalPrice' => $totalPrice,
                'discountType' => null,
                'freeShipping' => false,
            ];
        }

        // CP-09: canonical lookup (case-insensitive, trimmed).
        $coupon = Coupon::valid()->byCode($cart->coupon)->first();
        if (! $coupon) {
            return [
                'finalPrice' => $totalPrice,
                'discountType' => null,
                'freeShipping' => false,
            ];
        }

        return CouponCalculator::calculate($coupon, (float) $totalPrice);
    }

    public function calcInvoicePrice($request)
    {
        try {
            return DB::transaction(function () use ($request) {
                $cart = $this->getCartUser();
                if (! $cart) {
                    throw new \InvalidArgumentException(__('checkout.cart_not_found'));
                }
                if ($cart->items->isEmpty()) {
                    throw new \InvalidArgumentException(__('checkout.cart_empty'));
                }
                if ($cart->coupon) {
                    // AREA_IN saved-address remediation: coupon evaluation
                    // uses the user's saved addresses; the preview request
                    // delivery area (shipping only) is never coupon input.
                    $validation = CouponOrchestrator::validateByCode($cart->coupon, $request->user(), $cart->items);
                    if (! $validation['valid']) {
                        $cart->update(['coupon' => null]);
                    }
                }
                $checkoutTotals = $this->calculateCheckoutTotals(
                    $cart,
                    (int) $request->input('selected_promotion_id') ?: null,
                    (int) $request->input('selected_gift_product_id') ?: null,
                    ShippingMethod::SCHEDULED,
                );

                // Preview uses the same quote authority and coupon waiver as
                // order creation; the waiver keeps the quoted shipping at zero.
                $shippingPrice = $this->shippingQuoteService->quoteForCart(
                    $cart,
                    (int) $request->input('governorate_id') ?: null,
                    $checkoutTotals->couponDiscountType,
                )['shipping_amount'];

                // Preview totals include the authoritative tax breakdown.
                $checkoutTotals = $this->withTaxes($checkoutTotals, $cart, $shippingPrice);

                $finalTotal = round(
                    (float) $checkoutTotals->finalTotal + $checkoutTotals->totalTaxAmount() + $shippingPrice,
                    2
                );
                $cart->update(['total_price' => $finalTotal]);

                return $cart->total_price;
            });
        } catch (\Exception $e) {
            report($e);
            throw new \InvalidArgumentException($e->getMessage(), 0, $e);
        }
    }

    public function calculateCheckoutTotals(Cart $cart, ?int $selectedPromotionId, ?int $selectedGiftProductId = null, ?string $shippingMethod = null): CheckoutTotals
    {
        $promotionTotals = $this->promotionService->applySelectedPromotion($cart, $selectedPromotionId, $selectedGiftProductId, $shippingMethod);
        $priceAfterPromotion = $promotionTotals->finalTotal;
        $couponResult = $this->calculatePriceByCoupon($cart, $priceAfterPromotion);
        $finalTotal = round(max(0, (float) $couponResult['finalPrice']), 2);

        $coupon = null;
        $couponDiscountMaxAmount = null;
        if ($cart->coupon) {
            // CP-09: canonical lookup (case-insensitive, trimmed).
            $couponModel = Coupon::valid()->byCode($cart->coupon)->first();
            if ($couponModel) {
                $coupon = $couponModel->code;
                $couponDiscountMaxAmount = $couponModel->max_discount_amount;
            }
        }

        // FINANCIAL INVARIANT FIX: Use actual discount amount from CouponCalculator
        // instead of residual calculation to ensure precision
        $couponDiscount = round((float) ($couponResult['discountAmount'] ?? 0), 2);

        return new CheckoutTotals(
            subtotal: $promotionTotals->subtotal,
            promotionDiscount: $promotionTotals->promotionDiscount,
            couponDiscount: $couponDiscount,
            finalTotal: $finalTotal,
            promotion: $promotionTotals->promotion,
            giftItems: $promotionTotals->giftItems,
            coupon: $coupon,
            couponDiscountType: $couponResult['discountType'],
            couponDiscountMaxAmount: $couponDiscountMaxAmount,
        );
    }

    private function refreshCartItemPrices(Cart $cart): void
    {
        $pricingService = app(ProductPricingService::class);
        $cart->load(['items.product', 'items.productVariant']);

        foreach ($cart->items as $item) {
            if ($item->is_gift) {
                continue;
            }

            $product = $item->product;
            if (! $product) {
                continue;
            }

            $currentPrice = $item->productVariant
                ? $pricingService->calculateVariantCurrentPrice($product, $item->productVariant)
                : $pricingService->calculateProductCurrentPrice($product);

            if ($currentPrice !== null && (float) $currentPrice !== (float) $item->price) {
                $item->forceFill([
                    'price' => $currentPrice,
                    'total_price' => round($currentPrice * max(1, (int) ($item->quantity ?? 0)), 2),
                ])->save();
            }
        }

        $cart->refresh();
        $cart->load(['items' => fn ($q) => $q->where('shipping_method', ShippingMethod::SCHEDULED), 'items.product.flash_sales' => fn ($q) => $q->valid(), 'items.productVariant']);
    }

    public function withTaxes(
        CheckoutTotals $totals,
        Cart $cart,
        ?float $shippingPrice = null,
        ?float $fastShippingFee = null,
    ): CheckoutTotals {
        $lines = $cart->items->reject(fn ($item) => (bool) ($item->is_gift ?? false));

        if ($lines->isEmpty()) {
            return $totals;
        }

        $lineNetCents = $lines->mapWithKeys(
            fn ($item) => [(int) $item->id => TaxCalculator::toCents((float) ($item->total_price ?? 0))]
        )->all();

        $couponCents = TaxCalculator::toCents($totals->couponDiscount);
        $couponShares = TaxCalculator::allocate($lineNetCents, $couponCents);

        $taxableLineCents = [];
        foreach ($lineNetCents as $itemId => $net) {
            $taxableLineCents[$itemId] = max(0, $net - ($couponShares[$itemId] ?? 0));
        }

        $finalTotalCents = max(0, TaxCalculator::toCents($totals->finalTotal));

        // Load products for direct tax rate
        $products = Product::query()
            ->whereIn('id', $lines->pluck('product_id')->filter()->unique()->values())
            ->get()
            ->keyBy('id');

        // Per-line product tax: taxableLineBase × product.tax_rate (only when enabled)
        $rateGroups = [];
        foreach ($lines as $item) {
            $product = $products->get($item->product_id);
            if ($product && ! empty($product->tax_enabled) && $product->tax_rate !== null && (float) $product->tax_rate > 0) {
                $rate = (float) $product->tax_rate;
                $rateGroups[$rate][(int) $item->id] = $taxableLineCents[$item->id];
            }
        }

        $lineTaxes = [];
        $productTaxCents = 0;
        $productTaxableCents = 0;
        foreach ($rateGroups as $rate => $groupLines) {
            $groupTaxable = array_sum($groupLines);
            $productTaxableCents += $groupTaxable;
            foreach (TaxCalculator::groupLineTaxes($groupLines, $rate) as $itemId => $cents) {
                $lineTaxes[$itemId] = [
                    'taxable' => TaxCalculator::fromCents($taxableLineCents[$itemId]),
                    'amount' => TaxCalculator::fromCents($cents),
                    'rate' => (float) $rate,
                ];
                $productTaxCents += $cents;
            }
        }
        // Ensure every taxable line has an entry even if no product tax
        foreach ($taxableLineCents as $itemId => $taxable) {
            if (! isset($lineTaxes[$itemId])) {
                $lineTaxes[$itemId] = [
                    'taxable' => TaxCalculator::fromCents($taxable),
                    'amount' => 0.0,
                    'rate' => null,
                ];
            }
        }

        // Order tax: same taxable base (Σ taxableLine), never productTax nor shipping
        $orderTaxableCents = array_sum($taxableLineCents); // equals finalTotalCents when coupon allocation exact
        // Fallback to finalTotalCents for safety if rounding drift (should be equal)
        if ($orderTaxableCents !== $finalTotalCents) {
            // Use sum of taxable lines as authoritative base per spec
        }

        $settings = null;
        $orderTaxEnabled = false;
        $orderTaxRate = null;
        try {
            if (Schema::hasColumn('settings', 'order_tax_enabled')) {
                $settings = Settings::first();
                $orderTaxEnabled = (bool) ($settings->order_tax_enabled ?? false);
                $orderTaxRate = $settings?->order_tax_rate !== null ? (float) $settings?->order_tax_rate : null;
            }
        } catch (\Throwable $e) {
            report($e);
        }

        $orderTaxCents = 0;
        if ($orderTaxEnabled && $orderTaxRate !== null && $orderTaxRate > 0 && $orderTaxableCents > 0) {
            $orderTaxCents = TaxCalculator::amountOn($orderTaxableCents, $orderTaxRate);
        }

        $breakdown = new TaxBreakdown(
            productTaxableAmount: TaxCalculator::fromCents($productTaxableCents),
            productTaxAmount: TaxCalculator::fromCents($productTaxCents),
            orderTaxRate: $orderTaxRate,
            orderTaxableAmount: TaxCalculator::fromCents($orderTaxableCents),
            orderTaxAmount: TaxCalculator::fromCents($orderTaxCents),
            lineTaxes: $lineTaxes,
            taxableBase: TaxCalculator::fromCents($orderTaxableCents),
        );

        return $totals->withTax($breakdown);
    }

    public static function getAllowedOrderStatusTargets(?string $currentStatus): array
    {
        return OrderFlowService::flowlessAdvisoryTargets($currentStatus);
    }

    /**
     * Flow-authority admin targets: the flow successor plus applicable
     * supervised exits (completed/cancelled/failed_delivery/returned/
     * delivered-from-completed). Drives the admin status dropdown; exactly
     * what the guard enforces, so offered targets are always accepted.
     * Flow-less rows (migration window only) fall back to the legacy map.
     */
    public function getFlowAwareStatusTargets(Order $order): array
    {
        $targets = [];

        try {
            $flowService = app(OrderFlowService::class);

            if (OrderFlowService::orderFlowColumnsAvailable() && $order->flow_id) {
                $flow = OrderFlow::query()->find($order->flow_id);

                if ($flow) {
                    $next = $flowService->nextStatus($flow, (string) $order->status);
                    if ($next && $next->is_active) {
                        $targets[] = $next->code;
                    }
                }

                foreach (['completed', 'cancelled', 'failed_delivery', 'returned', 'delivered'] as $exit) {
                    if ($flowService->allowsFlowTransition($order, (string) $order->status, $exit)
                        && ! in_array($exit, $targets, true)
                    ) {
                        $targets[] = $exit;
                    }
                }
            } else {
                // Migration window only: flow-less rows (Marvel-created) offer
                // the flow module's advisory targets until P2 assigns every
                // order a flow. Advisory only — the guard itself is flow-only.
                $targets = OrderFlowService::flowlessAdvisoryTargets((string) $order->status);
            }
        } catch (\Throwable $e) {
            report($e);
        }

        return array_values(array_unique($targets));
    }

    /**
     * Public checkout must not create an order for inactive products.
     * Inactive = status != publish OR out-of-stock with no available quantity.
     */
    private function assertCartProductsActive(Cart $cart): void
    {
        // A preserved unavailable line after a guest cart merge may have a
        // NULL product_id (hard-deleted product). It must block checkout
        // instead of being silently skipped.
        $hasUnresolvedNullProduct = $cart->items->contains(
            fn ($item) => ! $item->is_gift && $item->product_id === null
        );

        if ($hasUnresolvedNullProduct) {
            throw new \InvalidArgumentException(__('checkout.fast_shipping_items_ineligible'));
        }

        $productIds = $cart->items->pluck('product_id')->filter()->unique()->values();
        if ($productIds->isEmpty()) {
            return;
        }
        $activeCount = Product::query()->active()->whereIn('id', $productIds)->count();
        if ($activeCount !== $productIds->count()) {
            // NOTE: __('product.not_available') has no product.php catalogue
            // and would leak as a raw key — the cart-level sentence is used.
            throw new \InvalidArgumentException(__('checkout.fast_shipping_items_ineligible'));
        }
    }
}

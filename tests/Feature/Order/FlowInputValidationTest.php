<?php

// B8d2a: dynamic flow-input validation + persistence (legacy
// app/Services/OrderFlow/FlowInputValidator.php, OrderFlowService::validateFlowValues /
// persistValidatedValues / FLOW_VALUE_ORDER_COLUMNS, app/Exceptions/FlowInputValidationException).
// Pure domain surface: no HTTP, no routes.

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Geo\Models\Country;
use Modules\Order\Exceptions\FlowInputValidationException;
use Modules\Order\Models\FlowInput;
use Modules\Order\Models\Order;
use Modules\Order\Models\OrderFlow;
use Modules\Order\Models\OrderFlowValue;
use Modules\Order\Services\FlowInputValidator;
use Modules\Order\Services\OrderFlowService;

uses(RefreshDatabase::class);

function fivOrder(): Order
{
    static $seq = 0;
    $seq++;

    return Order::create([
        'name' => 'Flow Input Owner '.$seq,
        'user_phone' => '+2011200000'.$seq,
        'user_email' => 'fiv'.$seq.'@example.test',
        'price' => 100,
        'total_price' => 100,
        'shipping_price' => 0,
        'status' => 'pending',
    ]);
}

/**
 * @param  array<string, mixed>  $attributes
 */
function fivInput(OrderFlow $flow, string $key, array $attributes = []): FlowInput
{
    static $seq = 0;
    $seq++;

    return FlowInput::create(array_merge([
        'flow_id' => $flow->id,
        'key' => $key,
        'label' => ['en' => strtoupper($key)],
        'type' => FlowInput::TYPE_TEXT,
        'required' => false,
        'required_at' => FlowInput::REQUIRED_AT_CHECKOUT,
        'sort_order' => $seq,
        'is_active' => true,
    ], $attributes));
}

function fivValidator(): FlowInputValidator
{
    return app(FlowInputValidator::class);
}

/**
 * @param  array<string, mixed>  $values
 * @return array<string, array<int, string>>
 */
function fivErrors(OrderFlow $flow, array $values, string $context = 'checkout'): array
{
    try {
        fivValidator()->validate($flow, $values, $context);
    } catch (FlowInputValidationException $exception) {
        return $exception->errors();
    }

    return [];
}

it('rejects an unknown input key', function () {
    $flow = OrderFlow::query()->find(fivOrder()->flow_id);

    $errors = fivErrors($flow, ['bogus' => 'x']);

    expect($errors)->toHaveKey('bogus')
        ->and($errors['bogus'][0])->toBe(__('checkout.flow_input_unknown', ['key' => 'bogus']));
});

it('requires a transition input only in its own context', function () {
    $order = fivOrder();
    $flow = OrderFlow::query()->find($order->flow_id);
    fivInput($flow, 'customs_reference', [
        'required' => true,
        'required_at' => 'transition:processing',
    ]);

    expect(fivValidator()->validate($flow, [], 'checkout'))->toBe([])
        ->and(fivValidator()->validate($flow, [], 'transition:shipped'))->toBe([]);

    $errors = fivErrors($flow, [], 'transition:processing');

    expect($errors)->toHaveKey('customs_reference')
        ->and($errors['customs_reference'][0])
        ->toBe(__('checkout.flow_input_required', ['key' => 'customs_reference']));
});

it('treats an empty string and null as missing for a required input', function () {
    $order = fivOrder();
    $flow = OrderFlow::query()->find($order->flow_id);
    fivInput($flow, 'reference', ['required' => true]);

    expect(fivErrors($flow, ['reference' => '']))->toHaveKey('reference')
        ->and(fivErrors($flow, ['reference' => null]))->toHaveKey('reference')
        ->and(fivErrors($flow, ['reference' => 'REF-1']))->toBe([]);
});

it('ignores inactive inputs entirely', function () {
    $order = fivOrder();
    $flow = OrderFlow::query()->find($order->flow_id);
    fivInput($flow, 'retired', ['required' => true, 'is_active' => false]);

    expect(fivErrors($flow, []))->toBe([])
        ->and(fivValidator()->validate($flow, ['retired' => 'anything'], 'checkout'))->toBe([]);
});

it('normalizes values by type', function () {
    $order = fivOrder();
    $flow = OrderFlow::query()->find($order->flow_id);
    $country = Country::create(['name' => ['en' => 'Egypt', 'ar' => 'مصر'], 'phone_code' => '+20', 'status' => true]);

    fivInput($flow, 'weight', ['type' => FlowInput::TYPE_NUMBER]);
    fivInput($flow, 'fragile', ['type' => FlowInput::TYPE_BOOLEAN]);
    fivInput($flow, 'tags', ['type' => FlowInput::TYPE_MULTI_SELECT]);
    fivInput($flow, 'from_country', ['type' => FlowInput::TYPE_SELECT, 'source' => FlowInput::SOURCE_COUNTRIES]);

    $validated = fivValidator()->validate($flow, [
        'weight' => '12.5',
        'fragile' => '1',
        'tags' => ['a', 'b'],
        'from_country' => (string) $country->id,
    ], 'checkout');

    expect($validated['weight'])->toBe(12.5)
        ->and($validated['fragile'])->toBeTrue()
        ->and($validated['tags'])->toBe(['a', 'b'])
        ->and($validated['from_country'])->toBe($country->id);
});

it('rejects a value outside the declared options', function () {
    $order = fivOrder();
    $flow = OrderFlow::query()->find($order->flow_id);
    fivInput($flow, 'size', [
        'type' => FlowInput::TYPE_SELECT,
        'validation' => ['options' => ['s', 'm']],
    ]);

    expect(fivErrors($flow, ['size' => 'xl']))
        ->toHaveKey('size')
        ->and(fivErrors($flow, ['size' => 'xl'])['size'][0])
        ->toBe(__('checkout.flow_input_option_invalid', ['key' => 'size']))
        ->and(fivErrors($flow, ['size' => 'm']))->toBe([]);
});

it('enforces text length and pattern rules', function () {
    $order = fivOrder();
    $flow = OrderFlow::query()->find($order->flow_id);
    fivInput($flow, 'code', ['validation' => ['min' => 3, 'max' => 5, 'pattern' => '/^[A-Z]+$/']]);

    expect(fivErrors($flow, ['code' => 'AB'])['code'][0])
        ->toBe(__('checkout.flow_input_min', ['key' => 'code', 'min' => 3]))
        ->and(fivErrors($flow, ['code' => 'ABCDEF'])['code'][0])
        ->toBe(__('checkout.flow_input_max', ['key' => 'code', 'max' => 5]))
        ->and(fivErrors($flow, ['code' => 'abc'])['code'][0])
        ->toBe(__('checkout.flow_input_pattern', ['key' => 'code']))
        ->and(fivErrors($flow, ['code' => 'ABCD']))->toBe([]);
});

it('enforces number bounds', function () {
    $order = fivOrder();
    $flow = OrderFlow::query()->find($order->flow_id);
    fivInput($flow, 'qty', ['type' => FlowInput::TYPE_NUMBER, 'validation' => ['min' => 10, 'max' => 20]]);

    expect(fivErrors($flow, ['qty' => 5])['qty'][0])
        ->toBe(__('checkout.flow_input_min_value', ['key' => 'qty', 'min' => 10]))
        ->and(fivErrors($flow, ['qty' => 25])['qty'][0])
        ->toBe(__('checkout.flow_input_max_value', ['key' => 'qty', 'max' => 20]))
        ->and(fivErrors($flow, ['qty' => 15]))->toBe([]);
});

it('rejects an inactive or unknown source record', function () {
    $order = fivOrder();
    $flow = OrderFlow::query()->find($order->flow_id);
    $inactive = Country::create(['name' => ['en' => 'Atlantis'], 'phone_code' => '+99', 'status' => false]);
    fivInput($flow, 'to_country', ['type' => FlowInput::TYPE_SELECT, 'source' => FlowInput::SOURCE_COUNTRIES]);

    expect(fivErrors($flow, ['to_country' => $inactive->id])['to_country'][0])
        ->toBe(__('checkout.flow_input_source_invalid', ['key' => 'to_country']))
        ->and(fivErrors($flow, ['to_country' => 999999]))->toHaveKey('to_country');
});

it('rejects a value of the wrong type', function () {
    $order = fivOrder();
    $flow = OrderFlow::query()->find($order->flow_id);
    fivInput($flow, 'ship_date', ['type' => FlowInput::TYPE_DATE]);
    fivInput($flow, 'note', ['type' => FlowInput::TYPE_TEXT]);

    expect(fivErrors($flow, ['ship_date' => 'not-a-date'])['ship_date'][0])
        ->toBe(__('checkout.flow_input_type_date', ['key' => 'ship_date']))
        ->and(fivErrors($flow, ['note' => ['array']])['note'][0])
        ->toBe(__('checkout.flow_input_type_text', ['key' => 'note']))
        ->and(fivErrors($flow, ['ship_date' => '2026-12-06']))->toBe([]);
});

it('persists business copies and audit rows under the transition context', function () {
    $order = fivOrder();
    $flow = OrderFlow::query()->find($order->flow_id);
    $country = Country::create(['name' => ['en' => 'Egypt', 'ar' => 'مصر'], 'phone_code' => '+20', 'status' => true]);

    app(OrderFlowService::class)->persistValidatedValues(
        $order,
        ['customs_reference' => 'REF-42', 'from_country' => $country->id, 'note' => 'handled'],
        'transition:shipped',
    );

    $order->refresh();

    $rows = OrderFlowValue::query()
        ->where('order_id', $order->id)
        ->orderBy('input_key')
        ->get()
        ->keyBy('input_key');

    expect($order->customs_reference)->toBe('REF-42')
        ->and($order->origin_country_id)->toBe($country->id)
        ->and($rows->keys()->all())->toBe(['customs_reference', 'from_country', 'note'])
        ->and($rows['customs_reference']->context)->toBe('transition:shipped')
        ->and($rows['customs_reference']->flow_id)->toBe($flow->id)
        ->and($rows['customs_reference']->value)->toBe(['value' => 'REF-42'])
        ->and($rows['customs_reference']->validated_at)->not->toBeNull();
});

it('does not write anything when there is nothing validated', function () {
    $order = fivOrder();

    app(OrderFlowService::class)->persistValidatedValues($order, [], 'checkout');

    expect(OrderFlowValue::query()->where('order_id', $order->id)->count())->toBe(0);
});

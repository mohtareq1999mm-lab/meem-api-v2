<?php

use App\Traits\ApiResponse;

// Legacy: packages/marvel/src/Traits/ApiResponse.php lines 9-22.

function apiResponder(): object
{
    return new class
    {
        use ApiResponse;
    };
}

it('returns status, message and success without data when data is empty', function () {
    $response = apiResponder()->apiResponse('Created fine', 201);

    expect($response->getStatusCode())->toBe(201)
        ->and($response->getData(true))->toBe([
            'status' => 201,
            'message' => 'Created fine',
            'success' => true,
        ]);
});

it('adds the data key only when data is not empty', function () {
    $response = apiResponder()->apiResponse('All fine here', 200, true, ['id' => 5]);

    expect($response->getData(true))->toBe([
        'status' => 200,
        'message' => 'All fine here',
        'success' => true,
        'data' => ['id' => 5],
    ]);
});

it('reports failure with success false and the given status', function () {
    $response = apiResponder()->apiResponse('Bad input here', 422, false);

    expect($response->getStatusCode())->toBe(422)
        ->and($response->getData(true)['success'])->toBeFalse();
});

it('does not translate a non-string message', function () {
    $response = apiResponder()->apiResponse(['name' => ['required']], 422, false);

    expect($response->getData(true)['message'])->toBe(['name' => ['required']]);
});

it('translates a known message key', function () {
    app()->setLocale('en');

    $response = apiResponder()->apiResponse('too_many_requests', 429, false);

    expect($response->getData(true)['message'])->toBe('Too many requests. Please try again later.');
});

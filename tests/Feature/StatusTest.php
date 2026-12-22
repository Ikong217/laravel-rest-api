<?php

use IkongDev\RestApi\Status\{
    Bad, Conflict, Created, Fail, Forbidden, Missing, NoContent, NotAllowed,
    NotFound, OK, RateLimit, ServerError, Success, Unauthorized, Validation
};

describe('Response status', function () {

    test('has the right code and status', function (string $class, int $code, string $status) {
        $response = new $class();

        expect($response->getCode())->toBe($code)
            ->and($response->obtain()['status'])->toBe($status);
    })->with([
        [Success::class, 200, 'success'],
        [OK::class, 200, 'success'],
        [Created::class, 201, 'success'],
        [NoContent::class, 204, 'success'],
        [Fail::class, 400, 'fail'],
        [Bad::class, 400, 'fail'],
        [Unauthorized::class, 401, 'fail'],
        [Forbidden::class, 403, 'fail'],
        [NotFound::class, 404, 'fail'],
        [Missing::class, 404, 'fail'],
        [NotAllowed::class, 405, 'fail'],
        [Conflict::class, 409, 'fail'],
        [Validation::class, 422, 'fail'],
        [RateLimit::class, 429, 'fail'],
        [ServerError::class, 500, 'fail'],
    ])->skip();

    test('keeps the default message when none is given', function () {
        expect((new Created())->obtain()['message'])->toBe('Created successfully');
    });

    test('puts success payload under data', function () {
        $payload = (new OK(data: ['id' => 1]))->obtain();

        expect($payload['data'])->toBe(['id' => 1])
            ->and($payload)->not->toHaveKey('errors');
    });

    test('puts failure payload under errors', function () {
        $payload = (new Validation(data: ['name' => ['Required']]))->obtain();

        expect($payload['errors'])->toBe(['name' => ['Required']])
            ->and($payload)->not->toHaveKey('data');
    });

    test('can override the code', function () {
        expect((new Fail())->setStatus(418)->getCode())->toBe(418);
    });
});
<?php

use Illuminate\Support\Facades\Route;

describe('Exception Errors', function () {
    beforeEach(function () {
        config()->set('app.debug', false);

        Route::get('api/server-error', fn () => throw new \RuntimeException('Boom'));
        Route::get('api/forbidden', fn () => abort(403));
        Route::get('api/unauthorized', fn () => abort(401));
    });

    it('returns JSON with the right status code', function (string $uri, int $status) {
        $this->get($uri) // plain get(), so there's no JSON Accept header
            ->assertStatus($status)
            ->assertHeader('Content-Type', 'application/json');
    })->with([
        'not found'    => ['api/missing', 404],
        'forbidden'    => ['api/forbidden', 403],
        'unauthorized' => ['api/unauthorized', 401],
        'server error' => ['api/server-error', 500],
    ]);
});
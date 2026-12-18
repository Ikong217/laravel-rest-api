<?php

use IkongDev\RestApi\Tests\Fixtures\ProductController;
use Illuminate\Support\Facades\Route;

beforeEach(function () {
    Route::get('products', [ProductController::class, 'index']);
    Route::get('products/{id}', [ProductController::class, 'show']);
});

it('wraps a plain array in Success', function () {
    $this->getJson('products')
        ->assertOk()
        ->assertJson(['status' => 'success', 'data' => ['a' => 1]]);
});

it('passes route params by name', function () {
    $this->getJson('products/5')
        ->assertOk()
        ->assertJsonPath('data.id', '5');
});
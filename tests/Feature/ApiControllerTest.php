<?php

use IkongDev\RestApi\Tests\Fixtures\ProductController;
use Illuminate\Support\Facades\Route;

beforeEach(function () {
    Route::get('products', [ProductController::class, 'index']);
    Route::get('products/{id}', [ProductController::class, 'show']);
    Route::post('product/store', [ProductController::class,'store']);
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

it('should return created 201', function () {
    $data = [
        'name' => 'Test Product',
        'price' => 50,
    ];

    $this->postJson('product/store', $data)
        ->assertStatus(201)
        ->assertJson([
            'status' => 'success',
            'data' => $data,
        ]);
});
<?php

use App\Models\Product;
use App\Models\User;

beforeEach(function () {
    $this->actingAs(User::factory()->create(), 'sanctum');
});

// ── Index ─────────────────────────────────────────────────────────────────────
it('returns all products', function () {
    Product::factory()->count(2)->create();

    $this->getJson('/api/products')
        ->assertOk()
        ->assertJsonCount(2);
});

// ── Store ─────────────────────────────────────────────────────────────────────
it('creates a product', function () {
    $this->postJson('/api/products', [
        'name'  => 'Widget',
        'price' => 19.99,
        'stock' => 10,
    ])->assertCreated()->assertJsonFragment(['name' => 'Widget', 'stock' => 10]);
});

it('requires name, price and stock', function () {
    $this->postJson('/api/products', [])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['name', 'price', 'stock']);
});

it('rejects negative price', function () {
    $this->postJson('/api/products', ['name' => 'Bad', 'price' => -1, 'stock' => 0])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('price');
});

// ── Show ──────────────────────────────────────────────────────────────────────
it('shows a product', function () {
    $product = Product::factory()->create();

    $this->getJson("/api/products/{$product->id}")
        ->assertOk()
        ->assertJsonFragment(['id' => $product->id]);
});

it('returns 404 for missing product', function () {
    $this->getJson('/api/products/9999')->assertNotFound();
});

// ── Update ────────────────────────────────────────────────────────────────────
it('updates a product stock', function () {
    $product = Product::factory()->create(['stock' => 5]);

    $this->patchJson("/api/products/{$product->id}", ['stock' => 20])
        ->assertOk()
        ->assertJsonFragment(['stock' => 20]);
});

// ── Destroy ───────────────────────────────────────────────────────────────────
it('deletes a product', function () {
    $product = Product::factory()->create();

    $this->deleteJson("/api/products/{$product->id}")->assertOk();
    $this->assertDatabaseMissing('products', ['id' => $product->id]);
});

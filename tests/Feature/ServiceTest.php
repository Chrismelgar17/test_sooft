<?php

use App\Models\Product;
use App\Models\Service;
use App\Models\User;

beforeEach(function () {
    $this->actingAs(User::factory()->create(), 'sanctum');
});

// ── Index ─────────────────────────────────────────────────────────────────────
it('returns all services', function () {
    Service::factory()->count(3)->create();

    $this->getJson('/api/services')
        ->assertOk()
        ->assertJsonCount(3);
});

// ── Store ─────────────────────────────────────────────────────────────────────
it('creates a service without product dependency', function () {
    $this->postJson('/api/services', [
        'name'         => 'Consultation',
        'price'        => 50.00,
        'is_available' => true,
    ])->assertCreated()
      ->assertJsonFragment(['name' => 'Consultation'])
      ->assertJsonFragment(['depends_on_product_id' => null]);
});

it('creates a service with a product dependency', function () {
    $product = Product::factory()->create();

    $this->postJson('/api/services', [
        'name'                  => 'Install',
        'price'                 => 15.00,
        'depends_on_product_id' => $product->id,
    ])->assertCreated()
      ->assertJsonFragment(['depends_on_product_id' => $product->id]);
});

it('rejects a service with non-existent product dependency', function () {
    $this->postJson('/api/services', [
        'name'                  => 'Bad Service',
        'price'                 => 10.00,
        'depends_on_product_id' => 9999,
    ])->assertUnprocessable()
      ->assertJsonValidationErrors('depends_on_product_id');
});

it('requires name and price', function () {
    $this->postJson('/api/services', [])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['name', 'price']);
});

// ── Show ──────────────────────────────────────────────────────────────────────
it('shows a service', function () {
    $service = Service::factory()->create();

    $this->getJson("/api/services/{$service->id}")
        ->assertOk()
        ->assertJsonFragment(['id' => $service->id]);
});

it('returns 404 for missing service', function () {
    $this->getJson('/api/services/9999')->assertNotFound();
});

// ── Update ────────────────────────────────────────────────────────────────────
it('updates a service availability flag', function () {
    $service = Service::factory()->create(['is_available' => true]);

    $this->patchJson("/api/services/{$service->id}", ['is_available' => false])
        ->assertOk()
        ->assertJsonFragment(['is_available' => false]);
});

// ── Destroy ───────────────────────────────────────────────────────────────────
it('deletes a service', function () {
    $service = Service::factory()->create();

    $this->deleteJson("/api/services/{$service->id}")->assertOk();
    $this->assertDatabaseMissing('services', ['id' => $service->id]);
});

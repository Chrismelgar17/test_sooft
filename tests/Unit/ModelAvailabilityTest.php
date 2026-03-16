<?php

use App\Models\Product;
use App\Models\Service;

// ─── Product::isAvailable() ───────────────────────────────────────────────────

test('product with stock > 0 is available', function () {
    $product = new Product(['stock' => 5]);
    expect($product->isAvailable())->toBeTrue();
});

test('product with stock = 0 is not available', function () {
    $product = new Product(['stock' => 0]);
    expect($product->isAvailable())->toBeFalse();
});

// ─── Service::isAvailable() ───────────────────────────────────────────────────

test('service with is_available=true and no dependency is available', function () {
    $service = new Service(['is_available' => true, 'depends_on_product_id' => null]);
    expect($service->isAvailable())->toBeTrue();
});

test('service with is_available=false is never available', function () {
    $service = new Service(['is_available' => false, 'depends_on_product_id' => null]);
    expect($service->isAvailable())->toBeFalse();
});

test('service is unavailable when its product has no stock', function () {
    $product = new Product(['stock' => 0]);
    $service = new Service(['is_available' => true, 'depends_on_product_id' => 1]);
    $service->setRelation('dependsOnProduct', $product);

    expect($service->isAvailable())->toBeFalse();
});

test('service is available when its product has stock', function () {
    $product = new Product(['stock' => 3]);
    $service = new Service(['is_available' => true, 'depends_on_product_id' => 1]);
    $service->setRelation('dependsOnProduct', $product);

    expect($service->isAvailable())->toBeTrue();
});

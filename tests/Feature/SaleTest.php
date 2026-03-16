<?php

use App\Models\Client;
use App\Models\Product;
use App\Models\Sale;
use App\Models\Service;
use App\Models\User;
use Carbon\Carbon;

beforeEach(function () {
    $this->actingAs(User::factory()->create(), 'sanctum');
});

// ─── Helpers ──────────────────────────────────────────────────────────────────

/** Post a sale to the API and return the test response. */
function postSale(int $clientId, array $items, ?string $date = null): \Illuminate\Testing\TestResponse
{
    $payload = ['client_id' => $clientId, 'items' => $items];
    if ($date) {
        $payload['sale_date'] = $date;
    }
    return test()->postJson('/api/sales', $payload);
}

// ─── Basic CRUD ───────────────────────────────────────────────────────────────

it('lists all sales', function () {
    $client  = Client::factory()->create();
    $product = Product::factory()->create(['stock' => 10]);
    postSale($client->id, [['item_type' => 'product', 'item_id' => $product->id, 'quantity' => 1]]);
    postSale($client->id, [['item_type' => 'product', 'item_id' => $product->id, 'quantity' => 1]]);

    $this->getJson('/api/sales')->assertOk()->assertJsonCount(2);
});

it('filters sales by client_id', function () {
    $c1      = Client::factory()->create();
    $c2      = Client::factory()->create();
    $product = Product::factory()->create(['stock' => 10]);
    postSale($c1->id, [['item_type' => 'product', 'item_id' => $product->id, 'quantity' => 1]]);
    postSale($c2->id, [['item_type' => 'product', 'item_id' => $product->id, 'quantity' => 1]]);

    $this->getJson("/api/sales?client_id={$c1->id}")
        ->assertOk()
        ->assertJsonCount(1);
});

it('shows a single sale with items', function () {
    $client  = Client::factory()->create();
    $product = Product::factory()->create(['stock' => 5]);
    $resp    = postSale($client->id, [['item_type' => 'product', 'item_id' => $product->id, 'quantity' => 2]]);
    $id      = $resp->json('id');

    $this->getJson("/api/sales/{$id}")
        ->assertOk()
        ->assertJsonFragment(['id' => $id])
        ->assertJsonPath('items.0.quantity', 2);
});

// ─── Business Rule 1: stock required for products ─────────────────────────────

it('rejects a sale when the product is out of stock', function () {
    $client  = Client::factory()->create();
    $product = Product::factory()->outOfStock()->create();

    postSale($client->id, [['item_type' => 'product', 'item_id' => $product->id, 'quantity' => 1]])
        ->assertUnprocessable()
        ->assertJsonFragment(['error' => "Product \"{$product->name}\" has no stock available."]);
});

it('decrements product stock after a sale', function () {
    $client  = Client::factory()->create();
    $product = Product::factory()->create(['stock' => 5]);

    postSale($client->id, [['item_type' => 'product', 'item_id' => $product->id, 'quantity' => 3]])
        ->assertCreated();

    expect($product->fresh()->stock)->toBe(2);
});

it('rejects when quantity exceeds available stock', function () {
    $client  = Client::factory()->create();
    $product = Product::factory()->create(['stock' => 2]);

    postSale($client->id, [['item_type' => 'product', 'item_id' => $product->id, 'quantity' => 5]])
        ->assertUnprocessable();
});

// ─── Business Rule 2: service availability ────────────────────────────────────

it('rejects a sale when service is_available = false', function () {
    $client  = Client::factory()->create();
    $service = Service::factory()->unavailable()->create();

    postSale($client->id, [['item_type' => 'service', 'item_id' => $service->id, 'quantity' => 1]])
        ->assertUnprocessable()
        ->assertJsonFragment(['error' => "Service \"{$service->name}\" is not available."]);
});

it('rejects a sale when service depends on out-of-stock product', function () {
    $client  = Client::factory()->create();
    $product = Product::factory()->outOfStock()->create();
    $service = Service::factory()->create(['depends_on_product_id' => $product->id]);

    postSale($client->id, [['item_type' => 'service', 'item_id' => $service->id, 'quantity' => 1]])
        ->assertUnprocessable()
        ->assertJsonFragment(['error' => "Service \"{$service->name}\" is not available."]);
});

it('allows a service sale when dependent product has stock', function () {
    $client  = Client::factory()->create();
    $product = Product::factory()->create(['stock' => 3]);
    $service = Service::factory()->create(['depends_on_product_id' => $product->id]);

    postSale($client->id, [['item_type' => 'service', 'item_id' => $service->id, 'quantity' => 1]])
        ->assertCreated();
});

// ─── Business Rule 3: daily_client_sequence ───────────────────────────────────

it('sets daily_client_sequence=1 for first purchase of the day', function () {
    $client  = Client::factory()->create();
    $product = Product::factory()->create(['stock' => 10]);

    $resp = postSale($client->id, [['item_type' => 'product', 'item_id' => $product->id, 'quantity' => 1]]);

    $resp->assertCreated()->assertJsonPath('daily_client_sequence', 1);
});

it('increments daily_client_sequence for each subsequent purchase', function () {
    $client  = Client::factory()->create();
    $product = Product::factory()->create(['stock' => 10]);

    $today = Carbon::today()->toDateString();

    $r1 = postSale($client->id, [['item_type' => 'product', 'item_id' => $product->id, 'quantity' => 1]], $today);
    $r2 = postSale($client->id, [['item_type' => 'product', 'item_id' => $product->id, 'quantity' => 1]], $today);
    $r3 = postSale($client->id, [['item_type' => 'product', 'item_id' => $product->id, 'quantity' => 1]], $today);

    expect($r1->json('daily_client_sequence'))->toBe(1);
    expect($r2->json('daily_client_sequence'))->toBe(2);
    expect($r3->json('daily_client_sequence'))->toBe(3);
});

it('resets daily_client_sequence on a different day', function () {
    $client  = Client::factory()->create();
    $product = Product::factory()->create(['stock' => 10]);

    $yesterday = Carbon::yesterday()->toDateString();
    $today     = Carbon::today()->toDateString();

    postSale($client->id, [['item_type' => 'product', 'item_id' => $product->id, 'quantity' => 1]], $yesterday);
    postSale($client->id, [['item_type' => 'product', 'item_id' => $product->id, 'quantity' => 1]], $yesterday);

    $resp = postSale($client->id, [['item_type' => 'product', 'item_id' => $product->id, 'quantity' => 1]], $today);

    $resp->assertCreated()->assertJsonPath('daily_client_sequence', 1);
});

// ─── Business Rule 4: max 3 distinct clients per product per day ──────────────

it('allows up to 3 distinct clients to buy the same product on one day', function () {
    $product = Product::factory()->create(['stock' => 20]);
    $today   = Carbon::today()->toDateString();
    [$c1, $c2, $c3] = Client::factory()->count(3)->create();

    postSale($c1->id, [['item_type' => 'product', 'item_id' => $product->id, 'quantity' => 1]], $today)->assertCreated();
    postSale($c2->id, [['item_type' => 'product', 'item_id' => $product->id, 'quantity' => 1]], $today)->assertCreated();
    postSale($c3->id, [['item_type' => 'product', 'item_id' => $product->id, 'quantity' => 1]], $today)->assertCreated();
});

it('rejects a 4th distinct client buying the same product on one day', function () {
    $product = Product::factory()->create(['stock' => 20]);
    $today   = Carbon::today()->toDateString();
    [$c1, $c2, $c3, $c4] = Client::factory()->count(4)->create();

    postSale($c1->id, [['item_type' => 'product', 'item_id' => $product->id, 'quantity' => 1]], $today);
    postSale($c2->id, [['item_type' => 'product', 'item_id' => $product->id, 'quantity' => 1]], $today);
    postSale($c3->id, [['item_type' => 'product', 'item_id' => $product->id, 'quantity' => 1]], $today);

    postSale($c4->id, [['item_type' => 'product', 'item_id' => $product->id, 'quantity' => 1]], $today)
        ->assertUnprocessable()
        ->assertJsonPath('error', "Product \"{$product->name}\" has already been sold to 3 different clients today.");
});

it('counts the same client buying twice as only 1 distinct client', function () {
    $product = Product::factory()->create(['stock' => 20]);
    $today   = Carbon::today()->toDateString();
    [$c1, $c2, $c3, $c4] = Client::factory()->count(4)->create();

    // c1 buys product twice => still counts as 1 distinct client
    postSale($c1->id, [['item_type' => 'product', 'item_id' => $product->id, 'quantity' => 1]], $today);
    postSale($c1->id, [['item_type' => 'product', 'item_id' => $product->id, 'quantity' => 1]], $today);

    // c2 and c3 => now 3 distinct clients total
    postSale($c2->id, [['item_type' => 'product', 'item_id' => $product->id, 'quantity' => 1]], $today)->assertCreated();
    postSale($c3->id, [['item_type' => 'product', 'item_id' => $product->id, 'quantity' => 1]], $today)->assertCreated();

    // c4 would be the 4th distinct client => reject
    postSale($c4->id, [['item_type' => 'product', 'item_id' => $product->id, 'quantity' => 1]], $today)
        ->assertUnprocessable();
});

// ─── Mixed sale (product + service) ──────────────────────────────────────────

it('records a sale with both a product and a service', function () {
    $client  = Client::factory()->create();
    $product = Product::factory()->create(['price' => 20.00, 'stock' => 5]);
    $service = Service::factory()->create(['price' => 10.00]);

    $resp = postSale($client->id, [
        ['item_type' => 'product', 'item_id' => $product->id, 'quantity' => 2],
        ['item_type' => 'service', 'item_id' => $service->id, 'quantity' => 1],
    ]);

    $resp->assertCreated()
         ->assertJsonPath('total', 50)   // 2*20 + 1*10
         ->assertJsonCount(2, 'items');
});

// ─── Validation ───────────────────────────────────────────────────────────────

it('requires client_id and items', function () {
    $this->postJson('/api/sales', [])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['client_id', 'items']);
});

it('requires items to be non-empty', function () {
    $client = Client::factory()->create();
    $this->postJson('/api/sales', ['client_id' => $client->id, 'items' => []])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('items');
});

it('rejects invalid item_type', function () {
    $client = Client::factory()->create();
    $this->postJson('/api/sales', [
        'client_id' => $client->id,
        'items'     => [['item_type' => 'invalid', 'item_id' => 1, 'quantity' => 1]],
    ])->assertUnprocessable()
      ->assertJsonValidationErrors('items.0.item_type');
});

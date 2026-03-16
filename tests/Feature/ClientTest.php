<?php

use App\Models\Client;
use App\Models\User;

beforeEach(function () {
    $this->actingAs(User::factory()->create(), 'sanctum');
});

// ── Helpers ───────────────────────────────────────────────────────────────────
function makeClient(array $overrides = []): array
{
    static $i = 0;
    $i++;
    return array_merge([
        'name'  => "Client {$i}",
        'email' => "client{$i}@test.com",
        'phone' => "555-000{$i}",
    ], $overrides);
}

// ── Index ─────────────────────────────────────────────────────────────────────
it('returns all clients', function () {
    Client::factory()->count(3)->create();

    $this->getJson('/api/clients')
        ->assertOk()
        ->assertJsonCount(3);
});

// ── Store ─────────────────────────────────────────────────────────────────────
it('creates a client', function () {
    $data = makeClient();

    $this->postJson('/api/clients', $data)
        ->assertCreated()
        ->assertJsonFragment(['email' => $data['email']]);

    $this->assertDatabaseHas('clients', ['email' => $data['email']]);
});

it('rejects duplicate email', function () {
    $client = Client::factory()->create();

    $this->postJson('/api/clients', ['name' => 'X', 'email' => $client->email])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('email');
});

it('requires name and email to create a client', function () {
    $this->postJson('/api/clients', [])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['name', 'email']);
});

// ── Show ──────────────────────────────────────────────────────────────────────
it('shows a client', function () {
    $client = Client::factory()->create();

    $this->getJson("/api/clients/{$client->id}")
        ->assertOk()
        ->assertJsonFragment(['id' => $client->id]);
});

it('returns 404 for missing client', function () {
    $this->getJson('/api/clients/9999')->assertNotFound();
});

// ── Update ────────────────────────────────────────────────────────────────────
it('updates a client', function () {
    $client = Client::factory()->create();

    $this->putJson("/api/clients/{$client->id}", ['name' => 'Updated'])
        ->assertOk()
        ->assertJsonFragment(['name' => 'Updated']);
});

// ── Destroy ───────────────────────────────────────────────────────────────────
it('deletes a client', function () {
    $client = Client::factory()->create();

    $this->deleteJson("/api/clients/{$client->id}")->assertOk();
    $this->assertDatabaseMissing('clients', ['id' => $client->id]);
});

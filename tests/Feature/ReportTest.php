<?php

use App\Models\Payment;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('can get daily settlement report', function () {
    $date = now()->format('Y-m-d');

    Payment::factory()->create([
        'status' => 'AUTHORIZED',
        'amount' => 10000,
        'created_at' => $date,
    ]);

    Payment::factory()->create([
        'status' => 'CAPTURED',
        'amount' => 20000,
        'created_at' => $date,
    ]);

    Payment::factory()->create([
        'status' => 'CAPTURED',
        'amount' => 15000,
        'created_at' => $date,
    ]);

    $response = $this->getJson("/api/v1/reports/daily-settlement?date={$date}");

    $response->assertStatus(200)
        ->assertJsonStructure([
            'success',
            'data' => [
                'date',
                'settlements',
            ],
        ]);

    expect($response->json('data.date'))->toBe($date);
    expect($response->json('data.settlements'))->toBeArray();
});

test('daily settlement requires date parameter', function () {
    $response = $this->getJson('/api/v1/reports/daily-settlement');

    $response->assertStatus(400);
});

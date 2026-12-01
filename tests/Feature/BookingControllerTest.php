<?php

namespace Tests\Feature;

use Tests\TestCase;
use Illuminate\Support\Facades\DB;
use Mockery;

class BookingControllerTest extends TestCase
{
    protected function tearDown(): void
    {
        Mockery::close();
        parent::tearDown();
    }

    /**
     * Test GET /api/v1/booking/slots returns available booking time slots.
     */
    public function test_get_booking_slots_returns_available_slots(): void
    {
        $response = $this->withoutMiddleware()->getJson('/api/v1/booking/slots?date=2026-10-10');

        $response->assertStatus(200)
            ->assertJsonCount(4)
            ->assertJson([
                ['time' => '08:00', 'available' => true],
                ['time' => '10:00', 'available' => true],
                ['time' => '12:00', 'available' => true],
                ['time' => '14:00', 'available' => true],
            ]);
    }

    /**
     * Test POST /api/v1/booking creates a new booking.
     */
    public function test_post_booking_creates_job(): void
    {
        $payload = [
            'tenantId' => 'tenant-uuid-1111',
            'customerId' => 'customer-uuid-2222',
            'propertyId' => 'property-uuid-3333',
            'date' => '2026-10-15',
            'time' => '10:00',
        ];

        DB::shouldReceive('selectOne')
            ->once()
            ->andReturn((object) ['is_repeat' => true]);

        DB::shouldReceive('statement')
            ->once()
            ->with(
                Mockery::on(fn($query) => str_contains($query, 'INSERT INTO jobs')),
                Mockery::on(function ($bindings) use ($payload) {
                    return $bindings[0] === $payload['tenantId']
                        && $bindings[1] === $payload['customerId']
                        && $bindings[2] === $payload['propertyId']
                        && $bindings[3] === 'scheduled';
                })
            )
            ->andReturn(true);

        $response = $this->withoutMiddleware()->postJson('/api/v1/booking', $payload);

        $response->assertStatus(201)
            ->assertJson(['status' => 'booked', 'jobStatus' => 'scheduled', 'autoApproved' => true]);
    }

    public function test_post_booking_creates_draft_for_new_customer(): void
    {
        $payload = [
            'tenantId' => 'tenant-uuid-1111',
            'customerId' => 'customer-new-9999',
            'propertyId' => 'property-uuid-3333',
            'date' => '2026-10-15',
            'time' => '10:00',
        ];

        DB::shouldReceive('selectOne')
            ->once()
            ->andReturn((object) ['is_repeat' => false]);

        DB::shouldReceive('statement')
            ->once()
            ->with(
                Mockery::on(fn($query) => str_contains($query, 'INSERT INTO jobs')),
                Mockery::on(fn($bindings) => $bindings[3] === 'draft')
            )
            ->andReturn(true);

        $response = $this->withoutMiddleware()->postJson('/api/v1/booking', $payload);

        $response->assertStatus(201)
            ->assertJson(['status' => 'booked', 'jobStatus' => 'draft', 'autoApproved' => false]);
    }
}

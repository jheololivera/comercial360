<?php

namespace Tests\Feature;

// use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class HealthTest extends TestCase
{
    /**
     * A basic test example.
     */
    public function test_health_returns_json(): void
    {
        $this->getJson('/api/health')
            ->assertOk()
            ->assertExactJson(['status' => 'ok']);
    }

    public function test_health_cors_is_limited_to_configured_origins(): void
    {
        config(['cors.allowed_origins' => [
            'http://127.0.0.1:5173',
            'https://frontend.example',
        ]]);

        $this->getJson('/api/health', ['Origin' => 'http://127.0.0.1:5173'])
            ->assertHeader('Access-Control-Allow-Origin', 'http://127.0.0.1:5173');

        $this->getJson('/api/health', ['Origin' => 'https://otro.example'])
            ->assertHeaderMissing('Access-Control-Allow-Origin');
    }
}

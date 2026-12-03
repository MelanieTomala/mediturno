<?php

namespace Tests\Feature;

use App\Exceptions\BusinessRuleException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class ApiInfrastructureTest extends TestCase
{
    public function test_health_endpoint_returns_ecuador_timezone(): void
    {
        $response = $this->get('/api/v1/health');

        $response
            ->assertOk()
            ->assertJson([
                'status' => 'ok',
                'app' => 'MediTurno',
                'timezone' => 'America/Guayaquil',
            ]);

        $this->assertStringEndsWith('-05:00', $response->json('time'));
    }

    public function test_unknown_api_route_returns_uniform_404_json_without_accept_header(): void
    {
        $response = $this->get('/api/v1/does-not-exist');

        $response
            ->assertNotFound()
            ->assertJson([
                'message' => 'Resource not found.',
                'code' => 'NOT_FOUND',
            ]);
    }

    public function test_business_rule_conflict_renders_409_with_extra_payload(): void
    {
        Route::middleware('api')->get('/api/v1/_test/conflict', function () {
            throw BusinessRuleException::conflict(
                'Slot already taken.',
                'SLOT_TAKEN',
                ['conflicts' => [['id' => 10]]],
            );
        });

        $this->get('/api/v1/_test/conflict')
            ->assertStatus(409)
            ->assertJson([
                'message' => 'Slot already taken.',
                'code' => 'SLOT_TAKEN',
                'conflicts' => [['id' => 10]],
            ]);
    }

    public function test_validation_error_renders_uniform_422_payload(): void
    {
        Route::middleware('api')->post('/api/v1/_test/validate', function (Request $request) {
            $request->validate(['email' => ['required', 'email']]);

            return response()->json(['ok' => true]);
        });

        $this->post('/api/v1/_test/validate', ['email' => 'not-an-email'])
            ->assertStatus(422)
            ->assertJsonPath('code', 'VALIDATION_ERROR')
            ->assertJsonStructure(['message', 'code', 'errors' => ['email']]);
    }
}

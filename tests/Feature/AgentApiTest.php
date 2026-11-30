<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Http\Controllers\Api\V1\ReferenceController;
use App\Models\User;
use App\Support\AgentApi\Abilities;
use App\Support\OpenApiDocument;
use Illuminate\Support\Facades\DB;
use Tests\Support\AgentApiTestCase;

class AgentApiTest extends AgentApiTestCase
{
    public function test_bearer_is_required_even_without_accept_header_and_tokens_are_scoped_and_revocable(): void
    {
        $this->get('/api/v1/orders')->assertUnauthorized();
        $this->api('GET', 'orders')->assertOk();
        $readToken = $this->agent->createToken('read', ['orders:read'], now()->addDay());
        $this->token = $readToken->plainTextToken;
        $this->api('POST', 'orders', $this->payload(), ['Idempotency-Key' => 'request-0001'])->assertStatus(405);
        $readToken->accessToken->delete();
        $this->api('GET', 'orders')->assertUnauthorized();
        $this->token = $this->agent->createToken('expired', ['orders:read'], now()->subMinute())->plainTextToken;
        $this->api('GET', 'orders')->assertUnauthorized();
        $this->token = $this->agent->createToken('valid', ['orders:read'], now()->addDay())->plainTextToken;
        $this->agent->update(['is_active' => false]);
        $this->api('GET', 'orders')->assertForbidden();
    }

    public function test_only_developer_can_manage_agents_even_if_other_role_is_admin(): void
    {
        foreach ([UserRole::MANAGER, UserRole::LOGISTIC, UserRole::DRIVER] as $role) {
            $this->actingAs(User::factory()->make(['id' => 1, 'role' => $role, 'is_admin' => true, 'email_verified_at' => now()]), 'web');
            $this->get('/dev/agents')->assertForbidden();
            $this->post('/dev/agents/'.$this->agent->id.'/tokens', ['name' => 'no', 'days' => 90, 'abilities' => ['orders:read']])->assertForbidden();
        }
        $this->actingAs(User::factory()->make(['id' => 1, 'role' => UserRole::DEVELOPER, 'is_admin' => false, 'email_verified_at' => now()]), 'web');
        $this->get('/dev/agents')->assertOk();
        $issued = $this->postJson('/dev/agents/'.$this->agent->id.'/tokens', ['name' => 'yes', 'days' => 90, 'abilities' => ['orders:read']])->assertCreated()->assertHeader('Cache-Control', 'no-store, private');
        $plain = $issued->json('token');
        $stored = $this->agent->tokens()->orderByDesc('id')->first();
        $this->assertNotSame($plain, $stored->token);
        $this->assertNotNull($stored->expires_at);
        $this->delete('/dev/agents/'.$this->agent->id.'/tokens/'.$stored->id)->assertRedirect();
        $this->assertDatabaseMissing('personal_access_tokens', ['id' => $stored->id]);
    }

    public function test_browser_session_does_not_authenticate_agent_api_and_token_does_not_authenticate_web(): void
    {
        $this->withHeader('Authorization', 'Bearer '.$this->token)->get('/dev/agents')->assertRedirect('/login');
        $this->flushHeaders();
        $this->actingAs(User::factory()->make(['id' => 1, 'role' => UserRole::DEVELOPER, 'is_admin' => false, 'email_verified_at' => now()]), 'web');
        $this->getJson('/api/v1/orders')->assertUnauthorized();
    }

    public function test_dedicated_cer_read_permission_is_searchable_and_does_not_grant_other_access(): void
    {
        $doc = app(OpenApiDocument::class)->build();
        $this->assertSame('cer-codes:read', $doc['paths']['/api/v1/cer-codes']['get']['x-required-ability']);
        $this->assertArrayHasKey('/api/v1/cer-codes/{cerCode}', $doc['paths']);
        $this->getJson('/api/v1/cer-codes')->assertUnauthorized();
        $this->agent->update(['abilities' => ['cer-codes:read']]);
        $this->token = $this->agent->createToken('cer-only', ['cer-codes:read'], now()->addDay())->plainTextToken;
        DB::table('cer_codes')->where('id', 1)->update(['code' => '17 04 05']);
        $this->api('GET', 'cer-codes?search=170405')->assertOk()->assertJsonPath('total', 1)->assertJsonPath('data.0.code', '17 04 05')->assertJsonPath('data.0.is_dangerous', false);
        $this->api('GET', 'cer-codes?search=ferro')->assertOk()->assertJsonPath('total', 1);
        $this->api('GET', 'cer-codes/1')->assertOk()->assertJsonPath('data.id', 1);
        $this->api('GET', 'cer-codes/999')->assertNotFound();
        $this->api('GET', 'orders')->assertForbidden();
        $this->api('GET', 'references/customers')->assertForbidden();
        $this->api('POST', 'cer-codes', ['code' => '150101'])->assertStatus(405);
        DB::table('cer_codes')->where('id', 1)->update(['deleted_at' => now()]);
        $this->api('GET', 'cer-codes/1')->assertNotFound();
    }

    public function test_removed_operational_writes_have_no_route_and_no_ability(): void
    {
        foreach (['POST orders', 'PATCH orders/1', 'POST orders/1/items', 'PATCH orders/1/items/1', 'DELETE orders/1/items/1', 'POST journeys', 'PATCH journeys/1'] as $entry) {
            [$method,$path] = explode(' ', $entry);
            $this->api($method, $path, [], ['Idempotency-Key' => 'removed-write'])->assertStatus(405);
        }
        $this->assertArrayNotHasKey('orders:create', Abilities::ALL);
        foreach (array_keys(ReferenceController::SOURCES) as $resource) {
            $this->api('GET', 'references/'.$resource)->assertOk();
        }
        $this->agent->update(['abilities' => ['orders:read']]);
        $this->api('GET', 'order-drafts')->assertForbidden();
        $this->api('GET', 'orders')->assertOk();
    }

    public function test_openapi_exposes_intake_without_operational_writes(): void
    {
        $doc = app(OpenApiDocument::class)->build();
        $this->assertSame('2.0.0', $doc['info']['version']);
        $this->assertArrayNotHasKey('post', $doc['paths']['/api/v1/orders']);
        $this->assertArrayNotHasKey('patch', $doc['paths']['/api/v1/journeys/{journey}']);
        $this->assertSame('drafts:write', $doc['paths']['/api/v1/order-drafts']['post']['x-required-ability']);
        $this->assertSame([['agentBearer' => []]], $doc['paths']['/api/v1/order-intake/submissions']['post']['security']);
        $this->assertSame([['sessionCookie' => []]], $doc['paths']['/api/orders/{order}/generate-documents']['post']['security']);
    }

    public function test_deprecated_agent_grants_do_not_break_settings_or_new_read_tokens(): void
    {
        $legacy = ['orders:read', 'orders:create', 'journeys:update'];
        $this->agent->update(['abilities' => $legacy]);
        $this->actingAs(User::factory()->make(['id' => 1, 'role' => UserRole::DEVELOPER, 'is_admin' => false, 'email_verified_at' => now()]), 'web');
        $this->get('/dev/agents', ['X-Inertia' => 'true'])->assertOk()->assertJsonPath('props.agents.0.abilities', ['orders:read']);
        $this->assertSame($legacy, $this->agent->fresh()->abilities);
        $this->postJson('/dev/agents/'.$this->agent->id.'/tokens', ['name' => 'read-after-upgrade', 'days' => 90, 'abilities' => ['orders:read']])->assertCreated();
    }
}

<?php

namespace Tests\Support;

use App\Http\Middleware\HandleInertiaRequests;
use App\Models\Agent;
use App\Support\AgentApi\Abilities;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Inertia\Middleware;
use Laravel\Sanctum\Sanctum;

abstract class AgentApiTestCase extends JourneyExecutionTestCase
{
    protected Agent $agent;

    protected string $token;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware([HandleInertiaRequests::class, Middleware::class]);
        (require database_path('migrations/2026_11_20_180000_create_agent_api_tables.php'))->up();
        Schema::table('orders', function (Blueprint $t) {
            $t->boolean('is_urgent')->default(false);
            $t->dateTime('requested_at')->nullable();
            $t->dateTime('expected_withdraw_at')->nullable();
            $t->dateTime('fixed_withdraw_at')->nullable();
        });
        Schema::table('order_items', function (Blueprint $t) {
            $t->integer('updated_by_user_id')->nullable();
            foreach (['adr', 'has_adr', 'is_adr_total', 'adr_totale', 'has_adr_total_exemption', 'adr_esenzione_totale', 'has_adr_partial_exemption', 'adr_esenzione_parziale'] as $field) {
                $t->boolean($field)->nullable();
            }
            foreach (['adr_un_code', 'adr_hp', 'adr_lot_code', 'adr_lotto', 'adr_volume', 'custom_l_cm', 'custom_w_cm', 'custom_h_cm'] as $field) {
                $t->string($field)->nullable();
            }
        });
        Schema::table('journeys', function (Blueprint $t) {
            $t->integer('logistics_user_id')->nullable();
            $t->integer('vehicle_cargo_id')->nullable();
            $t->integer('trailer_cargo_id')->nullable();
        });
        Schema::table('vehicles', function (Blueprint $t) {
            $t->string('type')->default('motrice');
            $t->boolean('has_trailer')->default(true);
        });
        Schema::table('cargos', function (Blueprint $t) {
            $t->boolean('is_long')->default(false);
        });
        Schema::table('journey_stops', function (Blueprint $t) {
            $t->integer('customer_visit_index')->nullable();
            $t->decimal('location_lat', 10, 7)->nullable();
            $t->decimal('location_lng', 10, 7)->nullable();
        });
        Schema::create('order_counters', function (Blueprint $t) {
            $t->integer('year')->primary();
            $t->integer('counter');
            $t->timestamps();
        });
        DB::table('customers')->where('id', 1)->update(['seller_id' => 1]);
        DB::table('users')->where('id', 1)->update(['user_code' => 'TEST']);
        DB::table('vehicles')->insert(['id' => 1, 'name' => 'Motrice']);
        DB::table('cargos')->insert(['id' => 1, 'name' => 'Corto']);
        DB::table('warehouses')->insert(['id' => 1, 'name' => 'Magazzino']);
        DB::table('holders')->insert(['id' => 2, 'name' => 'Cassa standard']);
        $this->agent = Agent::create(['name' => 'Test agent', 'slug' => 'test-agent', 'is_active' => true, 'abilities' => array_keys(Abilities::ALL)]);
        $this->token = $this->agent->createToken('test', $this->agent->abilities, now()->addDay())->plainTextToken;
    }

    protected function api(string $method, string $path, array $data = [], array $headers = [])
    {
        // Sanctum's request guard must not retain a previously resolved token between test requests.
        app('auth')->forgetGuards();

        return $this->json($method, '/api/v1/'.$path, $data, ['Authorization' => 'Bearer '.$this->token] + $headers);
    }

    protected function payload(): array
    {
        return ['customer_id' => 1, 'site_id' => 1, 'is_urgent' => false, 'requested_at' => '2026-11-20 10:00:00', 'expected_withdraw_at' => '2026-11-21 10:00:00',
            'items' => [['cer_code_id' => 1, 'is_bulk' => false, 'holder_id' => 2, 'holder_quantity' => 3, 'description' => 'Ferro', 'weight_declared' => 100, 'warehouse_id' => 1]], 'holders' => []];
    }
}

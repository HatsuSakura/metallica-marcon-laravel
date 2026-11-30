<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\Agent;
use App\Models\Order;
use App\Models\OrderDraft;
use App\Models\OrderSubmission;
use App\Models\User;
use App\Services\OrderIntake\IntakePayload;
use App\Services\OrderIntake\IntakeService;
use App\Support\AgentApi\Abilities;
use App\Support\AgentApi\Representation;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Support\AgentApiTestCase;

class OrderIntakeTest extends AgentApiTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        (require database_path('migrations/2026_11_30_120000_create_order_intake_tables.php'))->up();
    }

    private function createDraft(array $data = []): array
    {
        return $this->api('POST', 'order-drafts', ['source_reference' => 'mail-1', 'data' => $data], ['Idempotency-Key' => 'draft-create-1'])->assertCreated()->json('data');
    }

    private function actor(): User
    {
        return User::factory()->make(['id' => 1, 'role' => UserRole::LOGISTIC, 'is_admin' => false, 'email_verified_at' => now()]);
    }

    private function human(string $method, string $path, array $data = [], ?User $user = null)
    {
        Auth::forgetGuards();
        Auth::shouldUse('web');
        $this->actingAs($user ?? $this->actor(), 'web');

        return $this->json($method, $path, $data);
    }

    private function standalone(): Order
    {
        DB::table('orders')->where('id', 1)->update(['journey_id' => null, 'is_urgent' => false, 'requested_at' => '2026-11-30 10:00:00', 'expected_withdraw_at' => '2026-12-01 10:00:00']);
        DB::table('order_holders')->where('order_id', 1)->update(['filled_holders_count' => 6, 'empty_holders_count' => 0]);
        DB::table('order_items')->where('id', 1)->update(['warehouse_id' => 1, 'holder_id' => 2]);

        return Order::findOrFail(1);
    }

    private function submit(array $changes, ?string $base = null): array
    {
        $order = $this->standalone();

        return $this->api('POST', 'order-intake/submissions', ['order_id' => 1, 'base_order_version' => $base ?? app(Representation::class)->order($order)['version'], 'source_reference' => 'mail-2', 'changes' => $changes], ['Idempotency-Key' => 'submission-create-1'])->assertCreated()->json('data');
    }

    private function change(string $id = 'c1', int $qty = 3): array
    {
        return ['id' => $id, 'operation' => 'update_item', 'target' => ['order_item_id' => 1], 'base' => ['holder_quantity' => 6], 'values' => ['holder_quantity' => $qty]];
    }

    public function test_incomplete_draft_returns_full_object_and_retries_do_not_duplicate_notifications(): void
    {
        DB::table('users')->insert(['id' => 2, 'name' => 'Logistica', 'role' => 'logistic']);
        $data = ['items' => [['client_row_ref' => 'row-a', 'description' => 'scarti', 'holder_quantity' => 3, 'cer_code_id' => null]]];
        $draft = $this->createDraft($data);
        $this->assertNull($draft['order_id']);
        $this->assertFalse($draft['validation']['complete']);
        $this->assertSame(2, Order::count());
        $this->api('POST', 'order-drafts', ['source_reference' => 'mail-1', 'data' => $data], ['Idempotency-Key' => 'draft-create-1'])->assertCreated()->assertHeader('Idempotency-Replayed', 'true');
        $this->assertSame(1, OrderDraft::count());
        $this->assertDatabaseCount('notifications', 1);
        $this->assertDatabaseHas('notifications', ['notifiable_id' => 2, 'type' => 'order-intake-update']);
        $this->api('POST', 'order-drafts', ['source_reference' => 'different', 'data' => $data], ['Idempotency-Key' => 'draft-create-1'])->assertConflict();
    }

    public function test_followup_patch_preserves_unknown_fields_and_deletes_quantity_zero(): void
    {
        $draft = $this->createDraft(['items' => [['client_row_ref' => 'row-a', 'description' => 'scarti', 'holder_quantity' => 3]]]);
        $payload = ['source_reference' => 'mail-2', 'changes' => [['id' => 'a', 'operation' => 'update_item', 'target' => ['row_ref' => 'row-a'], 'values' => ['holder_quantity' => 5, 'description' => null]]]];
        $this->api('PATCH', 'order-drafts/'.$draft['id'], $payload, ['Idempotency-Key' => 'patch-001'])->assertStatus(428);
        $saved = $this->api('PATCH', 'order-drafts/'.$draft['id'], $payload, ['Idempotency-Key' => 'patch-001', 'If-Match' => '"1"'])->assertOk()->assertJsonPath('data.payload.items.0.description', 'scarti')->assertJsonPath('data.payload.items.0.holder_quantity', 5)->json('data');
        $payload['changes'][0]['values'] = ['holder_quantity' => 0];
        $this->api('PATCH', 'order-drafts/'.$draft['id'], $payload, ['Idempotency-Key' => 'patch-002', 'If-Match' => '1'])->assertConflict()->assertJsonPath('code', 'version_conflict');
        $this->api('PATCH', 'order-drafts/'.$draft['id'], $payload, ['Idempotency-Key' => 'patch-002', 'If-Match' => (string) $saved['version']])->assertOk()->assertJsonPath('data.payload.items', []);
        $this->assertSame(2, Order::count());
    }

    public function test_human_corrections_are_protected_and_failed_patch_is_atomic(): void
    {
        $draft = $this->createDraft(['notes' => 'original', 'items' => [['client_row_ref' => 'a', 'holder_quantity' => 3]]]);
        $data = $draft['payload'];
        $data['notes'] = 'telefonata';
        app(IntakeService::class)->saveDraft(OrderDraft::find($draft['id']), $this->actor(), ['version' => 1, 'data' => $data]);
        $this->api('PATCH', 'order-drafts/'.$draft['id'], ['source_reference' => 'mail-3', 'changes' => [['id' => 'x', 'operation' => 'update_item', 'target' => ['row_ref' => 'a'], 'values' => ['holder_quantity' => 9]], ['id' => 'y', 'operation' => 'update_order', 'values' => ['notes' => 'AI overwrite']]]], ['Idempotency-Key' => 'human-conflict', 'If-Match' => '2'])->assertConflict()->assertJsonPath('code', 'human_field_conflict');
        $this->assertSame(3, OrderDraft::find($draft['id'])->payload['items'][0]['holder_quantity']);
        $this->assertSame('telefonata', OrderDraft::find($draft['id'])->payload['notes']);
    }

    public function test_promotion_validates_mandatory_fields_is_atomic_and_agent_fallback_is_specific(): void
    {
        $draft = $this->createDraft(['customer_id' => 1]);
        $this->human('PUT', '/order-intake/drafts/'.$draft['id'], ['version' => 1, 'data' => $draft['payload'], 'promote' => true])->assertUnprocessable();
        $this->assertNull(OrderDraft::find($draft['id'])->order_id);
        $this->assertSame(2, Order::count());
        $full = $this->payload();
        $full['items'][0]['client_row_ref'] = 'a';
        $this->human('PUT', '/order-intake/drafts/'.$draft['id'], ['version' => 1, 'data' => $full, 'promote' => true])->assertRedirect();
        $promoted = OrderDraft::find($draft['id']);
        $this->assertNotNull($promoted->order_id);
        $this->assertSame(3, Order::count());
        $this->api('GET', 'order-drafts/'.$draft['id'])->assertOk()->assertJsonPath('data.order_id', $promoted->order_id);
        $this->api('PATCH', 'order-drafts/'.$draft['id'], ['source_reference' => 'mail-3', 'changes' => [['id' => 'n', 'operation' => 'update_order', 'values' => ['notes' => 'new']]]], ['Idempotency-Key' => 'after-promotion', 'If-Match' => '1'])->assertConflict()->assertJsonPath('code', 'draft_promoted');
        $this->human('PUT', '/order-intake/drafts/'.$draft['id'], ['version' => 2, 'data' => $full, 'promote' => true])->assertConflict();
        $this->assertSame(3, Order::count());
    }

    public function test_submission_on_outdated_base_is_persisted_but_requires_explicit_reconciliation(): void
    {
        $proposal = $this->submit([$this->change()], str_repeat('a', 64));
        $this->assertSame(6, (int) DB::table('order_items')->where('id', 1)->value('holder_quantity'));
        $current = app(Representation::class)->order(Order::find(1));
        $input = ['version' => 1, 'current_order_version' => $current['version'], 'decisions' => ['c1' => ['decision' => 'accept']]];
        $this->human('PUT', '/order-intake/submissions/'.$proposal['id'], $input)->assertConflict()->assertJsonPath('code', 'reconciliation_required');
        $this->human('PUT', '/order-intake/submissions/'.$proposal['id'], $input + ['reconciled' => true])->assertRedirect();
        $this->assertSame(3, (int) DB::table('order_items')->where('id', 1)->value('holder_quantity'));
    }

    public function test_decisions_are_atomic_and_incomplete_addition_stays_pending_without_phantom_item(): void
    {
        $proposal = $this->submit([$this->change(), ['id' => 'incomplete', 'operation' => 'add_item', 'values' => ['description' => 'scarti', 'holder_quantity' => 3, 'cer_code_id' => null]]]);
        $input = ['version' => 1, 'current_order_version' => app(Representation::class)->order(Order::find(1))['version'], 'decisions' => ['c1' => ['decision' => 'accept'], 'incomplete' => ['decision' => 'accept']]];
        $this->human('PUT', '/order-intake/submissions/'.$proposal['id'], $input)->assertUnprocessable();
        $this->assertSame(6, (int) DB::table('order_items')->where('id', 1)->value('holder_quantity'));
        $this->assertDatabaseCount('order_items', 2);
        $input['decisions']['incomplete']['decision'] = 'pending';
        $this->human('PUT', '/order-intake/submissions/'.$proposal['id'], $input)->assertRedirect();
        $this->assertSame('pending', OrderSubmission::find($proposal['id'])->status);
        $this->assertSame(3, (int) DB::table('order_items')->where('id', 1)->value('holder_quantity'));
    }

    public function test_group_is_indivisible_zero_quantity_removes_row_and_rejection_preserves_other_changes(): void
    {
        $remove = $this->change('reduce', 0);
        $remove['group_id'] = 'replace';
        $add = ['id' => 'new', 'group_id' => 'replace', 'operation' => 'add_item', 'values' => $this->payload()['items'][0]];
        $proposal = $this->submit([$remove, $add, ['id' => 'note', 'operation' => 'update_order', 'values' => ['notes' => 'AI']]]);
        $input = ['version' => 1, 'current_order_version' => app(Representation::class)->order(Order::find(1))['version'], 'decisions' => ['reduce' => ['decision' => 'accept']]];
        $this->human('PUT', '/order-intake/submissions/'.$proposal['id'], $input)->assertUnprocessable();
        $input['decisions'] = ['replace' => ['decision' => 'accept'], 'note' => ['decision' => 'reject']];
        $this->human('PUT', '/order-intake/submissions/'.$proposal['id'], $input)->assertRedirect();
        $this->assertNotNull(DB::table('order_items')->where('id', 1)->value('deleted_at'));
        $this->assertSame(1, Order::find(1)->items()->count());
        $this->assertNull(Order::find(1)->notes);
        $this->assertSame('handled', OrderSubmission::find($proposal['id'])->status);
        $this->human('PUT', '/order-intake/submissions/'.$proposal['id'], $input)->assertConflict();
    }

    public function test_parallel_phone_edits_survive_delta_and_current_version_race_is_blocked(): void
    {
        $proposal = $this->submit([$this->change()]);
        $old = app(Representation::class)->order(Order::find(1))['version'];
        DB::table('orders')->where('id', 1)->update(['notes' => 'Telefonata: aggiunto bancale carta']);
        $input = ['version' => 1, 'current_order_version' => $old, 'reconciled' => true, 'decisions' => ['c1' => ['decision' => 'accept']]];
        $this->human('PUT', '/order-intake/submissions/'.$proposal['id'], $input)->assertConflict()->assertJsonPath('code', 'order_changed');
        $input['current_order_version'] = app(Representation::class)->order(Order::find(1))['version'];
        $this->human('PUT', '/order-intake/submissions/'.$proposal['id'], $input)->assertRedirect();
        $this->assertSame('Telefonata: aggiunto bancale carta', Order::find(1)->notes);
    }

    public function test_review_save_does_not_apply_and_agent_cannot_confirm_even_with_all_abilities(): void
    {
        $proposal = $this->submit([$this->change()]);
        $input = ['version' => 1, 'save_only' => true, 'decisions' => ['c1' => ['decision' => 'accept']]];
        $this->human('PUT', '/order-intake/submissions/'.$proposal['id'], $input)->assertRedirect();
        $this->assertSame(6, (int) DB::table('order_items')->where('id', 1)->value('holder_quantity'));
        $this->api('GET', 'order-intake/submissions/'.$proposal['id'])->assertOk()->assertJsonPath('data.review.c1.decision', 'accept');
        Auth::forgetGuards();
        Auth::shouldUse('web');
        $this->withHeader('Authorization', 'Bearer '.$this->token)->putJson('/order-intake/submissions/'.$proposal['id'], $input)->assertUnauthorized();
    }

    public function test_wrong_roles_and_other_agent_cannot_access_intake(): void
    {
        $draft = $this->createDraft();
        $driver = User::factory()->make(['id' => 1, 'role' => UserRole::DRIVER, 'is_admin' => false, 'email_verified_at' => now()]);
        $this->human('GET', '/order-intake', [], $driver)->assertForbidden();
        $this->human('PUT', '/order-intake/drafts/'.$draft['id'], ['version' => 1, 'data' => []], $driver)->assertForbidden();
        $other = Agent::create(['name' => 'other', 'slug' => 'other', 'is_active' => true, 'abilities' => array_keys(Abilities::ALL)]);
        $this->token = $other->createToken('test', $other->abilities, now()->addDay())->plainTextToken;
        $this->api('GET', 'order-drafts/'.$draft['id'])->assertNotFound();
    }

    public function test_injection_negative_quantities_and_cross_order_targets_are_rejected(): void
    {
        $this->api('POST', 'order-drafts', ['source_reference' => 'mail', 'data' => ['status' => 'promoted']], ['Idempotency-Key' => 'bad-create-1'])->assertUnprocessable();
        $this->api('POST', 'order-drafts', ['source_reference' => 'mail', 'data' => ['items' => [['holder_quantity' => -1]]]], ['Idempotency-Key' => 'bad-create-2'])->assertUnprocessable();
        $this->standalone();
        $this->api('POST', 'order-intake/submissions', ['order_id' => 1, 'base_order_version' => str_repeat('a', 64), 'source_reference' => 'mail', 'changes' => [['id' => 'wrong', 'operation' => 'remove_item', 'target' => ['order_item_id' => 2]]]], ['Idempotency-Key' => 'wrong-order'])->assertUnprocessable();
    }

    public function test_started_or_closed_journey_cannot_mutate_original_order(): void
    {
        $proposal = $this->submit([$this->change()]);
        DB::table('orders')->where('id', 1)->update(['journey_id' => 1]);
        foreach (['attivo', 'chiuso'] as $status) {
            DB::table('journeys')->where('id', 1)->update(['status' => $status]);
            $this->human('PUT', '/order-intake/submissions/'.$proposal['id'], ['version' => 1, 'current_order_version' => app(Representation::class)->order(Order::find(1))['version'], 'reconciled' => true, 'decisions' => ['c1' => ['decision' => 'accept']]])->assertConflict();
            $this->assertSame(6, (int) DB::table('order_items')->where('id', 1)->value('holder_quantity'));
        }
    }

    public function test_whole_assigned_journey_capacity_is_checked_and_failure_rolls_back_order(): void
    {
        Schema::table('vehicles', function ($t) {
            $t->integer('load_capacity')->nullable();
        });
        Schema::table('cargos', function ($t) {
            $t->integer('spazi_bancale')->nullable();
            $t->integer('spazi_casse')->nullable();
        });
        DB::table('vehicles')->where('id', 1)->update(['load_capacity' => 1000]);
        DB::table('cargos')->where('id', 1)->update(['spazi_bancale' => 10, 'spazi_casse' => 10]);
        DB::table('journeys')->where('id', 1)->update(['vehicle_id' => 1, 'vehicle_cargo_id' => 1]);
        DB::table('orders')->update(['cargo_location' => 'vehicle']);
        DB::table('order_items')->update(['holder_id' => 2, 'warehouse_id' => 1]);
        $proposal = $this->submit([$this->change('capacity', 8)]);
        DB::table('orders')->where('id', 1)->update(['journey_id' => 1]);
        $input = ['version' => 1, 'current_order_version' => app(Representation::class)->order(Order::find(1))['version'], 'reconciled' => true, 'decisions' => ['capacity' => ['decision' => 'accept']]];
        $this->human('PUT', '/order-intake/submissions/'.$proposal['id'], $input)->assertUnprocessable()->assertJsonValidationErrors('journey');
        $this->assertSame(6, (int) DB::table('order_items')->where('id', 1)->value('holder_quantity'));
        $input['decisions']['capacity'] = ['decision' => 'correct', 'values' => ['capacity' => ['holder_quantity' => 3]]];
        $this->human('PUT', '/order-intake/submissions/'.$proposal['id'], $input)->assertRedirect();
        $this->assertSame(3, (int) DB::table('order_items')->where('id', 1)->value('holder_quantity'));
    }

    public function test_logistics_screens_are_reachable_and_promoted_notification_links_remain_valid(): void
    {
        $draft = $this->createDraft(['customer_id' => 1, 'site_id' => 1]);
        Auth::forgetGuards();
        Auth::shouldUse('web');
        $this->actingAs($this->actor(), 'web');
        $this->get('/order-intake', ['X-Inertia' => 'true'])->assertOk()->assertJsonPath('component', 'OrderIntake/Index')->assertJsonPath('props.counts.drafts', 1);
        $this->get('/order-intake/drafts/'.$draft['id'], ['X-Inertia' => 'true'])->assertOk()->assertJsonPath('component', 'OrderIntake/Draft')->assertJsonPath('props.selectedSite.id', 1)->assertJsonPath('props.requirements.header.0', 'customer_id');
        $this->getJson('/order-intake/site-context/1')->assertOk()->assertJsonPath('site.customer.id', 1);
        $this->getJson('/order-intake/drafts/'.$draft['id'])->assertOk()->assertJsonPath('version', 1);
    }

    public function test_poll_snapshot_matches_initial_page_and_only_changes_for_real_updates(): void
    {
        $proposal = $this->submit([$this->change()]);
        Auth::forgetGuards();
        Auth::shouldUse('web');
        $this->actingAs($this->actor(), 'web');
        $page = $this->get('/order-intake/submissions/'.$proposal['id'], ['X-Inertia' => 'true'])->assertOk()->json('props');
        $snapshot = ['version' => $page['submission']['version'], 'orderVersion' => $page['current']['version'], 'latestSubmissionId' => $page['latestSubmissionId']];
        for ($i = 0; $i < 2; $i++) {
            $this->getJson('/order-intake/submissions/'.$proposal['id'])->assertOk()->assertExactJson($snapshot);
        }
        DB::table('orders')->where('id', 1)->update(['notes' => 'Aggiornamento telefonico successivo']);
        $next = $this->getJson('/order-intake/submissions/'.$proposal['id'])->assertOk()->json();
        $this->assertNotSame($snapshot['orderVersion'], $next['orderVersion']);
        $this->assertSame($snapshot['version'], $next['version']);
        $this->assertSame($snapshot['latestSubmissionId'], $next['latestSubmissionId']);
    }

    public function test_shared_requirements_drive_frontend_and_backend_without_optional_missing_fields(): void
    {
        DB::table('cer_codes')->where('id', 1)->update(['is_dangerous' => 1]);
        $fixture = json_decode(file_get_contents(base_path('tests/Fixtures/order-draft-requirements.json')), true);
        $validator = app(IntakePayload::class);
        $this->assertSame($fixture['rules'], $validator->requirements());
        foreach ($fixture['cases'] as $case) {
            $this->assertSame($case['missing'], $validator->missing($case['data']), $case['name']);
        }
        $draft = $validator->payload(['items' => [['client_row_ref' => 'a', 'is_bulk' => null, 'adr' => null]]]);
        $this->assertFalse($draft['is_urgent']);
        $this->assertNull($draft['requested_at']);
        $this->assertFalse($draft['items'][0]['is_bulk']);
        $this->assertTrue($validator->payload(['items' => [['is_bulk' => true]]])['items'][0]['is_bulk']);
        $this->assertNull($draft['items'][0]['holder_quantity']);
        $this->assertNull($draft['items'][0]['adr']);
        $this->assertTrue($validator->payload(['is_urgent' => true])['is_urgent']);
    }

    public function test_request_date_defaults_to_first_source_receipt_not_draft_creation_or_followup(): void
    {
        $input = ['source_reference' => 'first-source', 'source_received_at' => '2026-11-25T10:42:00Z', 'data' => ['customer_id' => 1, 'items' => [['client_row_ref' => 'a', 'description' => 'Scarti']]]];
        $draft = $this->api('POST', 'order-drafts', $input, ['Idempotency-Key' => 'first-source-time'])->assertCreated()->assertJsonPath('data.payload.requested_at', '2026-11-25 11:42:00')->json('data');
        $this->assertSame('2026-11-25T10:42:00Z', $draft['sources'][0]['source_received_at']);
        $this->api('PATCH', 'order-drafts/'.$draft['id'], ['source_reference' => 'followup', 'source_received_at' => '2026-11-30T15:00:00+01:00', 'changes' => [['id' => 'c1', 'operation' => 'update_item', 'target' => ['row_ref' => 'a'], 'values' => ['holder_quantity' => 3]]]], ['Idempotency-Key' => 'followup-source-time', 'If-Match' => '1'])->assertOk()->assertJsonPath('data.payload.requested_at', '2026-11-25 11:42:00');
        $input['source_received_at'] = '2026-07-01T22:30:00Z';
        $this->api('POST', 'order-drafts', $input, ['Idempotency-Key' => 'summer-source-time'])->assertCreated()->assertJsonPath('data.payload.requested_at', '2026-07-02 00:30:00');
        $input['data']['requested_at'] = '2026-11-24 09:00:00';
        $this->api('POST', 'order-drafts', $input, ['Idempotency-Key' => 'explicit-request-date'])->assertCreated()->assertJsonPath('data.payload.requested_at', '2026-11-24 09:00:00');
    }

    public function test_missing_source_time_does_not_invent_date_and_ambiguous_time_is_rejected(): void
    {
        $draft = $this->createDraft(['customer_id' => 1]);
        $this->assertNull($draft['payload']['requested_at']);
        $this->api('POST', 'order-drafts', ['source_reference' => 'bad-time', 'source_received_at' => '2026-11-30', 'data' => ['customer_id' => 1]], ['Idempotency-Key' => 'invalid-source-time'])->assertUnprocessable();
    }
}

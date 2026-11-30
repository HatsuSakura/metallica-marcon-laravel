<?php

namespace App\Services\OrderIntake;

use App\Enums\UserRole;
use App\Models\Agent;
use App\Models\Order;
use App\Models\OrderDraft;
use App\Models\OrderSubmission;
use App\Models\User;
use App\Notifications\OrderIntakeUpdated;
use App\Services\Planning\OrderWriter;
use App\Support\AgentApi\Representation;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;

class IntakeService
{
    public function __construct(private IntakePayload $payload) {}

    public function conflict(string $code, string $message): never
    {
        throw new HttpResponseException(response()->json(['message' => $message, 'code' => $code], 409));
    }

    public function version(object $record, mixed $version): void
    {
        if ((string) $record->version !== trim((string) $version, '"')) {
            $this->conflict('version_conflict', 'Sono arrivate nuove informazioni: rileggi la richiesta.');
        }
    }

    public function event(?OrderDraft $draft, ?OrderSubmission $submission, object $actor, string $event, array $data): void
    {
        DB::table('order_intake_events')->insert(['draft_id' => $draft?->id, 'submission_id' => $submission?->id, 'actor_type' => $actor instanceof Agent ? 'agent' : 'user', 'actor_id' => $actor->id, 'event' => $event, 'data' => json_encode($data, JSON_THROW_ON_ERROR), 'created_at' => now()]);
    }

    public function createDraft(Agent $agent, array $input): OrderDraft
    {
        return DB::transaction(function () use ($agent, $input) {
            $source = $this->payload->source($input);
            $inputData = $input['data'];
            if (! isset($inputData['requested_at']) || $inputData['requested_at'] === '') {
                $inputData['requested_at'] = $this->payload->sourceRequestDate($source);
            }
            $data = $this->payload->payload($inputData);
            $draft = OrderDraft::create(['agent_id' => $agent->id, 'customer_id' => $data['customer_id'] ?? null, 'payload' => $data, 'protected_fields' => [], 'sources' => [$source]]);
            $this->event($draft, null, $agent, 'created', ['after' => $data, 'source' => $source]);
            $this->notify('draft_created', $draft->id);

            return $draft->refresh();
        });
    }

    public function patchDraft(OrderDraft $draft, Agent $actor, array $input, string $version): OrderDraft
    {
        return DB::transaction(function () use ($draft, $actor, $input, $version) {
            $draft = OrderDraft::whereKey($draft->id)->lockForUpdate()->firstOrFail();
            if ($draft->order_id) {
                $this->conflict('draft_promoted', 'Bozza già promossa: leggi l’ordine e invia una submission.');
            }
            $this->version($draft, $version);
            $source = $this->payload->source($input);
            $changes = $this->payload->changes($input['changes']);
            $before = $draft->payload;
            $after = $this->apply($before, $changes, false, $draft->protected_fields);
            $draft->update(['customer_id' => $after['customer_id'] ?? null, 'payload' => $this->payload->payload($after), 'sources' => array_slice([...$draft->sources, $source], -100), 'version' => $draft->version + 1]);
            $this->event($draft, null, $actor, 'patched', ['before' => $before, 'after' => $after, 'source' => $source, 'changes' => $changes]);

            return $draft->refresh();
        });
    }

    public function saveDraft(OrderDraft $draft, User $actor, array $input, bool $promote = false): OrderDraft
    {
        return DB::transaction(function () use ($draft, $actor, $input, $promote) {
            $draft = OrderDraft::whereKey($draft->id)->lockForUpdate()->firstOrFail();
            if ($draft->order_id) {
                $this->conflict('draft_promoted', 'La bozza è già stata promossa.');
            }
            $this->version($draft, $input['version']);
            $before = $draft->payload;
            $after = $this->payload->payload($input['data']);
            $protected = $draft->protected_fields;
            foreach (IntakePayload::HEADER as $f) {
                if (($before[$f] ?? null) !== ($after[$f] ?? null)) {
                    $protected[] = $f;
                }
            }
            foreach (['items', 'holders'] as $key) {
                $old = collect($before[$key] ?? [])->keyBy('client_row_ref');
                $new = collect($after[$key] ?? [])->keyBy('client_row_ref');
                foreach ($new as $ref => $row) {
                    $prior = $old->get($ref, []);
                    foreach (array_unique([...array_keys($prior), ...array_keys($row)]) as $f) {
                        if (($prior[$f] ?? null) !== ($row[$f] ?? null)) {
                            $protected[] = $key.'.'.$ref.'.'.$f;
                        }
                    }
                }
                foreach ($old as $ref => $row) {
                    if (! $new->has($ref)) {
                        $protected[] = $key.'.'.$ref.'.*';
                    }
                }
            }
            $values = ['customer_id' => $after['customer_id'] ?? null, 'payload' => $after, 'protected_fields' => array_values(array_unique($protected)), 'version' => $draft->version + 1];
            if ($promote) {
                $missing = $this->payload->missing($after);
                if ($missing) {
                    throw ValidationException::withMessages(array_fill_keys($missing, 'Campo necessario per creare l’ordine.'));
                }
                $order = app(OrderWriter::class)->create($after);
                $values += ['order_id' => $order->id, 'status' => 'promoted'];
                $mapping = [];
                foreach (['items', 'holders'] as $key) {
                    $ids = $order->{$key}()->orderBy('id')->pluck('id')->all();
                    foreach ($after[$key] as $i => $row) {
                        $mapping[$key][$row['client_row_ref']] = $ids[$i] ?? null;
                    }
                }
                $this->event($draft, null, $actor, 'promotion_mapping', ['order_id' => $order->id, 'rows' => $mapping]);
            }
            $draft->update($values);
            $this->event($draft, null, $actor, $promote ? 'promoted' : 'human_saved', ['before' => $before, 'after' => $after, 'order_id' => $draft->order_id]);

            return $draft->refresh();
        });
    }

    public function createSubmission(Agent $agent, array $input): OrderSubmission
    {
        return DB::transaction(function () use ($agent, $input) {
            $source = $this->payload->source($input);
            $order = Order::findOrFail($input['order_id']);
            $origin = empty($input['origin_draft_id']) ? null : OrderDraft::findOrFail($input['origin_draft_id']);
            abort_if($origin && ($origin->order_id !== $order->id || $origin->agent_id !== $agent->id), 422, 'Bozza origine non coerente con ordine/agente.');
            $changes = $this->payload->changes($input['changes']);
            // Validate ownership of every target even on an outdated base, never resolve by description.
            foreach ($changes as $change) {
                $op = $change['operation'];
                if (in_array($op, ['update_item', 'remove_item', 'update_holder', 'remove_holder'])) {
                    $item = str_contains($op, 'item');
                    abort_unless(($item ? $order->items() : $order->holders())->withTrashed()->whereKey($change['target'][$item ? 'order_item_id' : 'order_holder_id'] ?? 0)->exists(), 422, 'Riga non appartenente all’ordine.');
                }
            }
            $groups = [];
            foreach ($changes as $change) {
                $id = $change['group_id'] ?? $change['id'];
                if (! isset($groups[$id])) {
                    $groups[$id] = ['id' => $id, 'status' => 'pending', 'changes' => []];
                }
                $groups[$id]['changes'][] = $change;
            }
            $submission = OrderSubmission::create(['agent_id' => $agent->id, 'order_id' => $order->id, 'origin_draft_id' => $origin?->id, 'base_version' => $input['base_order_version'], 'base_context' => (object) ($input['base_context'] ?? []), 'groups' => array_values($groups), 'sources' => [$source]]);
            $this->event(null, $submission, $agent, 'created', ['changes' => $changes, 'base_version' => $submission->base_version, 'source' => $source]);
            $this->notify('proposal_created', $submission->id);

            return $submission->refresh();
        });
    }

    public function decide(OrderSubmission $submission, User $actor, array $input, bool $saveOnly = false): OrderSubmission
    {
        return DB::transaction(function () use ($submission, $actor, $input, $saveOnly) {
            $submission = OrderSubmission::whereKey($submission->id)->lockForUpdate()->firstOrFail();
            $this->version($submission, $input['version']);
            abort_unless($submission->status === 'pending', 409, 'Richiesta già gestita.');
            $groups = $submission->groups;
            $decisions = $input['decisions'];
            $known = array_column($groups, 'id');
            abort_if(array_diff(array_keys($decisions), $known), 422, 'Gruppo sconosciuto.');
            foreach ($groups as $g) {
                if ($g['status'] !== 'pending' && isset($decisions[$g['id']]) && ($decisions[$g['id']]['decision'] ?? 'pending') !== 'pending') {
                    abort(409, 'Gruppo già gestito.');
                }
            }
            if ($saveOnly) {
                $submission->update(['review' => $decisions, 'version' => $submission->version + 1]);
                $this->event(null, $submission, $actor, 'review_saved', ['review' => $decisions]);

                return $submission->refresh();
            }
            $order = Order::whereKey($submission->order_id)->lockForUpdate()->first();
            $hasAccept = collect($decisions)->contains(fn ($d) => in_array($d['decision'] ?? '', ['accept', 'correct']));
            abort_if(! $order && $hasAccept, 409, 'Ordine non disponibile.');
            $current = $order ? app(Representation::class)->order($order) : [];
            $accept = collect($decisions)->contains(fn ($d) => in_array($d['decision'] ?? '', ['accept', 'correct']));
            if ($accept && ! hash_equals($current['version'], $input['current_order_version'] ?? '')) {
                $this->conflict('order_changed', 'L’ordine è cambiato durante la review: rileggi e riconcilia.');
            }
            if ($accept && $submission->base_version !== $current['version'] && ! ($input['reconciled'] ?? false)) {
                $this->conflict('reconciliation_required', 'Conferma esplicitamente la riconciliazione sul corrente.');
            }
            $all = [];
            foreach ($groups as &$group) {
                $decision = $decisions[$group['id']] ?? ['decision' => 'pending'];
                if ($group['status'] !== 'pending' || $decision['decision'] === 'pending') {
                    continue;
                }
                $changes = $group['changes'];
                if ($decision['decision'] === 'correct') {
                    abort_if(array_diff(array_keys($decision['values'] ?? []), array_column($changes, 'id')), 422, 'Correzione riferita a variazione sconosciuta.');
                    foreach ($changes as &$change) {
                        if (isset($decision['values'][$change['id']])) {
                            $change['values'] = $decision['values'][$change['id']];
                        }
                    }
                    unset($change);
                    $changes = $this->payload->changes($changes);
                }
                if ($decision['decision'] !== 'reject') {
                    $all = [...$all, ...$changes];
                }
                $group['status'] = $decision['decision'] === 'reject' ? 'rejected' : 'accepted';
                $group['decision'] = ['actor_id' => $actor->id, 'at' => now()->toIso8601String(), 'changes' => $changes];
            }
            unset($group);
            if (array_filter($all, fn ($c) => $c['operation'] !== 'confirm_current')) {
                $next = $this->apply($current, $all, true);
                app(OrderWriter::class)->update($order, $next);
                // An assigned journey is validated as a whole; no mutation bypasses planning/execution guards.
                if ($order->journey_id) {
                    app(IntakeJourneyGuard::class)->validate($order->journey_id);
                }
            }
            $pending = collect($groups)->contains('status', 'pending');
            $submission->update(['groups' => $groups, 'status' => $pending ? 'pending' : 'handled', 'review' => null, 'version' => $submission->version + 1]);
            $this->event(null, $submission, $actor, 'decided', ['before' => $current, 'decisions' => $decisions, 'after' => $order ? app(Representation::class)->order($order) : null]);

            return $submission->refresh();
        });
    }

    public function apply(array $data, array $changes, bool $operational, array $protected = []): array
    {
        foreach ($changes as $c) {
            $op = $c['operation'];
            if ($op === 'confirm_current') {
                continue;
            }
            if ($op === 'update_order') {
                foreach ($c['values'] as $field => $value) {
                    if ($value !== null && ($data[$field] ?? null) !== $value && in_array($field, $protected, true)) {
                        $this->conflict('human_field_conflict', 'Il campo è stato corretto dalla Logistica.');
                    }
                    if (! $operational && $value === null && isset($data[$field])) {
                        continue;
                    }
                    if ($operational && $value === null && isset($data[$field])) {
                        throw ValidationException::withMessages(['changes' => 'Completa i valori proposti: null non cancella un valore corrente.']);
                    }
                    $data[$field] = $value;
                }

                continue;
            }
            $items = str_contains($op, 'item');
            $key = $items ? 'items' : 'holders';
            $rows = $data[$key] ?? [];
            $isAdd = str_starts_with($op, 'add_');
            $target = $operational ? ($c['target'][$items ? 'order_item_id' : 'order_holder_id'] ?? null) : ($c['target']['row_ref'] ?? null);
            $index = null;
            if (! $isAdd) {
                foreach ($rows as $i => $row) {
                    if ((string) ($row[$operational ? 'id' : 'client_row_ref'] ?? '') === (string) $target && $target !== null) {
                        $index = $i;
                    }
                }
                abort_if($index === null, 422, 'Riga non trovata: identifica la riga corrente.');
            }
            if (! $isAdd) {
                foreach ($c['values'] as $field => $value) {
                    if ($value === null && isset($rows[$index][$field])) {
                        if ($operational) {
                            throw ValidationException::withMessages(['changes' => 'Completa i valori proposti: null non cancella un valore corrente.']);
                        }
                        unset($c['values'][$field]);
                    }
                }
            }
            $ref = $isAdd ? ($c['values']['client_row_ref'] ?? $c['id']) : $target;
            $paths = array_map(fn ($f) => $key.'.'.$ref.'.'.$f, array_keys($c['values']));
            $remove = str_starts_with($op, 'remove_') || ($items && array_key_exists('holder_quantity', $c['values']) && $c['values']['holder_quantity'] === 0);
            foreach ($protected as $p) {
                if ($p === $key.'.'.$ref.'.*' || in_array($p, $paths, true) || ($remove && str_starts_with($p, $key.'.'.$ref.'.'))) {
                    $this->conflict('human_field_conflict', 'La riga contiene correzioni della Logistica.');
                }
            }
            if ($remove) {
                if ($index !== null) {
                    unset($rows[$index]);
                }
            } elseif ($isAdd) {
                if (! $operational && collect($rows)->contains('client_row_ref', $ref)) {
                    abort(422, 'Identità di riga già presente.');
                }
                $rows[] = $c['values'] + ($operational ? [] : ['client_row_ref' => $ref]);
            } else {
                $rows[$index] = array_replace($rows[$index], $c['values']);
            }
            $data[$key] = array_values($rows);
        }

        return $data;
    }

    public function draftView(OrderDraft $draft): array
    {
        $view = $draft->attributesToArray();
        $view['payload']['is_urgent'] ??= false;
        foreach ($view['payload']['items'] as &$row) {
            $row['is_bulk'] ??= false;
        }
        unset($row);
        $missing = $this->payload->missing($view['payload']);

        return $view + ['validation' => ['complete' => ! $missing, 'missing_fields' => $missing]];
    }

    public function counts(): array
    {
        return ['drafts' => OrderDraft::whereNull('order_id')->count(), 'submissions' => OrderSubmission::where('status', 'pending')->count()];
    }

    private function notify(string $event, int $id): void
    {
        Notification::sendNow(User::where('role', UserRole::LOGISTIC->value)->get(), new OrderIntakeUpdated($event, $id));
    }
}

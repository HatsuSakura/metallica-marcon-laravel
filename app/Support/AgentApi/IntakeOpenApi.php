<?php

namespace App\Support\AgentApi;

use App\Services\OrderIntake\IntakePayload;

class IntakeOpenApi
{
    public function schemas(array $existing): array
    {
        $ref = fn ($n) => ['$ref' => '#/components/schemas/'.$n];
        $object = fn ($p, $r = []) => ['type' => 'object', 'additionalProperties' => false, 'properties' => $p, 'required' => $r];
        $string = ['type' => 'string'];
        $id = ['type' => 'integer', 'minimum' => 1];
        $partial = [];
        foreach ($existing['AgentOrderItemInput']['properties'] as $k => $v) {
            if (in_array($k, IntakePayload::ITEMS)) {
                $partial[$k] = ['anyOf' => [$v, ['type' => 'null']]];
            }
        }
        $partial['order_item_group_id'] = ['type' => 'null', 'description' => 'Nessun gruppo operativo prima della promozione; usare order_item_group_label.'];
        $partial['is_bulk']['default'] = false;
        $partial['client_row_ref'] = ['type' => 'string', 'maxLength' => 100];
        $header = [];
        foreach (IntakePayload::HEADER as $f) {
            $header[$f] = ['anyOf' => [$existing['AgentOrderCreate']['properties'][$f], ['type' => 'null']]];
        }
        $header['is_urgent']['default'] = false;
        $header['items'] = ['type' => 'array', 'maxItems' => 100, 'items' => $ref('IntakePartialItem')];
        $holder = $existing['AgentHolderInput']['properties'];
        $holder['client_row_ref'] = $string;
        foreach ($holder as &$v) {
            $v = ['anyOf' => [$v, ['type' => 'null']]];
        }
        unset($v);
        $header['holders'] = ['type' => 'array', 'maxItems' => 100, 'items' => $object($holder)];
        $source = ['source_received_at' => ['type' => ['string', 'null'], 'format' => 'date-time', 'description' => 'Ricezione del messaggio originale con timezone, non ora di lettura dell’agente. Sulla prima creazione inizializza requested_at, se assente, in Europe/Rome. Le integrazioni non ricalcolano la data richiesta.'], 'source_reference' => ['type' => 'string', 'maxLength' => 200], 'evidence' => ['type' => 'array', 'maxItems' => 100, 'items' => $object(['field' => $string, 'text' => $string, 'reference' => $string])]];
        $changes = ['type' => 'array', 'minItems' => 1, 'maxItems' => 100, 'items' => $ref('IntakeChange')];
        $record = $object(['id' => $id, 'agent_id' => $id, 'customer_id' => ['type' => ['integer', 'null']], 'order_id' => ['type' => ['integer', 'null']], 'status' => $string, 'version' => $id, 'payload' => $ref('IntakePartialOrder'), 'protected_fields' => ['type' => 'array', 'items' => $string], 'sources' => ['type' => 'array', 'items' => $object($source, ['source_reference'])], 'validation' => $object(['complete' => ['type' => 'boolean'], 'missing_fields' => ['type' => 'array', 'items' => $string]]), 'created_at' => $string, 'updated_at' => $string]);

        return [
            'IntakePartialItem' => $object($partial), 'IntakePartialOrder' => $object($header),
            'IntakeChange' => $object(['id' => $string, 'group_id' => $string, 'operation' => ['type' => 'string', 'enum' => ['update_order', 'add_item', 'update_item', 'remove_item', 'add_holder', 'update_holder', 'remove_holder', 'confirm_current']], 'target' => $object(['row_ref' => $string, 'order_item_id' => $id, 'order_holder_id' => $id]), 'base' => ['type' => 'object', 'description' => 'Valori parziali dichiarati alla base; allowlist secondo operation.'], 'values' => ['type' => 'object', 'description' => 'Valori assoluti parziali: campi testata/item/consegna secondo operation. Null non cancella valori esistenti.'], 'intent' => $string, 'evidence' => $object(['text' => $string, 'reference' => $string])], ['id', 'operation']),
            'IntakeDraftCreate' => $object($source + ['data' => $ref('IntakePartialOrder')], ['source_reference', 'data']),
            'IntakeDraftPatch' => $object($source + ['changes' => $changes], ['source_reference', 'changes']),
            'IntakeSubmissionCreate' => $object($source + ['order_id' => $id, 'origin_draft_id' => ['type' => ['integer', 'null']], 'base_order_version' => ['type' => 'string', 'pattern' => '^[a-f0-9]{64}$'], 'base_context' => ['type' => 'object'], 'changes' => $changes], ['source_reference', 'order_id', 'base_order_version', 'changes']),
            'IntakeDraft' => $record,
            'IntakeSubmission' => $object(['id' => $id, 'agent_id' => $id, 'order_id' => $id, 'origin_draft_id' => ['type' => ['integer', 'null']], 'version' => $id, 'status' => $string, 'base_version' => $string, 'base_context' => ['type' => 'object'], 'groups' => ['type' => 'array', 'items' => $object(['id' => $string, 'status' => $string, 'changes' => $changes, 'decision' => ['type' => 'object']])], 'sources' => ['type' => 'array', 'items' => $object($source)], 'review' => ['type' => ['object', 'null']], 'created_at' => $string, 'updated_at' => $string]),
        ];
    }

    public function operation(string $name, string $method): array
    {
        [$resource,$action] = explode('.', $name);
        $draft = $resource === 'drafts';
        $write = $method !== 'GET';
        $ability = $draft ? 'drafts:'.($write ? 'write' : 'read') : 'submissions:'.($write ? 'create' : 'read');
        $schema = $draft ? 'IntakeDraft' : 'IntakeSubmission';
        $shape = ['type' => 'object', 'properties' => ['data' => $action === 'index' ? ['type' => 'array', 'items' => ['$ref' => '#/components/schemas/'.$schema]] : ['$ref' => '#/components/schemas/'.$schema]]];
        $op = ['tags' => ['API agenti: Richieste da AI'], 'summary' => ($draft ? 'Bozze' : 'Submission').' · '.$action, 'operationId' => 'agentIntake'.ucfirst($resource).ucfirst($action), 'security' => [['agentBearer' => []]], 'x-required-ability' => $ability, 'parameters' => [],
            'description' => 'Risorsa dell’agente autenticato. Mapping mail/thread nel DB agente. Nessuna promozione o scrittura operativa AI. Le bozze accettano campi operativi mancanti/null; PATCH contiene solo changes, riferite tramite client_row_ref restituito nella payload. Dopo promozione PATCH risponde 409 code=draft_promoted: leggere order_id, GET ordine corrente e inviare submission. Una base superata della submission viene conservata per review umana, non applicata automaticamente. Gruppi con group_id comune sono indivisibili. Quantità assoluta 0 rimuove la riga (nelle submission solo dopo conferma umana). Campi corretti dall’operatore protetti. Massimo payload 256 KiB. Default approvati: Urgenza e Sfuso false; Data richiesta dal source_received_at del primo messaggio se non già valorizzata. Timestamp fonte mancante: nessuna data inventata.',
            'responses' => [($action === 'store' ? '201' : '200') => ['description' => 'Risorsa completa e versione', 'content' => ['application/json' => ['schema' => $shape]]]]];
        foreach ([401 => 'Bearer mancante/scaduto', 403 => 'Capacità insufficiente', 404 => 'Risorsa non disponibile per questo agente', 409 => 'draft_promoted, version_conflict, human_field_conflict o chiave idempotenza riutilizzata', 413 => 'Payload oltre 256 KiB', 422 => 'Validazione', 428 => 'If-Match mancante', 429 => 'Rate limit'] as $code => $description) {
            $op['responses'][$code] = ['description' => $description];
        }
        if ($action === 'index') {
            $op['parameters'][] = ['name' => 'page', 'in' => 'query', 'schema' => ['type' => 'integer', 'minimum' => 1], 'description' => '25 record per pagina.'];
        }
        if ($write) {
            $op['parameters'][] = ['name' => 'Idempotency-Key', 'in' => 'header', 'required' => true, 'schema' => ['type' => 'string', 'minLength' => 8, 'maxLength' => 200]];
            if ($method === 'PATCH') {
                $op['parameters'][] = ['name' => 'If-Match', 'in' => 'header', 'required' => true, 'schema' => ['type' => 'string'], 'description' => 'Versione intera della bozza, anche fra doppi apici (ETag).'];
            }
            $input = $draft ? ($action === 'store' ? 'IntakeDraftCreate' : 'IntakeDraftPatch') : 'IntakeSubmissionCreate';
            $op['requestBody'] = ['required' => true, 'content' => ['application/json' => ['schema' => ['$ref' => '#/components/schemas/'.$input]]]];
            if ($draft && $action === 'store') {
                $op['requestBody']['content']['application/json']['example'] = ['source_reference' => 'source-001', 'source_received_at' => '2026-11-30T09:30:00+01:00', 'data' => ['customer_id' => 1, 'items' => [['client_row_ref' => 'material-a', 'description' => 'Scarti', 'holder_quantity' => 3, 'cer_code_id' => null, 'weight_declared' => null]]]];
            } elseif ($draft) {
                $op['requestBody']['content']['application/json']['example'] = ['source_reference' => 'source-002', 'changes' => [['id' => 'change-a', 'operation' => 'update_item', 'target' => ['row_ref' => 'material-a'], 'base' => ['holder_quantity' => 3], 'values' => ['holder_quantity' => 5]]]];
            } else {
                $op['requestBody']['content']['application/json']['example'] = ['order_id' => 123, 'base_order_version' => str_repeat('a', 64), 'source_reference' => 'source-003', 'changes' => [['id' => 'reduce-a', 'operation' => 'update_item', 'target' => ['order_item_id' => 456], 'base' => ['holder_quantity' => 2], 'values' => ['holder_quantity' => 0]]]];
            }
        }

        return $op;
    }
}

<?php

namespace App\Services\OrderIntake;

use App\Models\CerCode;
use App\Models\Site;
use App\Support\AgentApi\Representation;
use Carbon\CarbonImmutable;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** Only domain input is allowed: no state, audit or execution fields. */
class IntakePayload
{
    public const HEADER = ['customer_id', 'site_id', 'logistics_user_id', 'is_urgent', 'requested_at', 'expected_withdraw_at', 'fixed_withdraw_at', 'notes'];

    public const ITEMS = ['client_row_ref', 'order_item_group_id', 'order_item_group_label', 'cer_code_id', 'holder_id', 'holder_quantity', 'is_bulk', 'description', 'weight_declared', 'warehouse_id', 'custom_l_cm', 'custom_w_cm', 'custom_h_cm', 'adr', 'adr_hp', 'adr_un_code', 'adr_lot_code', 'adr_volume', 'is_adr_total', 'has_adr_total_exemption', 'has_adr_partial_exemption'];

    public function fields(array $data, string $kind): array
    {
        $allowed = match ($kind) {
            'item' => self::ITEMS, 'holder' => Representation::HOLDER_FIELDS, default => self::HEADER
        };
        $allowed = array_diff($allowed, ['id']);
        if (array_diff(array_keys($data), $allowed)) {
            throw ValidationException::withMessages(['data' => 'Campi non ammessi: '.implode(', ', array_diff(array_keys($data), $allowed))]);
        }
        $rules = [];
        foreach ($allowed as $field) {
            if ($field === 'order_item_group_id') {
                $rules[$field] = 'sometimes|nullable|prohibited';

                continue;
            }
            $type = match (true) {
                str_ends_with($field, '_id') => 'integer|min:1|exists:'.match ($field) {
                    'customer_id' => 'customers', 'site_id' => 'sites', 'logistics_user_id' => 'users', 'cer_code_id' => 'cer_codes', 'holder_id' => 'holders', 'warehouse_id' => 'warehouses'
                }.',id',
                str_starts_with($field, 'is_'), str_starts_with($field, 'has_'), $field === 'adr' => 'boolean',
                str_ends_with($field, '_at') => 'date',
                $field === 'empty_holders_count' => 'integer|min:-1000000|max:1000000',
                in_array($field, ['holder_quantity', 'filled_holders_count', 'empty_holders_count', 'total_holders_count']) => 'integer|min:0|max:1000000',
                in_array($field, ['weight_declared', 'custom_l_cm', 'custom_w_cm', 'custom_h_cm', 'adr_volume']) => 'numeric|min:0|max:1000000000',
                default => 'string|max:10000',
            };
            $rules[$field] = 'sometimes|nullable|'.$type;
        }
        $validated = Validator::make($data, $rules)->validate();
        foreach ($validated as $key => &$value) {
            if ($value === null) {
                continue;
            }
            if (str_ends_with($key, '_id') || in_array($key, ['holder_quantity', 'filled_holders_count', 'empty_holders_count', 'total_holders_count'])) {
                $value = (int) $value;
            } elseif (str_starts_with($key, 'is_') || str_starts_with($key, 'has_') || $key === 'adr') {
                $value = (bool) $value;
            }
        }
        unset($value);

        return $validated;
    }

    public function payload(array $data): array
    {
        $header = array_replace(array_fill_keys(self::HEADER, null), $this->fields(Arr::except($data, ['items', 'holders']), 'header'));
        $header['is_urgent'] ??= false;
        foreach (['items' => 'item', 'holders' => 'holder'] as $key => $kind) {
            $rows = $data[$key] ?? [];
            Validator::make([$key => $rows], [$key => 'array|max:100'])->validate();
            $refs = [];
            $header[$key] = array_map(function ($row) use ($kind, &$refs) {
                if (! is_array($row)) {
                    throw ValidationException::withMessages(['data' => 'Riga non valida.']);
                }
                if ($kind === 'holder') {
                    $ref = $row['client_row_ref'] ?? (string) Str::uuid();
                    unset($row['client_row_ref']);
                } else {
                    $ref = $row['client_row_ref'] ?? (string) Str::uuid();
                }
                Validator::make(['ref' => $ref], ['ref' => 'required|string|max:100|regex:/^[A-Za-z0-9_-]+$/'])->validate();
                if (in_array($ref, $refs, true)) {
                    throw ValidationException::withMessages(['data' => 'Identità di riga duplicata.']);
                }
                $refs[] = $ref;
                $values = $this->fields($row, $kind);
                if ($kind === 'item') {
                    $values['is_bulk'] ??= false;
                }

                return array_replace(array_fill_keys($kind === 'item' ? self::ITEMS : array_merge(array_diff(Representation::HOLDER_FIELDS, ['id']), ['client_row_ref']), null), $values, ['client_row_ref' => $ref]);
            }, $rows);
        }
        $header['items'] = array_values(array_filter($header['items'], fn ($row) => ($row['holder_quantity'] ?? null) !== 0 || ($row['is_bulk'] ?? false)));
        if (! empty($header['customer_id']) && ! empty($header['site_id'])) {
            abort_unless(Site::whereKey($header['site_id'])->where('customer_id', $header['customer_id'])->exists(), 422, 'La sede non appartiene al cliente.');
        }

        return $header;
    }

    /** Shared declarative requirements: frontend guidance and backend promotion use the same rules. */
    public function requirements(): array
    {
        return [
            'header' => ['customer_id', 'site_id', 'is_urgent', 'requested_at', 'expected_withdraw_at'],
            'items' => [
                ['fields' => ['cer_code_id', 'description', 'is_bulk', 'weight_declared', 'warehouse_id']],
                ['when' => ['field' => 'is_bulk', 'value' => false], 'fields' => ['holder_id', 'holder_quantity']],
                ['when' => ['all' => [['field' => 'holder_id', 'value' => 1], ['field' => 'is_bulk', 'value' => false]]], 'fields' => ['custom_l_cm', 'custom_w_cm', 'custom_h_cm']],
                ['when' => ['field' => 'cer_code_id', 'in' => CerCode::where('is_dangerous', true)->pluck('id')->all()], 'fields' => ['adr_hp']],
                ['when' => ['field' => 'adr', 'value' => true], 'fields' => ['adr_un_code'], 'any' => ['is_adr_total', 'has_adr_total_exemption', 'has_adr_partial_exemption'], 'missing_key' => 'adr'],
            ],
            'holders' => [['fields' => ['holder_id', 'filled_holders_count', 'empty_holders_count', 'total_holders_count']]],
            'at_least_one' => ['items', 'holders'],
        ];
    }

    public function missing(array $data): array
    {
        $rules = $this->requirements();
        $blank = fn ($v) => $v === null || (is_string($v) && trim($v) === '');
        $matches = function ($condition, $row) use (&$matches) {
            if (isset($condition['all'])) {
                return collect($condition['all'])->every(fn ($c) => $matches($c, $row));
            }
            $value = $row[$condition['field']] ?? null;
            if ($value === null) {
                return false;
            }

            return isset($condition['in']) ? in_array($value, $condition['in']) : $value == $condition['value'];
        };
        $missing = [];
        foreach ($rules['header'] as $f) {
            if ($blank($data[$f] ?? null)) {
                $missing[] = $f;
            }
        }
        if (! collect($rules['at_least_one'])->contains(fn ($key) => ! empty($data[$key]))) {
            $missing[] = $rules['at_least_one'][0];
        }
        foreach (['items', 'holders'] as $key) {
            foreach ($data[$key] ?? [] as $i => $row) {
                foreach ($rules[$key] as $rule) {
                    if (isset($rule['when']) && ! $matches($rule['when'], $row)) {
                        continue;
                    }
                    foreach ($rule['fields'] as $f) {
                        if ($blank($row[$f] ?? null)) {
                            $missing[] = "$key.$i.$f";
                        }
                    }
                    if (isset($rule['any']) && ! collect($rule['any'])->contains(fn ($f) => in_array($row[$f] ?? null, [true, 1, '1'], true))) {
                        $missing[] = "$key.$i.".$rule['missing_key'];
                    }
                }
            }
        }

        return array_values(array_unique($missing));
    }

    public function source(array $input): array
    {
        return Validator::make($input, ['source_reference' => 'required|string|max:200', 'source_received_at' => ['sometimes', 'nullable', 'string', 'date', 'regex:/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}(?::\d{2}(?:\.\d{1,6})?)?(?:Z|[+-]\d{2}:\d{2})$/'], 'evidence' => 'sometimes|array|max:100', 'evidence.*' => 'array:field,text,reference', 'evidence.*.field' => 'nullable|string|max:200', 'evidence.*.text' => 'nullable|string|max:10000', 'evidence.*.reference' => 'nullable|string|max:200'])->validate();
    }

    public function sourceRequestDate(array $source): ?string
    {
        // Operational forms preserve Italian wall-clock values; source evidence retains its offset.
        return empty($source['source_received_at']) ? null : CarbonImmutable::parse($source['source_received_at'])->setTimezone('Europe/Rome')->format('Y-m-d H:i:s');
    }

    public function changes(array $changes): array
    {
        $data = Validator::make(['changes' => $changes], [
            'changes' => 'required|array|min:1|max:100', 'changes.*' => 'array:id,operation,target,base,values,evidence,group_id,intent',
            'changes.*.id' => 'required|string|max:100|regex:/^[A-Za-z0-9_-]+$/|distinct', 'changes.*.operation' => 'required|in:update_order,add_item,update_item,remove_item,add_holder,update_holder,remove_holder,confirm_current',
            'changes.*.target' => 'sometimes|array:row_ref,order_item_id,order_holder_id', 'changes.*.target.row_ref' => 'nullable|string|max:100', 'changes.*.target.order_item_id' => 'nullable|integer|min:1', 'changes.*.target.order_holder_id' => 'nullable|integer|min:1',
            'changes.*.values' => 'sometimes|array', 'changes.*.base' => 'sometimes|array', 'changes.*.group_id' => 'nullable|string|max:100|regex:/^[A-Za-z0-9_-]+$/', 'changes.*.intent' => 'nullable|string|max:100',
            'changes.*.evidence' => 'nullable|array:text,reference', 'changes.*.evidence.text' => 'nullable|string|max:10000', 'changes.*.evidence.reference' => 'nullable|string|max:200',
        ])->validate()['changes'];
        foreach ($data as &$change) {
            $kind = str_contains($change['operation'], 'item') ? 'item' : (str_contains($change['operation'], 'holder') ? 'holder' : 'header');
            $change['values'] = $this->fields($change['values'] ?? [], $kind);
            $change['base'] = $this->fields($change['base'] ?? [], $kind);
            if (str_starts_with($change['operation'], 'update_') && empty($change['values'])) {
                throw ValidationException::withMessages(['changes' => 'Modifica senza valori.']);
            }
            if (str_starts_with($change['operation'], 'remove_') && ! empty($change['values'])) {
                throw ValidationException::withMessages(['changes' => 'La rimozione non accetta valori.']);
            }
            if ($change['operation'] === 'confirm_current' && ! empty($change['values'])) {
                throw ValidationException::withMessages(['changes' => 'Una conferma non modifica valori.']);
            }
        }
        $groupedIds = array_column(array_filter($data, fn ($c) => ! empty($c['group_id'])), 'group_id');
        foreach ($data as $c) {
            if (empty($c['group_id']) && in_array($c['id'], $groupedIds, true)) {
                throw ValidationException::withMessages(['changes' => 'Identità di gruppo e variazione ambigua.']);
            }
        }

        return $data;
    }
}

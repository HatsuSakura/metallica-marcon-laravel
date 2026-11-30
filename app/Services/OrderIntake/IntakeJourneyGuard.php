<?php

namespace App\Services\OrderIntake;

use App\Models\Cargo;
use App\Models\Holder;
use App\Models\Journey;
use App\Models\Trailer;
use App\Models\Vehicle;
use App\Services\Planning\PlanningGuard;
use Illuminate\Validation\ValidationException;

/** Conservative whole-plan check before accepting changes to an assigned order. */
class IntakeJourneyGuard
{
    public function validate(int $id): void
    {
        $journey = Journey::whereKey($id)->lockForUpdate()->firstOrFail();
        app(PlanningGuard::class)->journey($journey);
        $orders = $journey->orders()->with('items')->get();
        $holders = Holder::all()->keyBy('id');
        foreach (['vehicle', 'trailer', 'fulfill'] as $location) {
            $selected = $orders->where('cargo_location', $location);
            if ($selected->isEmpty()) {
                continue;
            }
            $transport = $location === 'vehicle' ? Vehicle::find($journey->vehicle_id) : Trailer::find($journey->trailer_id);
            $cargo = Cargo::find($location === 'vehicle' ? $journey->vehicle_cargo_id : $journey->trailer_cargo_id);
            $fail = fn ($message) => throw ValidationException::withMessages(['journey' => $message]);
            if (! $transport || ! $cargo || ! $transport->load_capacity || ! isset($cargo->spazi_bancale,$cargo->spazi_casse)) {
                $fail('Capacità del convoglio non completa: verifica il viaggio prima di applicare la proposta.');
            }
            $items = $selected->flatMap->items;
            if ($items->sum('weight_declared') > $transport->load_capacity) {
                $fail('La variazione supera la portata del convoglio.');
            }
            $pallets = 0;
            $boxes = 0;
            foreach ($items->groupBy('holder_id') as $holderId => $rows) {
                $holder = $holders->get($holderId);
                $qty = $rows->sum('holder_quantity');
                if (! $qty || $rows->every(fn ($r) => $r->is_bulk)) {
                    continue;
                }
                if ($holder?->is_custom) {
                    $fail('Contenitori non standard: verifica dimensionale manuale dalla gestione viaggio necessaria.');
                }
                if ((int) $holderId === 2) {
                    $pallets += $qty;
                } elseif ((int) $holderId === 4) {
                    $boxes += $qty;
                } elseif ($holder?->equivalent_holder_id == 2 && $holder->equivalent_units > 0) {
                    $pallets += ceil($qty / $holder->equivalent_units);
                } elseif ($holder?->equivalent_holder_id == 4 && $holder->equivalent_units > 0) {
                    $boxes += ceil($qty / $holder->equivalent_units);
                } else {
                    $fail('Equivalenza contenitore mancante: verifica il piano del viaggio.');
                }
            }
            $available = $pallets >= $cargo->spazi_bancale ? 0 : max(0, $cargo->spazi_casse - $pallets);
            if ($pallets > $cargo->spazi_bancale || ceil($boxes / 3) > $available) {
                $fail('La variazione supera gli spazi disponibili nel cassone.');
            }
        }
    }
}

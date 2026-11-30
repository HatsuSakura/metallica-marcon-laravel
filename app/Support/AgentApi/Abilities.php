<?php

namespace App\Support\AgentApi;

class Abilities
{
    public const ALL = [
        'cer-codes:read' => 'Consultare solo i codici CER',
        'reference:read' => 'Consultare anagrafiche operative',
        'drafts:read' => 'Consultare le proprie bozze AI',
        'drafts:write' => 'Creare e integrare bozze non promosse',
        'submissions:read' => 'Consultare le proprie proposte e decisioni',
        'submissions:create' => 'Proporre integrazioni a ordini esistenti',
        'orders:read' => 'Consultare ordini e materiali',
        'journeys:read' => 'Consultare viaggi',
    ];
}

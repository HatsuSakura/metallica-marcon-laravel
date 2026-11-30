# API agenti 2.0 — bozze e integrazioni

Contratto disponibile in `/dev/api-docs`, generato dalle rotte effettive. Breaking change rispetto a 1.3: gli agenti non scrivono più direttamente ordini, materiali o viaggi. Rotte di mutazione rimosse e handler eliminati; i form web della Logistica restano operativi.

## Permessi

Un developer assegna esplicitamente le capacità all'agente in `/dev/agents`, poi genera un token con un sottoinsieme. I token precedenti non acquisiscono automaticamente i nuovi permessi. Bearer obbligatorio, agente attivo e capacità presente sia sull'identità sia sul token; sessioni browser non accettate.

| Operazione | Endpoint `/api/v1` | Capacità |
| --- | --- | --- |
| Elenco/dettaglio delle proprie bozze | GET `/order-drafts`, `/order-drafts/{draft}` | `drafts:read` |
| Nuova bozza parziale | POST `/order-drafts` | `drafts:write` |
| Integra bozza non promossa | PATCH `/order-drafts/{draft}` | `drafts:write` |
| Elenco/dettaglio proprie proposte | GET `/order-intake/submissions`, `/{submission}` | `submissions:read` |
| Propone modifiche a un ordine | POST `/order-intake/submissions` | `submissions:create` |
| Legge master e righe correnti | GET `/orders`, `/{order}`, `/{order}/items`, `/{order}/items/{item}` | `orders:read` |
| Legge viaggi | GET `/journeys`, `/{journey}` | `journeys:read` |
| Riferimenti / CER | GET `/references/{resource}`, `/cer-codes`, `/cer-codes/{cerCode}` | `reference:read` / `cer-codes:read` |

Le liste intake hanno 25 record/pagina. Gli oggetti intake appartengono all'agente che li ha creati: accesso trasversale restituisce 404. La Logistica vede tutte le richieste autorizzate nella UI web. Non esiste un endpoint Agent di promozione, approvazione o lookup per ID mail/thread. Il mapping con il canale vive nel DB agente.

## Flusso

1. POST bozza con `source_reference` opaco, `data` parziale e facoltativa `evidence` (field/text/reference). Risposta `data` con id numerico, version intera, payload, order_id null e validation/missing_fields. Manca un valore: null/assente, mai un placeholder inventato. Default approvati dal PO: is_urgent=false e items.*.is_bulk=false, anche se mancano tipo/quantità contenitori; si conserva un true esplicito. Se data.requested_at manca, viene inizializzata da source_received_at del primo messaggio (timestamp ISO 8601 con offset o Z, fornito dai metadati del canale). La data operativa usa Europe/Rome, mantenendo nello storico il timestamp originale con offset. Integrazioni successive non ricalcolano la data richiesta. Senza timestamp fonte, requested_at resta da completare; non si usa created_at o l’ora di lettura dell’agente. Gli altri dati non ricevono nuovi default.
2. GET bozza. Finché order_id è null: PATCH con `changes` e `If-Match` (versione intera, anche fra doppi apici). Ogni change ha id stabile, operation, target, base, values assoluti ed evidence. Righe identificate da `client_row_ref` in payload e `target.row_ref` nelle PATCH.
3. L'operatore completa e crea l'ordine atomicamente nella UI. La bozza resta leggibile ma immutabile.
4. GET bozza con order_id valorizzato → GET ordine corrente → POST submission con order_id, base_order_version (hash 64 caratteri della GET ordine), changes e source_reference. origin_draft_id opzionale deve corrispondere a ordine e agente.
5. Una base superata è acquisita, non respinta: l'operatore riconcilia esplicitamente con il corrente prima di applicare. Nessun rebase automatico.

Scritture con `Idempotency-Key` obbligatoria di 8–200 caratteri. Stessa chiave e stessa richiesta restituiscono la risposta originale senza effetti duplicati, anche dopo rotazione token. Riutilizzo con contenuto/versione/percorso diversi → 409. Massimo 256 KiB/richiesta, 100 righe/variazioni. Le fonti recenti sono nella risorsa, l'intera traccia negli eventi intake.

```json
{"source_reference":"source-001","source_received_at":"2026-11-25T10:42:00Z","data":{"customer_id":1,"items":[{"client_row_ref":"material-a","description":"Scarti","holder_quantity":3,"cer_code_id":null,"weight_declared":null}]}}
```

```json
{"source_reference":"source-002","changes":[{"id":"change-a","operation":"update_item","target":{"row_ref":"material-a"},"base":{"holder_quantity":3},"values":{"holder_quantity":5}}]}
```

```json
{"order_id":123,"base_order_version":"aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa","source_reference":"source-003","changes":[{"id":"reduce-a","operation":"update_item","target":{"order_item_id":456},"base":{"holder_quantity":2},"values":{"holder_quantity":0}}]}
```

Il valore hash dell'esempio è illustrativo: usare sempre quello restituito dalla GET.

Operations: update_order, add_item, update_item, remove_item, add_holder, update_holder, remove_holder, confirm_current. Target materiale/consegna operativo: order_item_id/order_holder_id. Tutti i changes con lo stesso group_id sono una decisione indivisibile. Valori numerici assoluti; quantità contenitori a zero rimuove la riga, peso zero non lo fa. Null in estrazione non cancella un valore corrente. Proprietà di flusso/esecuzione non sono campi editabili.

## Conflitti e confini

- 409 `draft_promoted`: rileggere bozza, poi ordine e proporre submission. Nessun effetto parziale.
- 409 `version_conflict`: versione bozza cambiata, rivalutare l'intento.
- 409 `human_field_conflict`: campo/riga protetti da correzione umana; non ritentare sovrascrivendo.
- 428: manca If-Match sulla PATCH. 422: struttura o dominio invalidi. 401/403: autenticazione/autorizzazione.
- Le decisioni web controllano versione della review e versione corrente del master. Una review salvata non applica modifiche. Le decisioni selezionate si applicano insieme o nessuna; i gruppi non selezionati restano pendenti.
- Ordini assegnati: vincoli di pianificazione e controllo conservativo dell'intero convoglio su portata/spazi; equivalenze o capacità mancanti e imballi non standard bloccano l'applicazione, senza ipotizzare capienze.
- Dopo partenza/chiusura nessuna scrittura sul sorgente: la gestione di variazioni esecutive rimane nei comandi dedicati del viaggio. L'intake conserva la proposta per consultazione, non aggira questo confine.

La correlazione email, il download della fonte originale e il repository degli allegati appartengono al sistema agente; `evidence.reference` consente di riferire i documenti senza duplicarli. Questa implementazione visualizza riferimenti e estratti, non accede autonomamente alla casella email o a un archivio esterno.

Esempio ricezione: il messaggio arriva il 25/11/2026 alle 10:42Z, l'agente crea la bozza il 30/11. La Data richiesta proposta è **25/11/2026 11:42** (Europe/Rome), non il 30/11. Una mail integrativa del 30/11 non la sposta. Un requested_at esplicito già presente viene conservato. source_received_at è accettato anche sulle integrazioni per la tracciatura della fonte, senza attivare nuovamente questo default.

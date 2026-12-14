# Checkpoint di ripresa — 2026-12-11

Salvataggio locale richiesto dal PO prima di chiudere la sessione. Questo documento conserva decisioni e verifiche precedenti; non certifica un nuovo controllo remoto, un rilascio o l'accettazione del cliente. Nessuna credenziale, hash password o dato personale è incluso.

## Stato Git verificato al salvataggio

**Ripresa concordata con il PO:** ripartire da `feature/order-intake` per continuare lo sviluppo. Se emergono hotfix, aprire prima un branch `fix` dedicato dalla base appropriata al rilascio da correggere, mantenendo separato lo sviluppo intake; conclusa la hotfix, riprendere `feature/order-intake`.

- Repository Laravel: branch `feature/order-intake`, HEAD `cf3fb808807f3e6f14c5aa9a4ec90b18969288fe`; working tree pulito prima di questo salvataggio. Ultimo commit: merge di `origin/main`, preceduto da `b6bc015` (link public/storage nell'immagine Docker).
- Riferimento locale `main`: `384f100` (normalizzazione permessi release e metadati lock Composer). Non assumere che la feature sia stata integrata in main.
- Repository AI separato: `/home/matteo/projects/personal/metallica-marcon-agentic-ai`, ultimo commit locale `67383df`, documentazione e contratto intake. Nessun fetch/pull eseguito per questo checkpoint.
- Nessun commit, push, deploy o aggiornamento YouTrack autorizzato implicitamente da questo salvataggio.

## Macchina a stati condivisa con il team AI

L'agente interpreta le informazioni; Laravel instrada richieste strutturate e applica validazioni deterministiche. L'ordine master resta `orders` con `order_items`: niente ricostruzione tramite somma di layer. Storico ed eventi preservano le modifiche.

1. Il mapping mail/thread/canale → draft_id appartiene al DB dell'agente. La piattaforma conserva riferimenti di fonte opachi, non deve risolvere autonomamente i thread.
2. Prima richiesta: POST bozza, con dati di business incompleti/nullable. Prima della promozione, nuove informazioni aggiornano la stessa bozza tramite PATCH, versione/If-Match e idempotenza; le correzioni umane sono protette.
3. Logistica completa i mandatory e promuove atomicamente a ordine e righe reali. La bozza resta collegata tramite order_id.
4. Dopo la promozione l'agente legge l'ordine corrente e invia submission di modifica contro order_id; non aggiorna più la bozza. Una corsa con la promozione restituisce `draft_promoted`: rilettura e passaggio a submission.
5. Una submission incompleta rimane proposta: nessuna riga reale incompleta o fittizia. L'operatore può completare, correggere, accettare, rifiutare o lasciare pendenti le singole variazioni. Le decisioni applicate e i rifiuti si registrano nella stessa transazione.
6. Operazioni dipendenti hanno group_id indivisibile, ad esempio rimozione materiale e inserimento sostitutivo. Quantità espresse come base → nuovo valore; quantità contenitori a zero elimina la riga. In proposta l'eliminazione deve essere esplicita e approvabile; null, assente e false restano distinti, peso zero non elimina la riga.
7. Concorrenza: proposte basate su versioni precedenti vengono conservate, non rifiutate automaticamente né ribasate silenziosamente. La UI presenta base, corrente, proposta e fonti; l'applicazione richiede controllo della versione corrente e riconciliazione esplicita.
8. Allegati conservati una sola volta nell'archivio dell'agente, anche se superati; la piattaforma usa riferimenti/estratti, non copie ripetute.

Implementazione fisica: `order_drafts`, `order_submissions`, `order_intake_events`, con payload/variazioni JSON e riferimenti stabili alle righe; nessuna tabella parallela completa di order-items-draft.

### Viaggi: decisione e limite implementativo

Ordine in viaggio pianificato modificabile con avvisi e controlli dimensionali dell'intero convoglio. Dopo la partenza eventuali nuove informazioni devono interessare lo stato esecutivo corrente e non alterare l'origine. Un viaggio chiuso è terminale: esclusa la rettifica.

**Residuo:** l'intake non implementa nuovi comandi per applicare proposte all'esecuzione di viaggi iniziati. I guard esistenti bloccano le modifiche all'origine dopo avvio/chiusura. Non confondere questa protezione con la copertura completa del caso esecutivo. Capacità sconosciute e contenitori custom possono richiedere revisione manuale.

## API e autorizzazione

Contratto implementato in [API intake](../api/order-intake.md), Swagger 2.0.0, `/dev/api-docs` e `/dev/openapi.json`.

- API `/api/v1` solo Bearer Sanctum: identità agente attiva e capability sia sull'agente sia sul token; la sessione browser non basta.
- Bozze: lista/dettaglio, creazione, PATCH. Submission: lista/dettaglio e creazione. Ordini, item, viaggi, riferimenti e CER restano leggibili secondo capability.
- Rimosse le sette scritture dirette: creazione/modifica ordine, creazione/modifica/eliminazione item, creazione/modifica viaggio. L'agente non approva/promuove.
- Nuove capability: `drafts:read`, `drafts:write`, `submissions:read`, `submissions:create`. I vecchi token non vengono ampliati automaticamente. Gestione `/dev/agents` solo developer; grant obsoleti filtrati dalla UI.
- Scritture con Idempotency-Key, limiti payload/righe e versioni. Replay coerente per agente anche con token ruotato; chiave riutilizzata per contenuto diverso dà conflitto.
- Interfaccia umana `/order-intake`: sessione verificata, ruolo logistic/developer e CSRF.

## UX/UI approvata e implementata

- Area unica «Richieste da AI», tab Bozze/Integrazioni, filtri e paginazione; card sempre raggiungibile in dashboard Logistica. Notifica `order-intake-update` alla creazione bozza/proposta, non a ogni PATCH. Notifiche DB sincrone: test locale senza Redis/worker.
- Bozza usa gli stessi componenti del form ordine: `OrderFormSections.vue`, ItemRow/HolderRow e componenti comuni. Solo mandatory mancanti contornati error; opzionali vuoti neutri. Salva bozza consente incompletezza; promozione valida tutti i requisiti.
- Checklist sotto Fonti e contesto, aggiornata in tempo reale: requisiti completati restano visibili con check verde. Click apre il gruppo necessario, scorre al campo e attiva alone error temporaneo; supporto reduced-motion. Componenti `RequiredFieldsChecklist`, `useFormFieldNavigation`, resolver condiviso e requisiti verificati PHP/JS.
- Default confermati: Urgenza No; Sfuso No anche senza informazioni sui contenitori. Valori espliciti Sì preservati; altri valori non inventati.
- Data richiesta = ricezione del PRIMO messaggio (`source_received_at`, offset/Z), non lettura agente né creazione record. Presentazione Europe/Rome, mantenuta alle integrazioni; valore esplicito preservato. Senza timestamp fonte resta da compilare, nessun fallback a created_at.
- Integrazioni: confronto base/corrente/proposta, decisioni indipendenti e gruppi indivisibili, salvataggio review distinto dall'applicazione. Miglioramento grafico futuro richiesto senza proposta specifica ancora approvata.
- Polling ogni 15 secondi: confronto versioni e avviso passivo, nessuna sovrascrittura form. Corretti falso alert snake/camel case e blink dell'overlay globale: Axios `background:true` conserva gli interceptor di autenticazione.
- `/notification` apre di default su Non lette, anche dopo Azzera; Tutte resta disponibile.
- Codici ordine legacy mancanti: fallback leggibile «Ordine #ID», non generazione retroattiva di codici inventati.
- Convenzione app-wide in [DESIGN.md](../../DESIGN.md), stack attuale DaisyUI 4/Tailwind 3/Laravel 11. Upgrade DaisyUI 5/Tailwind 4 non eseguito.

## Evidenze e ambienti: mantenere separate le date

### Release intake del 30 novembre

Commit funzionale `0dc3099d591f15285bbb4b2c46c0677615163100`, push su feature/order-intake. Verifiche finali di quella release: 168 test backend / 1218 asserzioni, 25 file frontend e build; browser su 15 combinazioni pagina/viewport, temi e reduced-motion. Non ripetute durante questo salvataggio.

Jarvis: release verificata in [handoff](../qa/2026-11-30-jarvis-order-intake-release.md), con backup preventivo, migrazione intake, immagine `metallica-marcon-jarvis:0dc3099d591f`, app/worker/scheduler allineati e DB/Valkey preservati. Swagger aggiornato, vecchie scritture assenti, autenticazione controllata. Artefatti locali ignorati sotto `!RELEASE/0dc3099d591f15285bbb4b2c46c0677615163100/`. Jarvis ancora osservato su questa immagine durante l'intervento del 9 dicembre; nessuna nuova verifica live oggi.

### VPS test e ultima operazione sulle utenze

Esiste ora anche il test VPS, distinto dalla QA storica e da Jarvis. Recuperare indirizzi/infrastruttura dall'inventario Developer Platform `Inventory/matteo-vps.md`, sezione Metallica Marcon test. SSH alias `matteo-vps`, applicazione `/srv/apps/metallicamarcon-test`, progetto Compose `metallicamarcon-test`, file `compose.yaml`. Jarvis mantiene il proprio Docker: nessuna sua infrastruttura sostituita da questo intervento.

Il 9 dicembre, su richiesta esplicita, allineate da Jarvis al test VPS le due utenze richieste (developer/admin e logistica), inclusi hash password e stato di conferma email. **Entrambe erano già presenti: aggiornate sul posto, nessun duplicato creato.** Confronto finale positivo su hash, conferma email e unicità. Nessuna password in chiaro, token o sessione copiata; nessun hash salvato nei documenti. Non ripetere la sincronizzazione per semplice ripresa del contesto.

La presenza del commit corrente nel repository non prova la versione effettivamente attiva su VPS/QA. Il deploy VPS precedente è documentato dall'inventario; questa sessione non ha ricertificato i remoti. QA storica gestita separatamente dal PO: stato corrente da verificare prima di dichiarare allineamenti.

## Dati sintetici locali e ripresa

Demo esclusivamente locale: bozza #1, submission #1 contro ordine #929 (item 2045, quantità 3 → 2); ordine master non modificato dalla sola proposta. Bozza #1 corretta con ricezione **simulata** `2026-11-30T09:30:00+01:00` per verificare il default data. Non interpretarla come fonte reale e non assumere questi dati presenti sui remoti.

Documentazione AI canonica: `projects/orders-agent/laravel_platform_updates.md` nel repository AI, non sotto il vecchio `projects/email-ordini` e non sotto `projects/orders-agent/docs`. Commit documentale `67383df`; snapshot Swagger in `docs/metallica-marcon-api.json`. Registro revisioni mantenuto per volontà del PO: non rimuoverlo automaticamente.

Prossimi passi:

- Riprendere da questo checkpoint, [specifica](../design/2026-11-30-order-intake.md), [verifiche](../qa/2026-11-30-order-intake.md) e documento AI canonico; verificare Git prima di modificare.
- Collaudo end-to-end con agente reale e operatore Logistica, incluse integrazioni incomplete, protezioni umane e promozione concorrente.
- Approfondire riconciliazione, retention, assegnazione review ed eventuali comandi per lo stato esecutivo. Nessuna auto-purge notifiche concordata.
- Verificare su richiesta versione runtime e autorizzazioni token del test VPS/QA, senza dedurle da commit, issue o documenti storici.
- Nessuna chiusura o creazione automatica di GLE: usare solo MCP nativo per nuove richieste tracker.

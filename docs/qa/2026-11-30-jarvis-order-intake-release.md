# Rilascio Jarvis — Richieste da AI, 30 novembre 2026

Target autorizzato: https://mm.argentonmatteo.com, host jarvis-lan.
Sorgente: commit pubblicato del branch feature/order-intake; SHA e checksum nel release.json del pacchetto. Il repository AI pubblica separatamente contratto e snapshot Swagger.

## Contenuto

- API Agent 2.0: bozze/submission protette, letture operative conservate, sette scritture dirette rimosse. Nessun allargamento automatico delle capacità dei token. Permessi obsoleti esclusi dai form developer e dall'emissione di nuovi token.
- Gestione Logistica/developer, dashboard/menu, notifiche intake e default Non lette.
- Form ordini condiviso con bozze, mandatory error, checklist live con navigazione e highlight accessibile, polling senza overlay.
- Default Urgenza/Sfuso No; data richiesta dalla ricezione prima fonte source_received_at con timezone, senza fallback a creazione/lettura della bozza.
- Nessun trasferimento dei dati/bozze di test locali sul database Jarvis.

## Verifiche prima dell'esportazione

168 test backend (il conteggio include la regressione sui permessi legacy), 25 file frontend e build Vite. Composer 2.11.1 valido; JSON esempi e Swagger, integrità diff, route cache/clear verificati. Prove Chrome con fixture sintetiche documentate nelle [evidenze intake](2026-11-30-order-intake.md). Il warning sul bundle oltre 500 kB è preesistente.

## Procedura

1. Commit/push del sorgente e della documentazione autorizzati. Export da working tree pulito e commit presente su origin. `scripts/package-release.py --handoff docs/qa/2026-11-30-jarvis-order-intake-release.md`.
2. Preparazione immagine con scripts/prepare-jarvis-release.py: checksum, contesto esportato, sole variabili VITE pubbliche, permessi leggibili da www-data. Servizi attivi invariati durante la build.
3. Preflight DB: unica migrazione attesa `2026_11_30_120000_create_order_intake_tables`, crea order_drafts/order_submissions/order_intake_events. Dry-run prima della manutenzione.
4. Snapshot privato di DB/storage/config e immagini rollback; manutenzione breve e stop worker/scheduler. Attivazione dei soli tre servizi applicativi. Nessuna sostituzione di DB, Valkey o volumi.
5. Migrazione e cache applicative, storage link, riapertura app e worker/scheduler.
6. Verifica source hash, migrazioni, DB/Redis, sessione 720, Swagger 2.0, protezione API e rotte di scrittura rimosse, pagine UI autorizzate con richieste GET interne; asset e HTTPS/Cloudflare Access. Nessuna creazione di ordini operativi per lo smoke.

## Evidenza autorevole e rollback

Questo file è l'handoff incluso nel sorgente, non una certificazione anticipata di deploy. Esito, immagine, backup, commit e timestamp effettivi vengono scritti nella directory remota metallica-marcon-releases/{SHA}/ e nel marker storage/app/deployments/jarvis-release.json. I controlli post-deploy verificano che DB e Valkey abbiano stessi container e mount.

In caso di errore prima dell'attivazione, il servizio precedente continua. Se l'errore avviene dopo il cambio immagine, ripristinare il file di override e i tag rollback dei tre servizi; la migrazione è additiva e non richiede la cancellazione delle tabelle per ripristinare l'app precedente. Non eseguire un rollback distruttivo del DB automaticamente.

QA e main restano al loro stato corrente: il rilascio è del commit feature su Jarvis. Collaudo Logistica e integrazione con l'agente distinti dagli smoke tecnici. I token degli agenti vanno aggiornati esplicitamente da un developer per usare i nuovi endpoint.

# Richieste da AI — verifica locale 30 novembre 2026

Branch `feature/order-intake`, implementazione locale, nessun push/deploy QA o Jarvis. [Contratto API e migrazione](../api/order-intake.md), [piano](../design/2026-11-30-order-intake.md).

## Implementazione

Bozze parziali protette dalle correzioni umane; promozione transazionale tramite OrderWriter e mapping righe; submission contro ordini reali, gruppi indivisibili, completamento/correzione e decisioni parziali; review salvabile senza effetti operativi. I valori assoluti a zero rimuovono la riga dei contenitori, senza confondere null, false o peso zero. Il master resta fonte corrente, senza replay della cronologia.

UI `/order-intake`, menu e card Logistica, notifiche database `order-intake-update` sincrone alla sola creazione. Link storici conservati. Fonti e campi condivisi, selettori ricercabili, date-time-picker comune; avviso passivo per cambi bozza/review/master e nuove submission dello stesso ordine. Rilettura esplicita, senza sovrascrittura automatica dei form.

Le sette vecchie scritture Agent sono eliminate, con handler e capacità; restano le letture. Nuove capacità esplicite: i token esistenti non vengono ampliati. Swagger 2.0 generato dalle rotte. Nessuna autorizzazione Agent a promozione o decisioni web. Gestione umana consentita solo a logistic/developer.

Richiesta aggiuntiva: `/notification` apre su Non lette. Tutte selezionabile, Azzera ripristina Non lette. Il test copre notifiche lette, non lette e personali.

Migrazione `2026_11_30_120000_create_order_intake_tables` applicata sul DB locale: sole tre nuove tabelle, nessuna bonifica degli ordini esistenti.

## Verifiche

- Suite backend isolata SQLite: **163 test, 1172 asserzioni**, tutti passati. Nessun test automatico usa il DB locale.
- Suite frontend: **22 file**, tutti passati.
- Build Vite passata; rimane il warning preesistente sul bundle oltre 500 kB.
- Chrome headless, componenti effettivi con fixture sintetiche: 3 schermate × 375/768/1440 px, temi chiaro/scuro, reduced motion. Nessun overflow orizzontale o eccezione JavaScript; controlli con ID e label verificati. [Esiti](evidence/2026-11-30-order-intake/browser-results.json).
- Interazione review: nessuna preselezione; conferma inizialmente disabilitata; correzione quantità 0→1 rimuove l'avviso di eliminazione.
- Interazione bozza: Salva inizialmente disabilitato, abilitato alla modifica; richiesta inviata con data/items e promote, non con il nome interno del form. Risposta di validazione simulata conserva il testo e porta il focus al riepilogo errori. Il backend reale di promozione/validazione è coperto separatamente dai test HTTP.

Il controllo browser usa un harness locale, non una sessione operativa QA. Fixture e runner ripetibili in `tests/Browser/order-intake`. Per ripetere: build.mjs compila in una cartella /tmp; servirla via HTTP locale e avviare Chrome headless con remote debugging; probe.mjs legge INTAKE_UI_ORIGIN, CHROME_DEBUG_ORIGIN e INTAKE_EVIDENCE_DIR (default porte 8873/9338 e /tmp/mm-intake-ui).

## Limiti espliciti e collaudo

- Nessun collegamento autonomo a mailbox/archivio allegati: solo riferimenti opachi ed estratti ricevuti dall'agente. Correlazione thread/mail nel DB agente.
- Guard di pianificazione impediscono modifiche al sorgente dopo partenza/chiusura. La proposta resta consultabile; non sono stati introdotti nuovi comandi per applicarla allo stato esecutivo.
- Capacità del convoglio verificate conservativamente sugli ordini assegnati. Dati mancanti, equivalenze sconosciute e non standard richiedono verifica manuale nella gestione viaggio. Nessuna capienza stimata.
- Retention, assegnazione della review e riconciliazione avanzata restano temi successivi. Non viene introdotta una lease dell'agente.
- Collaudo integrato con l'agente e UAT Logistica ancora da eseguire. Nessun rilascio o stato tracker dedotto dai test locali.

## Aggiornamento form condiviso — 30 novembre 2026

`OrderFormSections` estratto dai form operativi e usato da Create, Edit e Draft, con gli stessi componenti materiali/contenitori e le stesse sezioni. Bozze: guida live sui mandatory `error`, metadati dei requisiti definiti nel backend e contratto verificato con fixture comuni PHP/JS; nessun bordo di incompletezza sugli opzionali. Urgenza default No, altri valori sconosciuti preservati. La modalità parziale evita le normalizzazioni al mount (quantità=1, flag=false, contatori=0). Totali con pesi mancanti indicati come da completare. Modalità ADR richiesta come gruppo di alternative.

Contesto sede letto dal backend e aggiornato in background al cambio selezione. Il nuovo endpoint web conserva autorizzazione logistic/developer e non è un'API Agent. Le integrazioni conservano la UI precedente.

Regressione: 165 test backend passati e successivi 16 test intake passati, 24 file frontend, build Vite. Browser su cinque schermate (gestione, bozza, integrazione, crea e modifica ordine) a 375/768/1440 px, senza overflow o eccezioni JS. Verificati default Urgenza=false, sfuso e peso mancanti in error, ADR/note/data fissa facoltativi neutri e quantità della nuova riga ancora vuota dopo la scelta Non sfuso. Nessun aggiornamento massivo a bozze o ordini già presenti nel DB.

Controllo ADR completato: HP e UN mancanti evidenziati; scelta modalità evidenziata sul gruppo e non su ogni singolo flag. Selezionando una modalità il bordo rosso del gruppo scompare. Evidenza: [materiale ADR in bozza](evidence/2026-11-30-order-intake/Draft-adr-1440.png).

## Checklist e default delle fonti

Checklist sotto Fonti e contesto, gruppi e contatore live. Check verdi derivati dai valori; nessuna spunta manuale, API o polling aggiuntivo. Facoltativi esclusi, condizioni condivise con i bordi error. Navigazione riutilizzabile: apertura della sola sezione, focus su input/select/date/CER/gruppo ADR, scroll centrato e alone error fade-in/out, variante statica con reduced motion e pulizia dopo utilizzo/unmount. RegistryForm riusa la risoluzione dei controlli, evitando duplicati.

Default aggiuntivi confermati dal PO: Sfuso=No anche senza contenitori, mantenendo Sì esplicito. Data richiesta dalla ricezione del primo messaggio (source_received_at con timezone), non da creazione della bozza o lettura dell'agente; follow-up invariato, valore esplicito preservato. Nessun timestamp fonte noto: campo da completare. Nessuna bonifica/invenzione di date sulle bozze pregresse. I valori operativi seguono il wall-clock Europe/Rome già usato dalla UI, conservando il timestamp originale nelle evidenze.

167 test backend / 1214 asserzioni, 25 file frontend e build passati. Test timestamp: prima mail precedente alla creazione, follow-up, cambio giorno con ora legale, data esplicita e rifiuto di timestamp senza timezone. Browser: completamento live incluso peso zero/booleani No, apertura sezione chiusa, selettore cliente anziché pulsante cancella, data, modalità ADR senza selezione accidentale, animazione normale/ridotta e rimozione dell'alone. Nessun deploy.

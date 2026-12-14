# Deploy

Ogni ambiente è un checkout di questo repo sul server, in
`/srv/apps/metallicamarcon-<ambiente>`, con il suo `.env` (che contiene
`DEPLOY_ENV`), il suo `storage/` e il suo database. Il deploy avviene **sul
server**: build dell'immagine, dump del database, migrazioni, riavvio. Dalla
workstation si lancia solo il comando, via SSH.

| Ambiente | Cosa contiene | Come si aggiorna |
|---|---|---|
| test | un branch (oggi `feature/order-intake`) | `scripts/deploy-test.sh [<branch>]` dalla workstation; automatico a ogni push quando sarà attivo il webhook GitHub → n8n (Developer Platform `Roadmap/matteo-vps-ci-deploy.md`) |
| qa | una release (tag `vX.Y.Z` annotato su `main`) | `scripts/deploy-qa.sh vX.Y.Z` |
| prod | la stessa release, approvata in qa | `scripts/deploy-prod.sh vX.Y.Z` (chiede di riscrivere la versione) |

## Release

1. Su `main`, creare il tag annotato con le note di rilascio:
   `git tag -a v2.5.13 -m "v2.5.13: <note>" && git push origin v2.5.13`.
   I tag non si spostano: una correzione è un nuovo tag (`v2.5.14`).
2. `scripts/deploy-qa.sh v2.5.13`, poi UAT.
3. UAT superato: `scripts/deploy-qa.sh --approve v2.5.13`.
4. `scripts/deploy-prod.sh v2.5.13`. Prod rifiuta i tag non approvati in qa
   o approvati per un commit diverso.

Hotfix urgente senza passare da qa:
`scripts/deploy-prod.sh v2.5.14 --skip-qa-approval '<motivo>'` (resta
registrato).

## Rifiuti di sicurezza

- qa e prod accettano solo tag annotati raggiungibili da `main`; un nome di
  branch viene rifiutato.
- Un tag spostato sul remote viene rifiutato.
- Una versione più vecchia di quella installata richiede
  `--allow-downgrade`: il codice torna indietro, lo schema del database no.
- Un `.env` copiato da un altro ambiente viene rifiutato: la cartella deve
  chiamarsi `metallicamarcon-<DEPLOY_ENV>`.
- File tracciati modificati sul server: deploy rifiutato.

## Rollback

Il deploy stampa i comandi di rollback alla fine: release precedente con
`--allow-downgrade`, oppure, immediato, le immagini `:pre-deploy` senza
rebuild. I dati non tornano indietro da soli: il dump fatto prima delle
migrazioni è in `backups/`.

## Stato sul server

`.releases/` (non versionata) in ogni checkout:

- `current`: release e commit installati;
- `history.log`: ogni deploy e approvazione, con data e autore;
- `approved/<tag>` (solo qa): le release approvate per prod.

`DEPLOY_HOST` cambia l'alias SSH del server (default `matteo-vps`).

# Richieste da AI — piano di implementazione

Branch feature/order-intake. Contratto condiviso nel repository metallica-marcon-agentic-ai, projects/orders-agent/laravel_platform_updates.md, sezioni 17–18.

1. Bozze parziali, submission con gruppi atomici, eventi; validazione allowlist e transazioni con lock.
2. API Bearer con capacità dedicate e idempotenza; rimozione delle scritture dirette su ordini/materiali/viaggi; letture conservate. Token esistenti non acquisiscono nuovi permessi.
3. Gestione Logistica: Bozze/Integrazioni, completamento e promozione, decisioni esplicite, dashboard e notifiche non rumorose.
4. OpenAPI generata dalle rotte effettive e documentazione di migrazione.
5. Test isolati dei confini e regressione, build e verifica UI.

Il mapping mail/thread resta nell'agente. Fonti opache nella piattaforma. Nessuna conferma AI, nessun replay della cronologia per leggere il master. Una bozza promossa è storica e non più modificabile. Proposte obsolete conservate per riconciliazione; versione corrente ricontrollata al salvataggio. Nessun deploy implicito.

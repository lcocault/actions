# Actions

Gestionnaire de tâches (API REST, MCP, portail web). Voir [CLAUDE.md](CLAUDE.md), [BACKLOG.md](BACKLOG.md), [docs/architecture.md](docs/architecture.md).

## État (local uniquement)

**Existant**
- Schéma PostgreSQL : migrations `0001` (tâches, dépendances, refus des cycles par trigger), `0002` (état et date de clôture) `0003` (projet en liste fermée et conclusions), `0004` (projets configurables : table `projects`, la catégorie `Pro`/`Perso` d'une tâche découle de son projet; six projets créés : `MS-HR` Pro; `Jardin/Maison`, `OPF`, `Erendil` Perso; accueils `Divers Pro` et `Divers Perso`), `0005` (importance d'une tâche : `Mineure` par défaut, `Majeure`, `Critique`) et `0006` (limiteur de tentatives de connexion, sans adresse IP en clair).
- Couche commune `src/Application` : créer, lire, lister (filtres état, catégorie, projet et importance), modifier, supprimer une tâche; gérer ses actions requises; changer son état (À faire, En cours, Terminée). Terminer une tâche périodique crée l'occurrence suivante.
- API REST `/api/v1` : `GET`/`POST /projects`, `GET`/`PATCH`/`DELETE /projects/{id}` (la catégorie d'une tâche n'est plus saisie : `category` est refusée en écriture, `project` est obligatoire; `importance` facultative, `Mineure` par défaut, filtre `?importance=`), `GET`/`POST /tasks`, `GET`/`PATCH`/`DELETE /tasks/{id}` (`PATCH` avec `status` pour changer l'état), `PUT`/`DELETE /tasks/{id}/required-actions/{id}`, `GET /health`. Contrat et codes d'erreur : [docs/architecture.md](docs/architecture.md).
- Portail web (tranches B1 et B2) : connexion par mot de passe unique, session `HttpOnly`, `SameSite=Strict`, `Secure` sous HTTPS; expiration après 30 minutes d'inactivité ou 8 heures au total; déconnexion par POST protégé CSRF. Les tentatives sont limitées à cinq par adresse cliente sur 15 minutes. Après connexion, `GET /` redirige vers `/tasks`. Pages HTML rendues par le serveur, sans JavaScript : liste (filtres état, catégorie, projet configuré, importance, « masquer les terminées »; champ « Importance » sans option vide; la catégorie découle du projet, il n'y a plus de champ Catégorie dans les formulaires), détail, création, modification, suppression avec page de confirmation (refusée si la tâche est requise par d'autres), ajout et retrait d'actions requises, changement d'état (boutons Démarrer, Terminer, Remettre à faire, Rouvrir; terminer une tâche périodique crée l'occurrence suivante; rouvrir une périodique terminée passe par une page d'avertissement). Projets : `/projects` (liste avec catégorie et nombre de tâches), `/projects/new`, `/projects/{id}/edit`, `/projects/{id}/delete` (confirmation; refusée si le projet contient des tâches) et la vue projet `/projects/{id}` (synthèse par état et matrice d'Eisenhower importance x urgence; la date du jour est celle d'Europe/Paris). Protections : contrôle de `Host` (`PORTAL_ALLOWED_HOSTS`), `Origin` et jeton CSRF sur les `POST`, en-têtes de sécurité, échappement systématique. Contrat des pages : [docs/architecture.md](docs/architecture.md).
- API REST `/api/v1` (sauf `GET /api/v1/health`) et MCP (`POST /mcp`) : exigent un en-tête `Authorization` avec un jeton Bearer. Une absence ou valeur incorrecte renvoie 401 avant tout cas d'usage. La REST vérifie aussi `Host` via `REST_ALLOWED_HOSTS`.
- Créneaux réservés (#19) : REST et MCP offrent upsert unitaire, import partiel limité à 100 éléments, suppression et liste temporelle. Les réponses d’upsert incluent `conflicts`, encore vide jusqu’à la livraison de #20. `IMPORT_BEARER_TOKEN` autorise uniquement les opérations de créneaux réservés; `AUTH_BEARER_TOKEN` autorise également ces opérations.
- MCP (`POST /mcp`) : outils des tâches, `list_projects`, `ping` et outils réservés `upsert_reserved_slot`, `import_reserved_slots`, `delete_reserved_slot`, `list_reserved_slots`; les schémas sont présents dans `tools/list`. Mêmes règles, champs et codes d'erreur que REST (texte JSON; erreur d'outil : `isError: true`). Contrat : [docs/architecture.md](docs/architecture.md).

**Non fait** : déploiement AlwaysData (aucune migration lancée hors local).

## Démarrage local

Raccourci : `bin/start` démarre PostgreSQL, applique les migrations et lance le serveur web; le portail est alors sur http://127.0.0.1:8080/; `bin/stop` arrête tout (`--purge` supprime aussi les données locales). Sans PHP natif, l'image Docker `actions-php-dev` est construite au besoin. Procédure manuelle ci-dessous.

Prérequis : PHP >= 8.3 avec `pdo_pgsql`, Composer, Docker ou Podman.

1. `cp .env.example .env`, puis remplacer les mots de passe `changez-moi` (`.env` est ignoré par Git). Générer `AUTH_BEARER_TOKEN`, `IMPORT_BEARER_TOKEN` et `PORTAL_LOGIN_RATE_LIMIT_KEY` avec des appels séparés à `openssl rand -hex 32`; les deux jetons doivent être distincts. Générer le hash du mot de passe sans le conserver en clair : `read -rs -p "Mot de passe du portail : " PORTAL_PASSWORD; printf '\n'; PORTAL_PASSWORD="$PORTAL_PASSWORD" php -r 'echo password_hash(getenv("PORTAL_PASSWORD"), PASSWORD_DEFAULT), PHP_EOL;'; unset PORTAL_PASSWORD`, puis copier le résultat dans `PORTAL_PASSWORD_HASH`. Renseigner ces variables avant de démarrer; le chargement échoue explicitement si elles manquent ou sont invalides. Si le port 5432 est pris, changer `DB_PORT` (utilisé aussi pour publier le conteneur).
2. `docker compose up -d` (PostgreSQL 17, lié à `127.0.0.1`).
3. Base de test : `docker compose exec postgres createdb -U actions actions_test`.
4. `composer install`.
5. `php bin/migrate` (applique les migrations en attente; rejouable). `php bin/migrate status` liste appliquées/en attente.
6. `php -S 127.0.0.1:8080 -t public public/index.php`.
7. Vérifier : `curl http://127.0.0.1:8080/api/v1/health` (200 `{"status":"ok","database":"ok"}`), portail sur `/` (redirige vers `/tasks`), MCP : `POST /mcp` (JSON-RPC).

### Client MCP (local)

Le client doit pouvoir envoyer l'en-tête d'autorisation requis avec sa requête HTTP. La configuration client qui ajoute cet en-tête dépend du logiciel; la compatibilité de Claude Code n'a pas été vérifiée. L'ancienne commande `claude mcp add` sans en-tête n'est donc pas suffisante.

`POST /mcp` exige l'en-tête HTTP `Authorization` avec le schéma `Bearer`. `AUTH_BEARER_TOKEN` donne accès à tous les outils; `IMPORT_BEARER_TOKEN` n'autorise que `initialize`, `tools/list` (où seuls les quatre outils réservés sont exposés) et les appels à ces outils. Il refuse (403) un `Host` absent de `MCP_ALLOWED_HOSTS` (défaut : `127.0.0.1`, `localhost`, `[::1]`) et un `Origin` absent de `MCP_ALLOWED_ORIGINS`; il répond 400 si `MCP-Protocol-Version` est présent et non supporté (`2025-06-18`, `2025-03-26`). Le contenu des tâches est du texte libre renvoyé au modèle; `confirm: true` protège d'un appel accidentel, pas d'un texte hostile : laisser l'approbation d'outil du client activée pour `delete_task`. Compatibilité de Claude Code avec l'envoi d'un en-tête d'autorisation : non vérifiée à ce jour.

Le portail refuse (403) toute requête dont l'en-tête `Host` n'est pas `127.0.0.1`, `localhost` ou `[::1]` (protection contre le « DNS rebinding »). Pour un autre nom d'hôte local, le déclarer dans `PORTAL_ALLOWED_HOSTS` (`.env`, noms séparés par des virgules, sans port). La REST utilise de même `REST_ALLOWED_HOSTS`; sa valeur vide autorise les hôtes locaux par défaut. Ne pas exposer les interfaces hors TLS; la transmission de l'en-tête `Authorization` et l'adresse cliente de confiance sur AlwaysData restent à vérifier.

### Authentification et variables d'environnement

`AUTH_BEARER_TOKEN` est le jeton utilisateur commun à REST et MCP (au moins 32 caractères); il autorise les opérations ordinaires et les créneaux réservés. `IMPORT_BEARER_TOKEN`, distinct et d’au moins 32 caractères, est limité aux opérations REST/MCP des créneaux réservés (et à MCP `initialize`, `tools/list` pour les quatre outils réservés). Les clients envoient le jeton choisi dans `Authorization` avec le schéma `Bearer`. Seul `GET /api/v1/health` est public. `PORTAL_PASSWORD_HASH` contient uniquement le résultat de `password_hash()`, jamais le mot de passe. `PORTAL_LOGIN_RATE_LIMIT_KEY` est une clé HMAC distincte (au moins 32 caractères); elle sert à calculer l'empreinte non réversible des adresses clientes dans `portal_login_attempts`. Le compteur est atomique en PostgreSQL, bloque à partir de la sixième tentative dans la fenêtre de 15 minutes et supprime les anciennes empreintes après un jour. L'adresse provient de `REMOTE_ADDR`; aucun en-tête transféré par un proxy n'est considéré fiable par défaut.

### Créneaux réservés (REST et MCP)

Les instants sont RFC 3339 avec décalage explicite; les périodes sont semi-ouvertes `[début, fin)`. `gmail` exige la catégorie `Perso`, `outlook` `Pro`. `conflicts` est actuellement toujours `[]`; l’issue #20 y ajoutera les tâches `scheduled` en chevauchement.

```sh
export AUTH_HEADER="$(printf '%s %s' Bearer "$AUTH_BEARER_TOKEN")"
# Pour limiter le client aux créneaux réservés :
# export AUTH_HEADER="$(printf '%s %s' Bearer "$IMPORT_BEARER_TOKEN")"

# Upsert unitaire : 201 à la création, 200 à la mise à jour
curl -X PUT http://127.0.0.1:8080/api/v1/reserved-slots \
  -H "Authorization: ${AUTH_HEADER}" -H 'Content-Type: application/json' \
  -d '{"source":"gmail","external_id":"event-1","title":"Réunion","starts_at":"2026-12-01T10:00:00+01:00","ends_at":"2026-12-01T11:00:00+01:00","category":"Perso"}'

# Import partiel : 100 éléments maximum, un résultat par index
curl -X POST http://127.0.0.1:8080/api/v1/reserved-slots/import \
  -H "Authorization: ${AUTH_HEADER}" -H 'Content-Type: application/json' \
  -d '{"items":[{"source":"gmail","external_id":"event-1","title":"Réunion","starts_at":"2026-12-01T10:00:00Z","ends_at":"2026-12-01T11:00:00Z","category":"Perso"},{"source":"outlook","external_id":"event-2","title":"Point","starts_at":"2026-12-01T12:00:00Z","ends_at":"2026-12-01T13:00:00Z","category":"Pro"}]}'

# Liste par période et catégorie facultative
curl -G http://127.0.0.1:8080/api/v1/reserved-slots \
  -H "Authorization: ${AUTH_HEADER}" \
  --data-urlencode 'starts_at=2026-12-01T00:00:00Z' --data-urlencode 'ends_at=2026-12-02T00:00:00Z' \
  --data-urlencode 'category=Perso'

# Suppression à l'unité
curl -X DELETE http://127.0.0.1:8080/api/v1/reserved-slots/gmail/event-1 \
  -H "Authorization: ${AUTH_HEADER}"
```

Les mêmes opérations MCP sont `upsert_reserved_slot`, `import_reserved_slots`, `list_reserved_slots` et `delete_reserved_slot`. Le client découvre leurs `inputSchema` avec `tools/list`, puis envoie `tools/call`; exemples d’arguments :

```json
{"name":"upsert_reserved_slot","arguments":{"source":"gmail","external_id":"event-1","title":"Réunion","starts_at":"2026-12-01T10:00:00Z","ends_at":"2026-12-01T11:00:00Z","category":"Perso"}}
{"name":"import_reserved_slots","arguments":{"items":[{"source":"gmail","external_id":"event-1","title":"Réunion","starts_at":"2026-12-01T10:00:00Z","ends_at":"2026-12-01T11:00:00Z","category":"Perso"}]}}
{"name":"list_reserved_slots","arguments":{"starts_at":"2026-12-01T00:00:00Z","ends_at":"2026-12-02T00:00:00Z","category":"Perso"}}
{"name":"delete_reserved_slot","arguments":{"source":"gmail","external_id":"event-1"}}
```

Un lot de plus de 100 éléments est refusé globalement avec HTTP 422 / `batch_too_large`; les entrées invalides d’un lot dans la limite sont rejetées individuellement et les autres sont enregistrées. Les erreurs utilisent `{ "error": { "code": "...", "message": "...", "details": {} } }` (details absent quand vide).

Préfixe d'URL : `APP_BASE_PATH` (ex. `/actions`, vide par défaut = aucun préfixe) fait servir portail, REST et MCP sous ce préfixe (`/actions/tasks`, `/actions/api/v1/...`, client MCP : `http://cocault.alwaysdata.net/actions/mcp`). Valeur invalide : erreur 500 au chargement. Avec `php -S`, seul le fichier statique préfixé `/actions/assets/portal.css` est servi par le routeur; cette adaptation ne concerne pas le serveur de production. Les icônes SVG sont intégrées au HTML. Voir [docs/architecture.md](docs/architecture.md).

## Tests

- `composer test` : tout (Unit, Http, Integration; les tests d'intégration exigent PostgreSQL et la base `actions_test`, et échouent si elle est absente).
- `composer test:unit` : Unit + Http, sans base.

## Migrations

Fichiers `database/migrations/NNNN_nom.sql`, voir [database/migrations/README.md](database/migrations/README.md). Refusées hors `APP_ENV` `local`/`test`.

Avant `0004` sur une base qui contient déjà des tâches : sauvegarde (`pg_dump`), puis `php bin/report-project-conflicts` (lecture seule; code de sortie 1 et liste des tâches dont la catégorie diffère de celle de leur projet), arbitrage manuel, puis `php bin/migrate`.

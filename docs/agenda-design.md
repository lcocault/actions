# Conception de l’agenda et de l’authentification

État de cette note : **proposé**. Les décisions déjà données dans l’issue #16 sont rappelées comme telles; les choix d’architecture ci-dessous restent soumis à validation. Le Developer ne les implémente pas avant validation.

## Existant vérifié

- `Project` est géré par `ProjectService` et `ProjectRepository`; sa catégorie (`Pro` ou `Perso`) est la source de catégorie des tâches. Une tâche ne porte pas sa propre catégorie.
- `TaskService` est le cas d’usage commun aux adaptateurs REST, MCP et portail. `TaskRepository` contient le SQL paramétré; les adaptateurs traduisent les entrées/sorties et ne portent pas les règles métier. `Bootstrap` injecte les mêmes services dans les trois interfaces.
- Le statut actuel est `todo`, `in_progress` ou `done` (`TaskStatus`); `tasks.completed_at` est contraint en base par rapport à `done`. Les plages planifiées et les réunions n’existent pas.
- Le portail rend des pages PHP côté serveur. `PortalAdapter` contrôle `Host`; sur les POST, il contrôle `Origin` quand celui-ci est présent, puis exige `_csrf` en session et le compare avec `hash_equals`. `NativeSession` utilise le cookie `actions_session` (`HttpOnly`, `SameSite=Strict`, `Secure` si HTTPS). Il n’existe pas encore de formulaire de connexion ni de session authentifiée.
- MCP contrôle `Host` et, si `Origin` est présent, l’autorise selon `MCP_ALLOWED_ORIGINS`. REST n’a actuellement ni authentification ni contrôle `Host`/`Origin` propre. Ces contrôles ne sont pas une authentification.
- Les migrations existantes vont de `0001` à `0005`. `bin/migrate` applique les fichiers `NNNN_description.sql` dans une transaction chacun, vérifie les checksums dans `schema_migrations`, et n’a pas de migrations « down ». Une migration appliquée n’est jamais réécrite. L’outil refuse les migrations en production sauf autorisation explicite.
- Références de vérification : `src/Application/TaskService.php`, `TaskStatus.php`, `TaskRepository.php`, `ProjectService.php`; `src/Bootstrap.php`; `src/Portal/PortalAdapter.php`, `NativeSession.php`; `src/Mcp/McpAdapter.php`; `src/Rest/RestAdapter.php`; `database/migrations/README.md`, `bin/migrate`.

## Exigences déjà arrêtées pour le chantier

Les éléments suivants sont des décisions fonctionnelles données dans l’issue #16, et non des propositions de cette note :

- Une réunion a une catégorie `Pro` ou `Perso`; une tâche hérite de la catégorie de son projet.
- Le workflow cible est `todo` → `scheduled` → `in_progress` → `done`; `scheduled` → `todo` est permis.
- Planifier une tâche est refusé si un prérequis n’est pas dans `scheduled`, `in_progress` ou `done`. Si le prérequis est `scheduled`, sa fin doit précéder strictement le début de la tâche. Une modification ultérieure de plage qui casserait cette règle est refusée.
- La planification d’une tâche est refusée si elle chevauche une réunion ou une autre tâche `scheduled`, toutes catégories confondues.
- L’import d’une réunion est accepté même en conflit avec une tâche `scheduled`; le conflit est signalé, la tâche n’est pas modifiée.
- La suppression d’une réunion à la source se répercute par une suppression unitaire REST ou MCP demandée par l’automatisation. Il n’y a pas de synchronisation par fenêtre; l’import en lot fait des upserts.
- Le titre source d’une réunion est conservé tel quel. Une tâche `scheduled` dont la plage est dépassée reste `scheduled`, est signalée à la lecture et n’est remise en `todo` que manuellement.
- REST et MCP utilisent un jeton Bearer; le portail utilise un mot de passe unique et une session.

## Modèle proposé

### Réunions : `reserved_slots`

Une réunion importée est un créneau réservé indépendant des tâches.

| Champ proposé | Type PostgreSQL | Règle |
|---|---|---|
| `id` | `bigint GENERATED ALWAYS AS IDENTITY` | Clé primaire interne |
| `source` | `text` | Liste fermée : `gmail` ou `outlook` |
| `external_id` | `text` | Identifiant stable de l’événement fourni par la source, non blanc et limité à 512 caractères |
| `title` | `text` | Titre original exact, non blanc et limité à 255 caractères; aucune normalisation ni troncature |
| `starts_at`, `ends_at` | `timestamptz` | Instants; `ends_at > starts_at` |
| `category` | `text` | `Perso` pour `gmail`, `Pro` pour `outlook`; contrainte en base |
| `created_at`, `updated_at` | `timestamptz` | Horodatages UTC par défaut |

La clé d’upsert proposée est `(source, external_id)`, avec unicité en base. L’identifiant d’un fournisseur ne doit pas être confondu avec le titre ni avec l’identifiant interne. Cette clé évite une collision entre fournisseurs; la catégorie est une propriété vérifiée et non la clé d’identité. Une mise à jour conserve `created_at` et rafraîchit `updated_at`. Une suppression unitaire utilise la même identité et renvoie une erreur explicite si aucun créneau n’existe.

Alternative écartée : `(category, external_id)` seul. La catégorie ne désigne pas nécessairement de façon durable un espace de noms d’identifiants. Le couplage source/catégorie est vérifié lors de l’écriture.

### Plage d’une tâche

Ajouter `scheduled_start_at` et `scheduled_end_at` (`timestamptz`, nullables) à `tasks`. Le statut `scheduled` exige les deux valeurs; tout autre statut exige qu’elles soient nulles. Cette équivalence est garantie par un `CHECK` en base. La fin doit toujours être postérieure au début. La plage est une propriété de la tâche, pas une entité réutilisable.

**Une seule plage par tâche.** Cela correspond au besoin actuel et conserve une relation simple entre une tâche et son statut. Plusieurs plages impliqueraient une table d’occurrences, une sémantique de statut et de dépendances plus complexe, sans besoin exprimé. Si le besoin évolue vers du travail fractionnable, une décision de modèle séparée sera requise plutôt que d’ajouter silencieusement des plages multiples.

Le début et la fin représentent des instants absolus. Les interfaces machine acceptent des dates-heures RFC 3339 avec décalage explicite; une date-heure sans fuseau/décalage est refusée. La base utilise `timestamptz` (instant normalisé par PostgreSQL; ce n’est pas une chaîne UTC conservée telle quelle). Les sorties machine sont sérialisées en UTC avec `Z`; le portail affiche et saisit en `Europe/Paris`. Une heure locale inexistante au passage à l’heure d’été est refusée; une heure locale ambiguë au retour à l’heure d’hiver doit être désambiguïsée par son décalage UTC.

## Comparaison des plages

- Les intervalles sont **semi-ouverts** : `[début, fin)`. Deux plages adjacentes, où la première finit exactement au début de la seconde, ne se chevauchent pas.
- Il y a chevauchement si `a.start < b.end AND a.end > b.start`. Cette règle s’applique aux réunions, aux tâches planifiées et aux limites des plages demandées par une vue d’agenda.
- La seule durée minimale métier proposée est une durée strictement positive (`fin > début`). Aucun minimum arbitraire (par exemple 15 ou 30 minutes) n’est imposé. L’interface de saisie peut proposer une précision à la minute, sans interdire aux interfaces machine une précision plus fine si les fournisseurs la transmettent.
- Les plages passées sont valides. Une plage est « dépassée » lorsque son `ends_at` est inférieur ou égal à l’instant courant; ce signal est calculé à la lecture, sans mutation de statut.

## Règles de cohérence et de concurrence

La validation des plages, des dépendances et des chevauchements vit dans un cas d’usage `Application` partagé, appelé par REST, MCP et portail. Les adaptateurs ne dupliquent pas ces règles. Le dépôt utilise des requêtes paramétrées. Les validations multi-lignes et les écritures sont exécutées dans une transaction.

Pour éviter que deux planifications concurrentes créent un chevauchement, et qu’un import de réunion passe en même temps qu’une planification, toutes les mutations pertinentes (planifier/modifier/déplanifier, statut ayant un effet sur la planification, upsert de réunion) prennent le même verrou transactionnel PostgreSQL avant les contrôles. Un verrou consultatif transactionnel est déjà utilisé par le trigger anti-cycle actuel; sa réutilisation évite une dépendance d’extension PostgreSQL. L’upsert de réunion conserve son acceptation en cas de conflit, puis retourne les tâches conflictuelles constatées sous le verrou. Le conflit n’est pas stocké : il est recalculable à la lecture et disparaît si l’un des créneaux concernés change ou est supprimé.

Les décisions fournies fixent les contrôles lors de la planification et d’une modification de plage, mais ne précisent pas tous les changements de statut ou de dépendance postérieurs. Propositions à valider avant implémentation :

1. Une transition `scheduled` → `in_progress` ou `done` efface les deux bornes et libère la plage; `scheduled` → `todo` les efface également. Cela maintient l’invariant « plage présente si et seulement si statut `scheduled` ».
2. Refuser le retour d’un prérequis `scheduled` vers `todo` tant qu’une tâche planifiée dépend de lui, plutôt que d’invalider sa planification. De même, refuser l’ajout d’un prérequis incompatible à une tâche déjà planifiée.
3. Les réunions peuvent être importées en conflit; en revanche, une modification de la plage d’une réunion reste un upsert accepté et recalcule les conflits, comme l’import initial.

## Authentification proposée

### REST et MCP

Toutes les routes métier REST (`/api/v1/...`) et toutes les requêtes MCP (`POST /mcp`) exigent un jeton porteur transmis explicitement dans l’en-tête `Authorization` (et non un cookie). Une absence, une forme incorrecte ou une valeur invalide renvoie `401` avant l’appel d’un cas d’usage. Aucune valeur de jeton n’est enregistrée en base, en réponse ou dans les journaux. La comparaison est effectuée en temps constant (`hash_equals`).

**Deux secrets distincts**, configurés hors dépôt :

- jeton utilisateur, autorisant les cas d’usage REST et MCP ordinaires;
- jeton d’import, limité aux opérations de créneaux réservés (upsert, suppression unitaire et lecture nécessaire à l’import).

L’automatisation reçoit uniquement le jeton d’import. Cette séparation limite l’impact d’une fuite et permet une rotation indépendante. Aucun compte ni rôle général n’est ajouté. Alternative écartée : un secret partagé unique, plus simple mais impossible à révoquer sans interrompre les deux usages. Les variables de configuration exactes seront fixées avant l’implémentation; elles doivent être obligatoires en production, distinctes, jamais versionnées ni journalisées.

Le jeton n’est pas un cookie envoyé automatiquement par le navigateur : les appels REST/MCP authentifiés n’utilisent donc pas le jeton CSRF du portail. `Host` et `Origin` restent des défenses supplémentaires, jamais des substituts au Bearer. Le portail vérifie déjà `Host`; MCP vérifie déjà `Host` et les origines configurées. REST ne fait actuellement aucun de ces contrôles : ajouter un contrôle `Host` configuré pour REST est proposé, sans traiter `Origin` comme preuve d’identité. La transmission de `Authorization` à PHP/FastCGI chez AlwaysData est **non vérifiée** et bloque tout déploiement tant qu’un essai n’a pas confirmé le comportement.

### Portail

Le portail conserve son formulaire HTML et sa session native. La page de connexion crée une session non authentifiée et un formulaire avec le jeton CSRF existant; son POST suit le même contrôle `Origin` et `_csrf` que les autres POST. Après vérification du mot de passe par `password_verify` contre un hash configuré hors dépôt, l’identifiant de session est renouvelé et la session est marquée authentifiée. Les pages métier, y compris les lectures, sont protégées; la connexion et les ressources strictement nécessaires à celle-ci sont les seules exceptions. La déconnexion est un POST protégé par CSRF et détruit la session. Une expiration d’inactivité et une limite de durée de session sont requises; l’expiration invalide l’accès métier. Ne jamais journaliser le mot de passe, son hash, les jetons CSRF ni les secrets Bearer.

Le jeton CSRF reste requis pour toute écriture du portail, y compris connexion et déconnexion; `Origin` absent reste accepté selon le mécanisme existant, mais s’il est présent il doit correspondre à `Host` et au port. Ne pas assouplir les protections déjà testées. Le cookie conserve `HttpOnly`, `SameSite=Strict` et `Secure` sous HTTPS; la session doit être renouvelée après connexion et détruite à la déconnexion.

La limitation des essais de connexion échoués exigée par l’issue #17 doit être persistante et atomique; proposition : petit compteur PostgreSQL avec fenêtre d’expiration, indexé par empreinte HMAC de l’adresse cliente plutôt que par une adresse en clair, et nettoyage des entrées expirées. Le stockage de l’adresse transmise par un proxy doit être vérifié avant de choisir la source d’adresse et le seuil. Ne pas dépendre d’un service externe ou d’un stockage local supposé disponible.

## Découpage proposé des migrations

Le dépôt possède actuellement les migrations `0001` à `0005`. Découper les changements pour que chaque migration soit additive, traçable et cohérente avec une tranche; adapter les numéros aux fichiers réellement présents à l’implémentation.

1. **Authentification (issue #17)** : si le limiteur persistant proposé est validé, ajouter une table dédiée aux tentatives de connexion, sans table d’utilisateurs ni stockage des jetons/mots de passe. Sinon, documenter explicitement le mécanisme de remplacement avant d’attribuer ce numéro.
2. **Créneaux réservés (issue #18)** : créer `reserved_slots`, ses contraintes `CHECK` et sa contrainte unique `(source, external_id)`, ainsi que les index nécessaires aux recherches temporelles.
3. **Planification des tâches (issue #20)** : ajouter les deux colonnes nullables, élargir le `CHECK` des statuts à `scheduled`, et ajouter les contraintes de cohérence statut/plage et de durée. Les tâches existantes conservent leur état et reçoivent deux valeurs nulles; aucun backfill de rendez-vous n’est inventé.

Ne pas réécrire `0001`–`0005`, ne pas créer de migrations « down ». La mention « migration réversible » dans les issues #18 et #20 est à corriger : elle contredit la politique validée du dépôt. Une correction après application passe par une migration additive ultérieure ou une restauration de sauvegarde, selon décision explicite. Exécuter `php bin/migrate status`, sauvegarder avant toute migration opérationnelle, appliquer avec `php bin/migrate` seulement après autorisation explicite, puis vérifier contraintes, unicité, nombre d’enregistrements et comportement temporel. AlwaysData n’a aucune migration appliquée et aucun déploiement n’est autorisé par cette note.

## Ordre des issues du chantier

Ordre recommandé, compte tenu des dépendances et de l’authentification exigée avant toute exposition :

1. **#16 — Cadrage** : cette note et validation utilisateur.
2. **#17 — Authentification** : avant toute route métier publique; le refus des requêtes API sans jeton valide et la protection de la connexion portail sont des prérequis de sécurité.
3. **#18 — Créneaux réservés, modèle et couche commune** : après #16; peut être développé en parallèle de #17 si le travail est isolé, sans exposition.
4. **#20 — Statut `scheduled`, plage et règles de planification**, et **#19 — REST/MCP des créneaux** : après #17 et #18. #20 doit également dépendre de #17 puisque son périmètre expose REST/MCP; ajouter cette dépendance à l’issue. #19 et #20 sont parallélisables une fois leurs contrats communs stabilisés.
5. **#21 — Portail, planifier/déplanifier** : après #17 et #20.
6. **#22 — Portail, vue agenda** : après #17, #19 et #20.
7. **#23 — Lecture consolidée REST/MCP** : après #17, #19 et #20; ajouter la dépendance #17 à l’issue, car elle expose deux interfaces authentifiées.

L’ordre est donc #16, puis #17 et #18 (potentiellement en parallèle), puis #19 et #20 (potentiellement en parallèle), puis #21, #22 et #23 selon leurs dépendances. #18 et #20 doivent remplacer leur demande de migrations « réversibles » par la politique de migration en avant du dépôt.

## Hébergement et validations restantes

L’architecture réutilise PHP/PostgreSQL déjà présents, sans nouvelle dépendance. Le verrou consultatif PostgreSQL existe déjà dans le trigger anti-cycle. En revanche, la version PHP réellement disponible, les sessions sur l’offre cible, l’en-tête `Authorization` derrière FastCGI, le stockage de session et l’adresse cliente fiable ne sont pas tous vérifiés sur AlwaysData. Les sources et vérifications consignées dans [architecture](architecture.md), section « Prérequis AlwaysData », sont celles du 2026-10-10/12 et doivent être actualisées avant la tranche d’authentification et le déploiement. Un choix qui dépend d’un prérequis non vérifié demeure proposé.

### À valider par l’utilisateur

- Le modèle et la clé d’upsert des réunions (`source`, `external_id`) et la correspondance source/catégorie.
- Une seule plage par tâche, le format d’entrée avec décalage explicite, les événements couvrant une journée entière, les intervalles semi-ouverts et la durée minimale strictement positive.
- L’effacement des plages au changement d’état, les garde-fous sur les prérequis/dépendances après planification, et la détection recalculée des conflits de réunion.
- Deux jetons avec limitation du jeton d’import aux créneaux réservés, versus un secret partagé.
- Le mécanisme persistant de limitation des connexions et le seuil; l’expiration de session.
- Le découpage et l’ordre des migrations/issues, et la correction des dépendances de #20 et #23.

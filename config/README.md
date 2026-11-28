# Configuration

Exemple sans secret : `.env.example` à la racine. Le fichier réel (`.env`, ignoré par Git) ou les variables d'environnement portent les valeurs.

Le démarrage exige `AUTH_BEARER_TOKEN`, `IMPORT_BEARER_TOKEN`, `PORTAL_PASSWORD_HASH` et `PORTAL_LOGIN_RATE_LIMIT_KEY`. Les deux jetons doivent être distincts. Voir la procédure de génération, les hôtes autorisés et les durées de session dans le [README](../README.md#authentification-et-variables-denvironnement).

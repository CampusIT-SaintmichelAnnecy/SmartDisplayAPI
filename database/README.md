# Base de données Smart Display (rôle C)

MySQL 8 · migrations Phinx 0.16 · branche `zotav/bdd` · alignée sur le contrat MQTT v1

## Prérequis

- PHP 8.2 ou plus avec l'extension `pdo_mysql`, et Composer
- MySQL 8 (WAMP, Docker ou autre)

## 1. Créer la base et le compte (une seule fois, en root)

```sql
CREATE DATABASE smart_display CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci;
CREATE USER 'sd_dev'@'localhost' IDENTIFIED BY '<choisir un mot de passe>';
GRANT ALL PRIVILEGES ON smart_display.* TO 'sd_dev'@'localhost';
```

## 2. Installer Phinx

```powershell
cd database
composer install
```

## 3. Variables d'environnement

| Variable | Valeur par défaut |
|---|---|
| `DB_HOST` | `127.0.0.1` |
| `DB_PORT` | `3306` |
| `DB_NAME` | `smart_display` |
| `DB_USER` | `sd_dev` |
| `DB_PASS` | aucune, obligatoire |
| `DEMO_ADMIN_PASSWORD` | aucune, obligatoire pour `DemoSeeder` |
| `DEMO_DAYS` | `7` (jours de mesures de démo) |

Aucun mot de passe n'est écrit dans un fichier du dépôt.

## 4. Construire la base

```powershell
vendor\bin\phinx migrate -e development
vendor\bin\phinx seed:run -e development -s RoleSeeder
vendor\bin\phinx seed:run -e development -s DemoSeeder
```

Pour repartir de zéro (supprime toutes les tables et leurs données) :

```powershell
vendor\bin\phinx rollback -e development -t 0
```

## Règles pour tous ceux qui se connectent

- **Dates en UTC.** Exécuter `SET time_zone = '+00:00'` juste après la connexion (en PHP : `PDO::MYSQL_ATTR_INIT_COMMAND`).
- **Codes texte**, comme dans les topics MQTT : salle `b204`, zone `batiment-b`, écran `self`. Minuscules, chiffres et tirets. La zone `global` est interdite (topic réservé).
- **Requêtes** prêtes à l'emploi dans `sql/requetes_api.sql` (API et ingestion MQTT).

## Tables

| Table | Contenu | Lien |
|---|---|---|
| `role` | admin, editor, reader, device (seed) | |
| `user` | comptes, mot de passe en hash argon2 | → `role` |
| `zone` | regroupements de salles, avec un `code` unique | |
| `room` | salles, avec un `code` unique | → `zone` |
| `display` | écrans, `code` unique, dernier état du heartbeat (status, cpu, cpu_temp, uptime_s, page) | → `room` |
| `measurement` | mesures, unique par (salle, type, instant) : un message MQTT en double est ignoré | → `room` |
| `sensor` | inventaire des capteurs, une ligne par grandeur mesurée | → `room` |
| `content` | contenus (announcement, event, image, video, flyer, url), période de diffusion, durée, priorité, statut de modération | → `user` |
| `content_zone` | zones ciblées par chaque contenu (plusieurs possibles) | → `content`, `zone` |
| `alert` | alertes d'une zone, ou de tout le parc si `zone_id` est vide ; une seule alerte active par zone | → `zone`, `user` |

Les clés étrangères sont en `ON DELETE RESTRICT` : on ne peut pas supprimer une ligne encore référencée. Exception : supprimer un contenu supprime ses lignes `content_zone`.

Seuls les contenus au statut `valide` et dans leur période de diffusion s'affichent sur les écrans.

## Comptes MySQL de l'application

Un compte par service, avec les seuls droits nécessaires (moindre privilège).
Les mots de passe ne sont jamais dans le dépôt : ils sont fournis par variables d'environnement.

| Compte | Utilisé par | Droits sur `smart_display` |
|---|---|---|
| `sd_dev` | migrations Phinx, développement | tous les droits |
| `sd_api` | API Slim (rôle A) | `SELECT`, `INSERT`, `UPDATE`, `DELETE` sur toutes les tables ; pas de `CREATE`, `ALTER` ni `DROP` |
| `sd_ingest` | ingestion MQTT (rôle B) | `INSERT` sur `measurement` ; `SELECT` sur `room` et `display` ; `UPDATE` de `display` limité à `status`, `version`, `cpu`, `cpu_temp`, `uptime_s`, `page`, `last_heartbeat_at` |
| `sd_grafana` | Grafana | `SELECT` sur `zone`, `room`, `display`, `sensor`, `measurement` ; pas d'accès à `user`, `content`, `alert` |

Tests du 16/11/2026 :
- `sd_grafana` lit `user` → refusé (1142)
- `sd_ingest` modifie `display.name` → refusé (1143)
- `sd_ingest` modifie `display.status` → accepté
- `sd_api` fait `DROP TABLE` → refusé (1142)

En local, les comptes sont créés pour l'hôte `localhost`. Sous Docker et sur Azure, l'hôte sera différent : à définir avec le rôle D.

## Besoins de l'écran (ajoutés le 10/12/2026)

| Table | Contenu | Lien |
|---|---|---|
| `measure_type` | grandeurs mesurées : libellé, unité, décimales, plage physique du capteur | |
| `threshold` | seuils d'une grandeur (Bon, Moyen…) avec couleur et alerte ; règle `min <= valeur < max` | → `measure_type` |
| `setting` | réglages de l'écran (météo, durées, délai d'un capteur silencieux) | |
| `course` | emploi du temps par salle (1 = lundi … 7 = dimanche) | → `room` |
| `job_offer` | offres de stage (`internship`), d'alternance (`apprenticeship`) et d'emploi (`job`) | |

`content` a deux nouvelles colonnes : `category` (Important, BDE…) et `event_at` (date d'un événement, différente de la période d'affichage `start_at` / `end_at`).

Vues pour l'écran, l'API et Grafana, en `SQL SECURITY INVOKER` (une vue ne donne pas plus de droits que les tables) :
`v_latest_measurements`, `v_active_contents`, `v_upcoming_events`, `v_active_job_offers`, `v_today_courses`.

Seeds : `ReferenceSeeder` (grandeurs, seuils, réglages ; aussi en production), `DemoScreenSeeder` (démo fictive).

Droits ajoutés : `sd_grafana` lit aussi `measure_type`, `threshold` et `v_latest_measurements` ; `sd_ingest` lit `measure_type` pour rejeter les valeurs hors plage.

Les codes de salle, de zone et d'écran sont vérifiés en minuscules strictes : `F101` est refusé, `f101` est accepté.

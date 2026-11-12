# Base de données Smart Display (rôle C)

MySQL 8 · migrations Phinx 0.16 · branche `zotav/bdd`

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

Le mot de passe n'est jamais écrit dans un fichier du dépôt.

## 4. Construire la base

```powershell
vendor\bin\phinx migrate -e development
vendor\bin\phinx seed:run -e development -s RoleSeeder
```

Pour repartir de zéro (supprime toutes les tables et leurs données) :

```powershell
vendor\bin\phinx rollback -e development -t 0
```

## Tables (V1)

| Table | Contenu | Lien |
|---|---|---|
| `role` | admin, editeur, lecteur, device (seed) | |
| `zone` | regroupements : hall, self, couloir BTS… | |
| `room` | salles | → `zone` |
| `user` | comptes, mot de passe en hash argon2 | → `role` |
| `display` | écrans, dernier heartbeat | → `room` |
| `measurement` | mesures capteurs, unique par (salle, type, instant). **Provisoire**, à valider avec le contrat MQTT | → `room` |
| `content` | contenus diffusés, statut de modération | → `user` |

Toutes les clés étrangères sont en `ON DELETE RESTRICT` : on ne peut pas supprimer une ligne encore référencée.

| `sensor` | inventaire des capteurs, une ligne par grandeur mesurée (SCD41 → co2, température, humidité) | → `room` |
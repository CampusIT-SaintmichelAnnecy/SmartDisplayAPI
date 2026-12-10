# Sauvegarde et restauration de la base Smart Display

Rôle C (base de données) · MySQL 8 · testée et chronométrée en local le 16 novembre 2026 · partie Azure à compléter au sprint 3

## 1. Vocabulaire

- **Sauvegarde** : copie complète de la base dans un fichier `.sql` (structure, données, contraintes, historique des migrations).
- **RPO** (perte de données maximale acceptable) : temps écoulé depuis la dernière sauvegarde. Tout ce qui est arrivé après est perdu en cas de restauration.
- **RTO** (durée maximale d'interruption) : temps pour remettre la base en service à partir d'une sauvegarde.

## 2. Règles

- Les sauvegardes sont rangées **hors du dépôt Git** (`C:\Users\zotav\sauvegardes` en local). Elles contiennent toutes les données, y compris les hash des mots de passe : jamais sur GitHub, jamais partagées.
- On ne restaure **jamais directement par-dessus la base en service** sans avoir d'abord testé la sauvegarde dans une base de test.
- On sauvegarde **avant chaque opération risquée** : migration, reconstruction, démonstration, déploiement.
- On garde au moins les **7 dernières** sauvegardes.

## 3. Préparer la fenêtre PowerShell

```powershell
cd C:\Users\zotav\projets\SmartDisplayAPI\database
$env:Path += ";C:\wamp64\bin\mysql\mysql8.4.7\bin"
```

Si MySQL ne répond pas (`ERROR 2002` ou `2003`), dans un PowerShell administrateur : `Start-Service wampmysqld64`.

En local, le compte `root` de WAMP n'a pas de mot de passe : appuyer sur Entrée à `Enter password` (point à corriger, voir section 7).

## 4. Faire une sauvegarde

```powershell
$date = Get-Date -Format "yyyy-MM-dd_HHmm"
Measure-Command { mysqldump -u sd_dev -p --no-tablespaces --single-transaction --result-file="$HOME\sauvegardes\smart_display_$date.sql" smart_display } | Select-Object TotalSeconds
dir $HOME\sauvegardes
```

- `--single-transaction` : copie cohérente, même si des mesures arrivent pendant la sauvegarde.
- `--result-file` : ne pas utiliser `>` dans PowerShell (le fichier serait en UTF-16, illisible par MySQL).
- `Measure-Command` : donne la durée, à noter dans le journal (section 8).

Vérifier que le fichier n'est pas vide (environ 4,6 Mo et 7 s le 16/11 pour 60 486 mesures).

Un fichier de sauvegarde contient `DROP TABLE IF EXISTS` avant chaque table : restaurer dans une base qui contient déjà des tables les remplace entièrement.

## 5. Tester une sauvegarde (à faire après chaque sauvegarde importante)

**5.1 Base de test vide** (compte root) :

```powershell
mysql -u root -p -e "DROP DATABASE IF EXISTS smart_display_restore; CREATE DATABASE smart_display_restore CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci; GRANT ALL PRIVILEGES ON smart_display_restore.* TO 'sd_dev'@'localhost';"
```

**5.2 Restauration** (la sauvegarde la plus récente) :

```powershell
$fichier = (Get-ChildItem $HOME\sauvegardes\smart_display_*.sql | Sort-Object LastWriteTime | Select-Object -Last 1).FullName -replace '\\','/'
Measure-Command { mysql -u sd_dev -p smart_display_restore -e "source $fichier" } | Select-Object TotalSeconds
```

**5.3 Comparaison** : mêmes nombres et mêmes checksums attendus.

```powershell
mysql -u sd_dev -p -e "SELECT 'source', (SELECT COUNT(*) FROM smart_display.measurement), (SELECT COUNT(*) FROM smart_display.phinxlog) UNION ALL SELECT 'restore', (SELECT COUNT(*) FROM smart_display_restore.measurement), (SELECT COUNT(*) FROM smart_display_restore.phinxlog); CHECKSUM TABLE smart_display.measurement, smart_display_restore.measurement, smart_display.content, smart_display_restore.content;"
```

**5.4 Contraintes** : dans `mysql -u sd_dev -p smart_display_restore` :

```sql
INSERT INTO zone (code, name) VALUES ('global', 'Test');
-- attendu : ERROR 3819, Check constraint 'ck_zone_code' is violated
```

**5.5 Ménage** : `mysql -u root -p -e "DROP DATABASE smart_display_restore;"`

## 6. Restaurer après un incident

Exemples d'incident : table supprimée par erreur, données corrompues, migration ratée, disque perdu.

1. **Arrêter les écritures** : prévenir l'équipe, arrêter le service d'ingestion MQTT et l'API, pour que rien n'écrive pendant la restauration.
2. **Garder une trace de l'état cassé** (utile pour comprendre l'incident) :
   ```powershell
   mysqldump -u sd_dev -p --no-tablespaces --single-transaction --result-file="$HOME\sauvegardes\incident_$(Get-Date -Format yyyy-MM-dd_HHmm).sql" smart_display
   ```
3. **Choisir la sauvegarde** : la plus récente antérieure à l'incident.
4. **La tester** dans `smart_display_restore` (section 5). Ne pas continuer si les vérifications échouent : prendre la sauvegarde précédente.
5. **Remplacer la base en service** (opération destructive, après validation de l'étape 4) :
   ```powershell
   mysql -u root -p -e "DROP DATABASE smart_display; CREATE DATABASE smart_display CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci; GRANT ALL PRIVILEGES ON smart_display.* TO 'sd_dev'@'localhost';"
   mysql -u sd_dev -p smart_display -e "source $fichier"
   ```
6. **Remettre à niveau le schéma** : si des migrations ont été ajoutées depuis la sauvegarde, `phinxlog` le sait et seules celles-ci seront appliquées.
   ```powershell
   vendor\bin\phinx status -e development
   vendor\bin\phinx migrate -e development
   ```
7. **Vérifier** : comptages, `GET /displays` et `GET /measurements` dans Postman.
8. **Relancer** l'API et l'ingestion, prévenir l'équipe, noter l'incident dans le journal (section 8).

Les mesures reçues entre la sauvegarde et l'incident sont perdues (RPO).

## 7. Azure (sprint 3, à compléter avec le rôle D)

- Paramètres de connexion par variables d'environnement (`DB_HOST`, `DB_USER`, `DB_PASS`…), jamais dans un fichier du dépôt.
- Connexion chiffrée : ajouter `--ssl-mode=REQUIRED` à `mysqldump` et `mysql`.
- Pas de compte sans mot de passe, pas de `root` pour les sauvegardes : un compte dédié avec les seuls droits nécessaires.
- À définir : fréquence des sauvegardes automatiques, lieu de stockage, durée de conservation, sauvegardes intégrées d'Azure si service managé.

## 8. Journal des sauvegardes et tests

| Date | Opération | Fichier | Taille | Durée | Résultat |
|---|---|---|---|---|---|
| 16/11/2026 10:16 | Sauvegarde locale | `smart_display_2026-11-16_1016.sql` | 4,6 Mo | non mesurée | OK |
| 16/11/2026 10:24 | Test de restauration | idem | | non mesurée | Identique : 60 486 mesures, 16 migrations, checksums égaux (`measurement` 764140324, `content` 4128467717) |
| 16/11/2026 10:27 | Test des contraintes | idem | | | `global` refusé (3819), 2e alerte active refusée (1062) |
| 16/11/2026 10:31 | Sauvegarde chronométrée | `smart_display_2026-11-16_1031.sql` | ≈ 4,6 Mo | 7,0 s | OK |
| 16/11/2026 10:32 | Restauration chronométrée | idem | | 9,6 s | Identique : 60 486 mesures, 16 migrations, mêmes checksums |

**Estimation à surveiller** : la durée croît à peu près avec le volume. Au rythme prévu par le contrat (environ 52 000 mesures par jour et par salle), une année de mesures d'une salle représenterait plusieurs dizaines de minutes de restauration. À revoir avec la politique de conservation des mesures.

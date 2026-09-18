# Smart Display

Afficheur connecté installé dans le couloir BTS. Des capteurs répartis sur plusieurs Raspberry Pi mesurent la qualité de l'air, la présence de gaz et les mouvements. Les données passent par un broker MQTT, sont stockées en base MySQL, puis exposées par une API PHP pour être affichées à l'écran.

Projet BTS CIEL IR — Bloc C, Lycée Saint-Michel (Annecy).

## Équipe

| Membre | Rôle | Capteur |
|---|---|---|
| Ozkan | API backend (PHP Slim 4) | MQ-7 (gaz) |
| Zotav | Base de données (MySQL 8, Phinx) | SDS011 (qualité de l'air) |
| Valeria | MQTT et temps réel (Mosquitto) | HC-SR501 (mouvement) |
| Houda | DevOps, infrastructure, qualité | SDS011 (qualité de l'air) |

Chacun câble et déploie son propre nœud Raspberry Pi en plus de son rôle principal.

## Architecture

Les capteurs publient leurs mesures sur un broker Mosquitto. Un collecteur les enregistre en base MySQL, et l'API les expose pour l'affichage.

Le broker est le point de passage central : peu importe sur quel Raspberry Pi tourne un capteur, il publie au même endroit. C'est ce qui permet à chacun de développer de son côté avant de regrouper l'ensemble sur un seul Pi.

Tous les services tournent dans des conteneurs Docker, orchestrés par `infra/docker-compose.yml`.

## Capteurs

### SDS011 — qualité de l'air (Houda, Zotav)

Mesure les particules fines PM2.5 et PM10 en µg/m³, à l'aide d'un laser et d'un ventilateur qui fait circuler l'air dans la chambre de mesure.

Il se branche en USB via un adaptateur série CH340 et apparaît sous `/dev/ttyUSB0`. L'utilisateur doit appartenir au groupe `dialout` pour y accéder, et le conteneur a besoin du périphérique monté explicitement.

Le script Python (`capteurs/houda-qualite-air/capteur_sds011.py`) lit le capteur à intervalle régulier et publie les deux valeurs sur MQTT. L'intervalle se règle avec la variable `READ_INTERVAL` dans le `docker-compose.yml`.

Le ventilateur ayant besoin de quelques secondes pour stabiliser la mesure, un intervalle court dégrade la précision. En usage normal, une lecture par minute suffit largement.

Pour référence, l'OMS recommande de rester sous 15 µg/m³ pour les PM2.5 et 45 µg/m³ pour les PM10 en moyenne sur 24 heures.

### MQ-7 — détection de gaz (Ozkan)

Détecte le monoxyde de carbone, gaz inodore et dangereux produit par toute combustion incomplète. Le module Keyestudio expose une sortie numérique dont le seuil de déclenchement se règle par potentiomètre sur la carte, ainsi qu'une sortie analogique non utilisée ici.

Il est branché sur le GPIO 17 et lu avec `gpiozero`. Le script (`prog_capteur_mq-7`) publie `1` quand du gaz est détecté, `0` sinon, toutes les secondes.

Deux points à garder en tête : l'élément chauffant du capteur demande un temps de préchauffage avant que les mesures soient fiables, et le réglage du potentiomètre conditionne entièrement la pertinence du seuil. Il faudra le calibrer une fois le capteur installé à son emplacement définitif.

### HC-SR501 — détection de mouvement (Valeria)

Capteur infrarouge passif : il ne mesure rien en continu, il réagit aux variations de chaleur dans son champ de vision, ce qui correspond au passage d'une personne. Portée d'environ sept mètres sur un cône large.

Trois broches seulement : alimentation, masse et une sortie numérique qui passe à l'état haut pendant la détection. Deux potentiomètres permettent d'ajuster la sensibilité et la durée pendant laquelle la sortie reste active après un mouvement, et un cavalier choisit entre déclenchement unique ou répété.

Usage prévu dans le projet : réveiller l'affichage à l'approche d'une personne, plutôt que de laisser l'écran allumé en permanence.

Le code n'est pas encore dans le dépôt. Les réglages retenus pour la sensibilité et la temporisation restent à documenter ici une fois le capteur installé.

## Topics MQTT

| Capteur | Topic | Valeur |
|---|---|---|
| SDS011 | `sensors/couloir-bts/pm25` | nombre décimal (µg/m³) |
| SDS011 | `sensors/couloir-bts/pm10` | nombre décimal (µg/m³) |
| MQ-7 | `capteur/gaz` | `0` ou `1` |
| HC-SR501 | à définir | `0` ou `1` |

Les conventions de nommage ne sont pas encore alignées entre les capteurs. Il faudra fixer un format commun (par exemple `sensors/{salle}/{mesure}`) et un schéma de message unique avant de brancher le collecteur vers la base, sinon il devra gérer plusieurs formats.

## Structure du dépôt

```
.github/workflows/ci.yml          pipeline d'intégration continue
infra/
  docker-compose.yml              orchestration des services
  mosquitto/config/               configuration du broker
capteurs/
  houda-qualite-air/              capteur SDS011 (script, Dockerfile)
prog_capteur_mq-7                 capteur de gaz
```

## Démarrage

Il faut Docker et Docker Compose sur le Raspberry Pi :

```bash
curl -sSL https://get.docker.com | sh
sudo usermod -aG docker $USER
sudo reboot
```

Créer ensuite un fichier `.env` dans `infra/`. Il n'est pas versionné, chacun doit le créer sur sa machine :

```
MYSQL_ROOT_PASSWORD=...
MYSQL_USER=smartdisplay
MYSQL_PASSWORD=...
```

Puis lancer les services :

```bash
cd infra
docker compose up -d
```

Quelques commandes utiles :

```bash
docker compose ps                     # état des conteneurs
docker compose logs -f capteur-air    # mesures en direct
docker compose down                   # tout arrêter
```

Pour vérifier que les messages arrivent bien sur le broker :

```bash
docker exec -it smartdisplay-mosquitto mosquitto_sub -t "sensors/#" -v
```

## Intégration continue

Chaque push et chaque pull request sur `main` déclenche le pipeline défini dans `.github/workflows/ci.yml` :

- **gitleaks** scanne l'historique à la recherche de secrets commités par erreur (tokens, mots de passe)
- la syntaxe du `docker-compose.yml` est validée
- l'image Docker du capteur qualité de l'air est construite

Si un de ces contrôles échoue, la pull request ne doit pas être fusionnée.

## Workflow Git

On ne pousse jamais directement sur `main`. Chaque modification passe par une branche, une pull request et une relecture par un autre membre de l'équipe.

Les branches sont nommées `prénom/sujet`, par exemple `houda/cicd-pipeline`.

```bash
git checkout main
git pull origin main
git checkout -b prenom/mon-sujet

git add <fichiers>
git commit -m "Description du changement"
git push -u origin prenom/mon-sujet
```

Ensuite, ouvrir la pull request sur GitHub, attendre la relecture, puis fusionner.

## Reste à faire

- Intégrer le capteur HC-SR501
- Calibrer le seuil du MQ-7 à son emplacement définitif
- Aligner les topics et le format des messages MQTT
- Schéma de base de données et migrations Phinx
- API REST et documentation OpenAPI
- Collecteur MQTT vers MySQL
- Tests (PHPUnit, Postman/Newman) dans la CI
- Authentification et ACL sur Mosquitto, aujourd'hui en accès anonyme
- Script de sauvegarde MySQL et test de restauration
- Supervision des services et des capteurs

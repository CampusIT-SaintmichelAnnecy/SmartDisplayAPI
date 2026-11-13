-- =====================================================================
-- Smart Display · Requêtes SQL pour l'API et l'ingestion MQTT
-- Rôle C (base de données) → rôle A (API Slim) et service d'ingestion
-- MySQL 8 · alignées sur le contrat MQTT v1 et le contrat du prof
--
-- Les :parametres sont des paramètres de requête préparée PDO.
-- Ne jamais concaténer une valeur venant de la requête HTTP ou MQTT dans le SQL.
-- Les salles, zones et écrans sont désignés par leur CODE (b204, batiment-b, self),
-- comme dans les topics MQTT.
-- =====================================================================


-- ---------------------------------------------------------------------
-- À exécuter juste après chaque connexion (API, ingestion, Grafana)
-- Toutes les dates sont en UTC. Sans cette ligne, les colonnes TIMESTAMP
-- (created_at, received_at) s'affichent à l'heure locale du serveur.
-- En PHP : PDO::MYSQL_ATTR_INIT_COMMAND => "SET time_zone = '+00:00'"
-- ---------------------------------------------------------------------
SET time_zone = '+00:00';


-- =====================================================================
-- API REST
-- =====================================================================

-- ---------------------------------------------------------------------
-- POST /auth/login
-- Le mot de passe se vérifie en PHP avec password_verify(), jamais en SQL.
-- Refuser la connexion si is_active = 0. Rôles : admin, editor, reader, device.
-- ---------------------------------------------------------------------
SELECT u.id,
       u.email,
       u.password_hash,
       u.is_active,
       r.name AS role
FROM `user` u
JOIN role r ON r.id = u.role_id
WHERE u.email = :email;


-- ---------------------------------------------------------------------
-- GET /displays
-- Le parc, avec le dernier état reçu et la salle et la zone de chaque écran.
-- is_online : 1 si le dernier heartbeat date de moins de 90 s (heartbeat toutes les 30 s).
-- ---------------------------------------------------------------------
SELECT d.id,
       d.code,
       d.name,
       d.status,
       d.version,
       d.cpu,
       d.cpu_temp,
       d.uptime_s,
       d.page,
       d.ip_address,
       d.last_heartbeat_at,
       (d.last_heartbeat_at >= UTC_TIMESTAMP() - INTERVAL 90 SECOND) AS is_online,
       r.code AS room,
       z.code AS zone
FROM display d
JOIN room r ON r.id = d.room_id
JOIN zone z ON z.id = r.zone_id
ORDER BY z.code, r.code, d.code;


-- ---------------------------------------------------------------------
-- GET /displays/{id}   ({id} = code de l'écran, ex. self)
-- Aucune ligne → 404.
-- ---------------------------------------------------------------------
SELECT d.id,
       d.code,
       d.name,
       d.status,
       d.version,
       d.cpu,
       d.cpu_temp,
       d.uptime_s,
       d.page,
       d.ip_address,
       d.last_heartbeat_at,
       (d.last_heartbeat_at >= UTC_TIMESTAMP() - INTERVAL 90 SECOND) AS is_online,
       r.code AS room,
       z.code AS zone
FROM display d
JOIN room r ON r.id = d.room_id
JOIN zone z ON z.id = r.zone_id
WHERE d.code = :display;


-- ---------------------------------------------------------------------
-- GET /measurements?room=&type=&from=&to=
-- Série d'une grandeur dans une salle sur une période (Grafana, écrans).
-- Utilise l'index unique (room_id, type, measured_at) : environ 5 ms sur 30 000 lignes.
-- :from et :to au format 'AAAA-MM-JJ HH:MM:SS', en UTC.
-- ---------------------------------------------------------------------
SELECT m.measured_at,
       m.type,
       m.value,
       m.unit
FROM measurement m
WHERE m.room_id = (SELECT id FROM room WHERE code = :room)
  AND m.type = :type
  AND m.measured_at BETWEEN :from AND :to
ORDER BY m.measured_at;


-- ---------------------------------------------------------------------
-- Dernière valeur de chaque grandeur dans une salle
-- Pour l'écran : « température, CO2, bruit de la salle maintenant ».
-- ---------------------------------------------------------------------
SELECT m.type,
       m.value,
       m.unit,
       m.measured_at
FROM measurement m
JOIN (
    SELECT type, MAX(measured_at) AS last_at
    FROM measurement
    WHERE room_id = (SELECT id FROM room WHERE code = :room)
    GROUP BY type
) last_m ON last_m.type = m.type AND last_m.last_at = m.measured_at
WHERE m.room_id = (SELECT id FROM room WHERE code = :room);


-- ---------------------------------------------------------------------
-- GET /contents?zone=   (zone = code, ex. batiment-b)
-- Contenus à afficher : validés, et dans leur période de diffusion.
-- ---------------------------------------------------------------------
SELECT c.id,
       c.type,
       c.title,
       c.body,
       c.media_url,
       c.duration_s,
       c.priority,
       c.start_at,
       c.end_at
FROM content c
JOIN content_zone cz ON cz.content_id = c.id
JOIN zone z ON z.id = cz.zone_id
WHERE z.code = :zone
  AND c.moderation_status = 'valide'
  AND (c.start_at IS NULL OR c.start_at <= UTC_TIMESTAMP())
  AND (c.end_at IS NULL OR c.end_at > UTC_TIMESTAMP())
ORDER BY c.priority DESC, c.start_at;


-- ---------------------------------------------------------------------
-- POST /contents   ("zones": ["hall", "batiment-b"])
-- Dans une TRANSACTION : le contenu, puis une ligne content_zone par zone.
--   $pdo->beginTransaction(); ... $pdo->commit();   ($pdo->rollBack() en cas d'erreur)
-- :author_id = utilisateur connecté (lu dans le JWT). moderation_status vaut 'en_attente'.
-- Après l'insertion du contenu : $contentId = $pdo->lastInsertId();
-- Si une zone n'existe pas, le 2e INSERT n'insère rien : vérifier rowCount() === 1.
-- ---------------------------------------------------------------------
INSERT INTO content (author_id, type, title, body, media_url, start_at, end_at, duration_s, priority)
VALUES (:author_id, :type, :title, :body, :media_url, :start_at, :end_at, :duration_s, :priority);

INSERT INTO content_zone (content_id, zone_id)
SELECT :content_id, id FROM zone WHERE code = :zone;


-- ---------------------------------------------------------------------
-- POST /alerts   (zone = code, ou 'global' pour tout le parc)
-- Pour 'global', passer :zone à NULL : le sous-SELECT renvoie alors NULL.
-- Une 2e alerte active sur la même zone → erreur MySQL 1062 → l'API renvoie 409.
-- ---------------------------------------------------------------------
INSERT INTO alert (zone_id, type, level, title, message, created_by)
VALUES ((SELECT id FROM zone WHERE code = :zone), :type, :level, :title, :message, :created_by);

-- Fermer une alerte (l'API republie ensuite "active": false sur le topic)
UPDATE alert
SET active = 0, closed_at = UTC_TIMESTAMP()
WHERE id = :id AND active = 1;

-- Alertes actives (pour un écran : sa zone + les alertes globales)
SELECT a.id,
       a.type,
       a.level,
       a.title,
       a.message,
       COALESCE(z.code, 'global') AS zone,
       a.created_at
FROM alert a
LEFT JOIN zone z ON z.id = a.zone_id
WHERE a.active = 1
ORDER BY a.created_at DESC;


-- =====================================================================
-- INGESTION MQTT (service d'ingestion)
-- =====================================================================

-- ---------------------------------------------------------------------
-- sensors/{salle}/{type}   {"v":1,"value":812,"unit":"ppm","ts":"2026-11-16T08:30:10Z","device":"self"}
-- :measured_at = "ts" converti en 'AAAA-MM-JJ HH:MM:SS' (UTC).
-- INSERT IGNORE : un message reçu deux fois (QoS 1) est ignoré grâce à l'index unique.
-- Salle inconnue → 0 ligne insérée (à journaliser).
-- ---------------------------------------------------------------------
INSERT IGNORE INTO measurement (room_id, type, value, unit, measured_at)
SELECT id, :type, :value, :unit, :measured_at
FROM room
WHERE code = :room;


-- ---------------------------------------------------------------------
-- displays/{id}/status   {"v":1,"status":"online","room":"b204","version":"1.3.0",
--                         "cpu":23.5,"cpu_temp":52.1,"uptime_s":86400,"page":"meteo","ts":"..."}
-- Seul le dernier état est gardé (pas d'historique).
-- ---------------------------------------------------------------------
UPDATE display
SET status = :status,
    version = :version,
    cpu = :cpu,
    cpu_temp = :cpu_temp,
    uptime_s = :uptime_s,
    page = :page,
    last_heartbeat_at = :ts
WHERE code = :display;

-- Last Will {"v":1,"status":"offline"} : seul le statut change
UPDATE display
SET status = 'offline'
WHERE code = :display;

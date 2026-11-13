-- =====================================================================
-- Smart Display · Requêtes SQL pour les endpoints de l'API (V1)
-- Rôle C (base de données) → à utiliser par le rôle A (API Slim)
-- MySQL 8 · base smart_display · toutes les dates sont en UTC
--
-- Les :parametres sont des paramètres de requête préparée PDO.
-- Ne jamais concaténer une valeur venant de la requête HTTP dans le SQL.
-- Pour tester dans MySQL, remplacer chaque :parametre par une valeur.
-- =====================================================================


-- ---------------------------------------------------------------------
-- POST /auth/login
-- Récupère le compte par email. Le mot de passe se vérifie en PHP avec
-- password_verify($motDePasse, $ligne['password_hash']), jamais en SQL.
-- Refuser la connexion si is_active = 0.
-- `user` est entre backticks : c'est un mot-clé MySQL.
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
-- Le parc complet, avec la salle et la zone de chaque écran.
-- is_online : 1 si le dernier heartbeat date de moins de 90 secondes
-- (heartbeat toutes les 30 s, slide 8 → 3 heartbeats manqués = hors ligne).
-- ---------------------------------------------------------------------
SELECT d.id,
       d.name,
       d.ip_address,
       d.version,
       d.last_heartbeat_at,
       (d.last_heartbeat_at >= UTC_TIMESTAMP() - INTERVAL 90 SECOND) AS is_online,
       r.id   AS room_id,
       r.name AS room_name,
       z.name AS zone_name
FROM display d
JOIN room r ON r.id = d.room_id
JOIN zone z ON z.id = r.zone_id
ORDER BY z.name, r.name, d.name;


-- ---------------------------------------------------------------------
-- GET /displays/{id}
-- Un écran. Aucune ligne → l'API renvoie 404.
-- ---------------------------------------------------------------------
SELECT d.id,
       d.name,
       d.ip_address,
       d.version,
       d.last_heartbeat_at,
       (d.last_heartbeat_at >= UTC_TIMESTAMP() - INTERVAL 90 SECOND) AS is_online,
       r.id   AS room_id,
       r.name AS room_name,
       z.name AS zone_name
FROM display d
JOIN room r ON r.id = d.room_id
JOIN zone z ON z.id = r.zone_id
WHERE d.id = :id;


-- ---------------------------------------------------------------------
-- GET /measurements?room=&type=&from=&to=
-- Série d'une grandeur dans une salle sur une période (courbes Grafana).
-- Utilise l'index unique (room_id, type, measured_at) : requête rapide.
-- :from et :to au format 'AAAA-MM-JJ HH:MM:SS', en UTC.
-- ---------------------------------------------------------------------
SELECT measured_at,
       type,
       value,
       unit
FROM measurement
WHERE room_id = :room_id
  AND type = :type
  AND measured_at BETWEEN :from AND :to
ORDER BY measured_at;

-- Variante sans filtre de type (toutes les grandeurs de la salle).
-- Plus lente sur de gros volumes : l'index n'est utilisé que sur room_id.
SELECT measured_at,
       type,
       value,
       unit
FROM measurement
WHERE room_id = :room_id
  AND measured_at BETWEEN :from AND :to
ORDER BY measured_at, type;


-- ---------------------------------------------------------------------
-- Dernière valeur de chaque grandeur dans une salle
-- Pour l'écran : « PM2.5 du couloir BTS maintenant » (slide 3).
-- Endpoint à définir avec le rôle A, par exemple GET /rooms/{id}/latest
-- ---------------------------------------------------------------------
SELECT m.type,
       m.value,
       m.unit,
       m.measured_at
FROM measurement m
JOIN (
    SELECT type, MAX(measured_at) AS last_at
    FROM measurement
    WHERE room_id = :room_id
    GROUP BY type
) last_m ON last_m.type = m.type AND last_m.last_at = m.measured_at
WHERE m.room_id = :room_id;


-- ---------------------------------------------------------------------
-- POST /contents
-- moderation_status vaut 'en_attente' par défaut : ne pas le passer.
-- :author_id = id de l'utilisateur connecté (lu dans le JWT, pas dans le corps).
-- :body ou :file_path peut être NULL selon le type.
-- Récupérer l'id créé avec $pdo->lastInsertId().
-- ---------------------------------------------------------------------
INSERT INTO content (author_id, type, title, body, file_path)
VALUES (:author_id, :type, :title, :body, :file_path);


-- ---------------------------------------------------------------------
-- POST /alerts
-- Pas de table alert dans la V1 : elle est prévue au sprint 4.
-- À demander au rôle C (migration CreateAlertTable) avant de coder cet endpoint.
-- ---------------------------------------------------------------------

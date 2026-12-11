<?php

declare(strict_types=1);

use App\Middleware\JwtMiddleware;
use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;
use Slim\App;
use Slim\Interfaces\RouteCollectorProxyInterface as Group;

// À appeler dans app/routes.php :  (require __DIR__ . '/routes_smartdisplay.php')($app);
//
// Les zones, salles et écrans sont identifiés par leur `code` (dans l'URL,
// dans les corps de requête et dans les réponses), plus par leur id.
// Les rôles valent 'editor' ou 'reader' (valeurs de role.name en base).
return function (App $app) {

    $app->group('/api', function (Group $group) {

        // =========================================================
        // ROLE (id, name)  -- name vaut 'editor' ou 'reader'
        // =========================================================
        $group->get('/roles', function (Request $request, Response $response) {
            $db = $this->get(PDO::class);
            $data = $db->query("SELECT * FROM `role`")->fetchAll(PDO::FETCH_ASSOC);
            $response->getBody()->write(json_encode($data));
            return $response->withHeader('Content-Type', 'application/json');
        });

        $group->get('/roles/{id}', function (Request $request, Response $response, array $args) {
            $db = $this->get(PDO::class);
            $sth = $db->prepare("SELECT * FROM `role` WHERE id = :id");
            $sth->execute(['id' => $args['id']]);
            $data = $sth->fetch(PDO::FETCH_ASSOC);
            if (!$data) {
                $response->getBody()->write(json_encode(['message' => 'Rôle introuvable']));
                return $response->withStatus(404)->withHeader('Content-Type', 'application/json');
            }
            $response->getBody()->write(json_encode($data));
            return $response->withHeader('Content-Type', 'application/json');
        });

        $group->post('/roles', function (Request $request, Response $response) {
            $input = $request->getParsedBody();
            $db = $this->get(PDO::class);
            $sth = $db->prepare("INSERT INTO `role` (name) VALUES (:nom)");
            $sth->execute(['nom' => $input['name']]);
            $response->getBody()->write(json_encode(['message' => 'Rôle ajouté', 'id' => $db->lastInsertId()]));
            return $response->withStatus(201)->withHeader('Content-Type', 'application/json');
        });

        $group->delete('/roles/{id}', function (Request $request, Response $response, array $args) {
            $db = $this->get(PDO::class);
            $sth = $db->prepare("DELETE FROM `role` WHERE id = :id");
            $sth->execute(['id' => $args['id']]);
            $status = $sth->rowCount() === 0 ? 404 : 200;
            $msg = $status === 404 ? 'Rôle introuvable' : 'Rôle supprimé';
            $response->getBody()->write(json_encode(['message' => $msg]));
            return $response->withStatus($status)->withHeader('Content-Type', 'application/json');
        });

        // =========================================================
        // ZONE (id, code, name)  -- identifiée par son code
        // =========================================================
        $group->get('/zones', function (Request $request, Response $response) {
            $db = $this->get(PDO::class);
            $data = $db->query("SELECT code, name FROM `zone`")->fetchAll(PDO::FETCH_ASSOC);
            $response->getBody()->write(json_encode($data));
            return $response->withHeader('Content-Type', 'application/json');
        });

        $group->get('/zones/{code}', function (Request $request, Response $response, array $args) {
            $db = $this->get(PDO::class);
            $sth = $db->prepare("SELECT code, name FROM `zone` WHERE code = :code");
            $sth->execute(['code' => $args['code']]);
            $data = $sth->fetch(PDO::FETCH_ASSOC);
            if (!$data) {
                $response->getBody()->write(json_encode(['message' => 'Zone introuvable']));
                return $response->withStatus(404)->withHeader('Content-Type', 'application/json');
            }
            $response->getBody()->write(json_encode($data));
            return $response->withHeader('Content-Type', 'application/json');
        });

        $group->post('/zones', function (Request $request, Response $response) {
            $input = $request->getParsedBody();
            $db = $this->get(PDO::class);
            $sth = $db->prepare("INSERT INTO `zone` (code, name) VALUES (:code, :nom)");
            $sth->execute(['code' => $input['code'], 'nom' => $input['name']]);
            $response->getBody()->write(json_encode(['message' => 'Zone ajoutée', 'code' => $input['code']]));
            return $response->withStatus(201)->withHeader('Content-Type', 'application/json');
        });

        $group->delete('/zones/{code}', function (Request $request, Response $response, array $args) {
            $db = $this->get(PDO::class);
            $sth = $db->prepare("DELETE FROM `zone` WHERE code = :code");
            $sth->execute(['code' => $args['code']]);
            $status = $sth->rowCount() === 0 ? 404 : 200;
            $msg = $status === 404 ? 'Zone introuvable' : 'Zone supprimée';
            $response->getBody()->write(json_encode(['message' => $msg]));
            return $response->withStatus($status)->withHeader('Content-Type', 'application/json');
        });

        // Salles d'une zone
        $group->get('/zones/{code}/rooms', function (Request $request, Response $response, array $args) {
            $db = $this->get(PDO::class);
            $sth = $db->prepare("SELECT r.code, r.name, z.code AS zone_code
                                 FROM `room` r
                                 JOIN `zone` z ON z.id = r.zone_id
                                 WHERE z.code = :code");
            $sth->execute(['code' => $args['code']]);
            $response->getBody()->write(json_encode($sth->fetchAll(PDO::FETCH_ASSOC)));
            return $response->withHeader('Content-Type', 'application/json');
        });

        // =========================================================
        // ROOM (id, code, name, zone_id)  -- identifiée par son code
        // =========================================================
        $group->get('/rooms', function (Request $request, Response $response) {
            $db = $this->get(PDO::class);
            $data = $db->query("SELECT r.code, r.name, z.code AS zone_code
                                FROM `room` r
                                JOIN `zone` z ON z.id = r.zone_id")->fetchAll(PDO::FETCH_ASSOC);
            $response->getBody()->write(json_encode($data));
            return $response->withHeader('Content-Type', 'application/json');
        });

        $group->get('/rooms/{code}', function (Request $request, Response $response, array $args) {
            $db = $this->get(PDO::class);
            $sth = $db->prepare("SELECT r.code, r.name, z.code AS zone_code
                                 FROM `room` r
                                 JOIN `zone` z ON z.id = r.zone_id
                                 WHERE r.code = :code");
            $sth->execute(['code' => $args['code']]);
            $data = $sth->fetch(PDO::FETCH_ASSOC);
            if (!$data) {
                $response->getBody()->write(json_encode(['message' => 'Salle introuvable']));
                return $response->withStatus(404)->withHeader('Content-Type', 'application/json');
            }
            $response->getBody()->write(json_encode($data));
            return $response->withHeader('Content-Type', 'application/json');
        });

        // Corps : code, name, zone_code
        $group->post('/rooms', function (Request $request, Response $response) {
            $input = $request->getParsedBody();
            $db = $this->get(PDO::class);
            $sth = $db->prepare("INSERT INTO `room` (code, name, zone_id)
                                 SELECT :code, :nom, z.id FROM `zone` z WHERE z.code = :zone_code");
            $sth->execute([
                'code'      => $input['code'],
                'nom'       => $input['name'],
                'zone_code' => $input['zone_code'],
            ]);
            if ($sth->rowCount() === 0) {
                $response->getBody()->write(json_encode(['message' => 'Zone introuvable']));
                return $response->withStatus(404)->withHeader('Content-Type', 'application/json');
            }
            $response->getBody()->write(json_encode(['message' => 'Salle ajoutée', 'code' => $input['code']]));
            return $response->withStatus(201)->withHeader('Content-Type', 'application/json');
        });

        $group->delete('/rooms/{code}', function (Request $request, Response $response, array $args) {
            $db = $this->get(PDO::class);
            $sth = $db->prepare("DELETE FROM `room` WHERE code = :code");
            $sth->execute(['code' => $args['code']]);
            $status = $sth->rowCount() === 0 ? 404 : 200;
            $msg = $status === 404 ? 'Salle introuvable' : 'Salle supprimée';
            $response->getBody()->write(json_encode(['message' => $msg]));
            return $response->withStatus($status)->withHeader('Content-Type', 'application/json');
        });

        // Écrans d'une salle
        $group->get('/rooms/{code}/displays', function (Request $request, Response $response, array $args) {
            $db = $this->get(PDO::class);
            $sth = $db->prepare("SELECT d.code, d.name, d.ip_address, d.version, d.last_heartbeat_at,
                                        r.code AS room_code
                                 FROM `display` d
                                 JOIN `room` r ON r.id = d.room_id
                                 WHERE r.code = :code");
            $sth->execute(['code' => $args['code']]);
            $response->getBody()->write(json_encode($sth->fetchAll(PDO::FETCH_ASSOC)));
            return $response->withHeader('Content-Type', 'application/json');
        });

        // Mesures d'une salle
        $group->get('/rooms/{code}/measurements', function (Request $request, Response $response, array $args) {
            $db = $this->get(PDO::class);
            $sth = $db->prepare("SELECT m.id, r.code AS room_code, m.type, m.value, m.unit, m.measured_at
                                 FROM `measurement` m
                                 JOIN `room` r ON r.id = m.room_id
                                 WHERE r.code = :code
                                 ORDER BY m.measured_at DESC
                                 LIMIT 100");
            $sth->execute(['code' => $args['code']]);
            $response->getBody()->write(json_encode($sth->fetchAll(PDO::FETCH_ASSOC)));
            return $response->withHeader('Content-Type', 'application/json');
        });

        // Dernière valeur de chaque grandeur dans une salle
        $group->get('/rooms/{code}/latest', function (Request $request, Response $response, array $args) {
            $db = $this->get(PDO::class);
            $sth = $db->prepare("WITH target AS (
                                     SELECT id FROM room WHERE code = :room_code
                                 )
                                 SELECT m.type, m.value, m.unit, m.measured_at
                                 FROM measurement m
                                 JOIN target t ON t.id = m.room_id
                                 JOIN (
                                     SELECT mm.type, MAX(mm.measured_at) AS last_at
                                     FROM measurement mm
                                     JOIN target t2 ON t2.id = mm.room_id
                                     GROUP BY mm.type
                                 ) last_m ON last_m.type = m.type AND last_m.last_at = m.measured_at");
            $sth->execute(['room_code' => $args['code']]);
            $response->getBody()->write(json_encode($sth->fetchAll(PDO::FETCH_ASSOC)));
            return $response->withHeader('Content-Type', 'application/json');
        });

        // =========================================================
        // USER (id, email, password_hash, is_active, role_id)
        // =========================================================
        $group->get('/users', function (Request $request, Response $response) {
            $db = $this->get(PDO::class);
            $data = $db->query("SELECT id, email, is_active, role_id FROM `user`")
                ->fetchAll(PDO::FETCH_ASSOC);
            $response->getBody()->write(json_encode($data));
            return $response->withHeader('Content-Type', 'application/json');
        });

        $group->get('/users/{id}', function (Request $request, Response $response, array $args) {
            $db = $this->get(PDO::class);
            $sth = $db->prepare("SELECT id, email, is_active, role_id
                                 FROM `user` WHERE id = :id");
            $sth->execute(['id' => $args['id']]);
            $data = $sth->fetch(PDO::FETCH_ASSOC);
            if (!$data) {
                $response->getBody()->write(json_encode(['message' => 'Utilisateur introuvable']));
                return $response->withStatus(404)->withHeader('Content-Type', 'application/json');
            }
            $response->getBody()->write(json_encode($data));
            return $response->withHeader('Content-Type', 'application/json');
        });

        $group->post('/users', function (Request $request, Response $response) {
            $input = $request->getParsedBody();
            $hash = password_hash($input['password'], PASSWORD_DEFAULT);
            $db = $this->get(PDO::class);
            $sth = $db->prepare("INSERT INTO `user` (email, password_hash, role_id)
                                 VALUES (:email, :hash, :role)");
            $sth->execute(['email' => $input['email'], 'hash' => $hash, 'role' => $input['role_id']]);
            $response->getBody()->write(json_encode(['message' => 'Utilisateur ajouté', 'id' => $db->lastInsertId()]));
            return $response->withStatus(201)->withHeader('Content-Type', 'application/json');
        });

        $group->delete('/users/{id}', function (Request $request, Response $response, array $args) {
            $db = $this->get(PDO::class);
            $sth = $db->prepare("DELETE FROM `user` WHERE id = :id");
            $sth->execute(['id' => $args['id']]);
            $status = $sth->rowCount() === 0 ? 404 : 200;
            $msg = $status === 404 ? 'Utilisateur introuvable' : 'Utilisateur supprimé';
            $response->getBody()->write(json_encode(['message' => $msg]));
            return $response->withStatus($status)->withHeader('Content-Type', 'application/json');
        });

        // Contenus d'un utilisateur
        $group->get('/users/{id}/contents', function (Request $request, Response $response, array $args) {
            $db = $this->get(PDO::class);
            $sth = $db->prepare("SELECT * FROM `content` WHERE author_id = :id ORDER BY id DESC");
            $sth->execute(['id' => $args['id']]);
            $response->getBody()->write(json_encode($sth->fetchAll(PDO::FETCH_ASSOC)));
            return $response->withHeader('Content-Type', 'application/json');
        });

        // =========================================================
        // CONTENT (id, author_id, type, title, body, media_url, moderation_status)
        // =========================================================
        $group->get('/contents', function (Request $request, Response $response) {
            $db = $this->get(PDO::class);
            $data = $db->query("SELECT * FROM `content`")->fetchAll(PDO::FETCH_ASSOC);
            $response->getBody()->write(json_encode($data));
            return $response->withHeader('Content-Type', 'application/json');
        });

        $group->get('/contents/{id}', function (Request $request, Response $response, array $args) {
            $db = $this->get(PDO::class);
            $sth = $db->prepare("SELECT * FROM `content` WHERE id = :id");
            $sth->execute(['id' => $args['id']]);
            $data = $sth->fetch(PDO::FETCH_ASSOC);
            if (!$data) {
                $response->getBody()->write(json_encode(['message' => 'Contenu introuvable']));
                return $response->withStatus(404)->withHeader('Content-Type', 'application/json');
            }
            $response->getBody()->write(json_encode($data));
            return $response->withHeader('Content-Type', 'application/json');
        });

        // moderation_status = 'en_attente' par défaut : on ne le passe pas
        $group->post('/contents', function (Request $request, Response $response) {
            $input = $request->getParsedBody();
            $db = $this->get(PDO::class);
            $sth = $db->prepare("INSERT INTO `content` (author_id, type, title, body, media_url)
                                 VALUES (:author, :type, :title, :body, :media_url)");
            $sth->execute([
                'author'    => $input['author_id'],   // TODO : à lire dans le JWT plus tard
                'type'      => $input['type'],
                'title'     => $input['title'],
                'body'      => $input['body'] ?? null,
                'media_url' => $input['media_url'] ?? null,
            ]);
            $response->getBody()->write(json_encode(['message' => 'Contenu ajouté', 'id' => $db->lastInsertId()]));
            return $response->withStatus(201)->withHeader('Content-Type', 'application/json');
        });

        // Modération : en_attente / valide / refuse
        $group->put('/contents/{id}/moderation', function (Request $request, Response $response, array $args) {
            $input = $request->getParsedBody();
            if (!in_array($input['moderation_status'] ?? '', ['en_attente', 'valide', 'refuse'], true)) {
                $response->getBody()->write(json_encode(['message' => 'Statut invalide']));
                return $response->withStatus(400)->withHeader('Content-Type', 'application/json');
            }
            $db = $this->get(PDO::class);
            $sth = $db->prepare("UPDATE `content` SET moderation_status = :s WHERE id = :id");
            $sth->execute(['s' => $input['moderation_status'], 'id' => $args['id']]);
            $response->getBody()->write(json_encode(['message' => 'Statut mis à jour']));
            return $response->withHeader('Content-Type', 'application/json');
        });

        $group->delete('/contents/{id}', function (Request $request, Response $response, array $args) {
            $db = $this->get(PDO::class);
            $sth = $db->prepare("DELETE FROM `content` WHERE id = :id");
            $sth->execute(['id' => $args['id']]);
            $status = $sth->rowCount() === 0 ? 404 : 200;
            $msg = $status === 404 ? 'Contenu introuvable' : 'Contenu supprimé';
            $response->getBody()->write(json_encode(['message' => $msg]));
            return $response->withStatus($status)->withHeader('Content-Type', 'application/json');
        });

        // =========================================================
        // DISPLAY (id, code, name, ip_address, version, last_heartbeat_at, room_id)
        // identifié par son code
        // =========================================================
        $group->get('/displays', function (Request $request, Response $response) {
            $db = $this->get(PDO::class);
            $data = $db->query("SELECT d.code, d.name, d.ip_address, d.version, d.last_heartbeat_at,
                                       (d.last_heartbeat_at >= UTC_TIMESTAMP() - INTERVAL 90 SECOND) AS is_online,
                                       r.code AS room_code, r.name AS room_name,
                                       z.code AS zone_code, z.name AS zone_name
                                FROM display d
                                JOIN room r ON r.id = d.room_id
                                JOIN zone z ON z.id = r.zone_id
                                ORDER BY z.name, r.name, d.name")->fetchAll(PDO::FETCH_ASSOC);
            $response->getBody()->write(json_encode($data));
            return $response->withHeader('Content-Type', 'application/json');
        });

        $group->get('/displays/{code}', function (Request $request, Response $response, array $args) {
            $db = $this->get(PDO::class);
            $sth = $db->prepare("SELECT d.code, d.name, d.ip_address, d.version, d.last_heartbeat_at,
                                        (d.last_heartbeat_at >= UTC_TIMESTAMP() - INTERVAL 90 SECOND) AS is_online,
                                        r.code AS room_code, r.name AS room_name,
                                        z.code AS zone_code, z.name AS zone_name
                                 FROM display d
                                 JOIN room r ON r.id = d.room_id
                                 JOIN zone z ON z.id = r.zone_id
                                 WHERE d.code = :code");
            $sth->execute(['code' => $args['code']]);
            $data = $sth->fetch(PDO::FETCH_ASSOC);
            if (!$data) {
                $response->getBody()->write(json_encode(['message' => 'Écran introuvable']));
                return $response->withStatus(404)->withHeader('Content-Type', 'application/json');
            }
            $response->getBody()->write(json_encode($data));
            return $response->withHeader('Content-Type', 'application/json');
        });

        // Corps : code, name, ip_address, version (optionnel), room_code
        $group->post('/displays', function (Request $request, Response $response) {
            $input = $request->getParsedBody();
            $db = $this->get(PDO::class);
            $sth = $db->prepare("INSERT INTO `display` (code, name, ip_address, version, room_id)
                                 SELECT :code, :nom, :ip, :version, r.id FROM `room` r WHERE r.code = :room_code");
            $sth->execute([
                'code'      => $input['code'],
                'nom'       => $input['name'],
                'ip'        => $input['ip_address'],
                'version'   => $input['version'] ?? null,
                'room_code' => $input['room_code'],
            ]);
            if ($sth->rowCount() === 0) {
                $response->getBody()->write(json_encode(['message' => 'Salle introuvable']));
                return $response->withStatus(404)->withHeader('Content-Type', 'application/json');
            }
            $response->getBody()->write(json_encode(['message' => 'Écran ajouté', 'code' => $input['code']]));
            return $response->withStatus(201)->withHeader('Content-Type', 'application/json');
        });

        // Heartbeat : met à jour last_heartbeat_at (en UTC)
        $group->post('/displays/{code}/heartbeat', function (Request $request, Response $response, array $args) {
            $db = $this->get(PDO::class);
            $sth = $db->prepare("UPDATE `display` SET last_heartbeat_at = UTC_TIMESTAMP() WHERE code = :code");
            $sth->execute(['code' => $args['code']]);
            $status = $sth->rowCount() === 0 ? 404 : 200;
            $msg = $status === 404 ? 'Écran introuvable' : 'Heartbeat enregistré';
            $response->getBody()->write(json_encode(['message' => $msg]));
            return $response->withStatus($status)->withHeader('Content-Type', 'application/json');
        });

        $group->delete('/displays/{code}', function (Request $request, Response $response, array $args) {
            $db = $this->get(PDO::class);
            $sth = $db->prepare("DELETE FROM `display` WHERE code = :code");
            $sth->execute(['code' => $args['code']]);
            $status = $sth->rowCount() === 0 ? 404 : 200;
            $msg = $status === 404 ? 'Écran introuvable' : 'Écran supprimé';
            $response->getBody()->write(json_encode(['message' => $msg]));
            return $response->withStatus($status)->withHeader('Content-Type', 'application/json');
        });

        // =========================================================
        // MEASUREMENT (id, room_id, type, value, unit, measured_at)
        // La salle se désigne par son code (room / room_code).
        // =========================================================
        // GET /measurements?room=<code>&type=&from=&to=   (dates en UTC : 'AAAA-MM-JJ HH:MM:SS')
        $group->get('/measurements', function (Request $request, Response $response) {
            $q = $request->getQueryParams();
            $db = $this->get(PDO::class);

            if (empty($q['room'])) {
                $response->getBody()->write(json_encode(['message' => 'Paramètre room (code de la salle) obligatoire']));
                return $response->withStatus(400)->withHeader('Content-Type', 'application/json');
            }

            $sql = "SELECT m.measured_at, m.type, m.value, m.unit
                    FROM `measurement` m
                    JOIN `room` r ON r.id = m.room_id
                    WHERE r.code = :room_code";
            $params = ['room_code' => $q['room']];

            if (!empty($q['type'])) {
                $sql .= " AND m.type = :type";
                $params['type'] = $q['type'];
            }
            if (!empty($q['from']) && !empty($q['to'])) {
                $sql .= " AND m.measured_at BETWEEN :from AND :to ORDER BY m.measured_at, m.type";
                $params['from'] = $q['from'];
                $params['to'] = $q['to'];
            } else {
                $sql .= " ORDER BY m.measured_at DESC LIMIT 100";
            }

            $sth = $db->prepare($sql);
            $sth->execute($params);
            $response->getBody()->write(json_encode($sth->fetchAll(PDO::FETCH_ASSOC)));
            return $response->withHeader('Content-Type', 'application/json');
        });

        $group->get('/measurements/{id}', function (Request $request, Response $response, array $args) {
            $db = $this->get(PDO::class);
            $sth = $db->prepare("SELECT m.id, r.code AS room_code, m.type, m.value, m.unit, m.measured_at
                                 FROM `measurement` m
                                 JOIN `room` r ON r.id = m.room_id
                                 WHERE m.id = :id");
            $sth->execute(['id' => $args['id']]);
            $data = $sth->fetch(PDO::FETCH_ASSOC);
            if (!$data) {
                $response->getBody()->write(json_encode(['message' => 'Mesure introuvable']));
                return $response->withStatus(404)->withHeader('Content-Type', 'application/json');
            }
            $response->getBody()->write(json_encode($data));
            return $response->withHeader('Content-Type', 'application/json');
        });

        // Corps : room_code, type, value, unit
        $group->post('/measurements', function (Request $request, Response $response) {
            $input = $request->getParsedBody();
            $db = $this->get(PDO::class);
            $sth = $db->prepare("INSERT INTO `measurement` (room_id, type, value, unit, measured_at)
                                 SELECT r.id, :type, :valeur, :unite, UTC_TIMESTAMP()
                                 FROM `room` r WHERE r.code = :room_code");
            $sth->execute([
                'room_code' => $input['room_code'],
                'type'      => $input['type'],
                'valeur'    => $input['value'],
                'unite'     => $input['unit'],
            ]);
            if ($sth->rowCount() === 0) {
                $response->getBody()->write(json_encode(['message' => 'Salle introuvable']));
                return $response->withStatus(404)->withHeader('Content-Type', 'application/json');
            }
            $response->getBody()->write(json_encode(['message' => 'Mesure ajoutée', 'id' => $db->lastInsertId()]));
            return $response->withStatus(201)->withHeader('Content-Type', 'application/json');
        });

        $group->delete('/measurements/{id}', function (Request $request, Response $response, array $args) {
            $db = $this->get(PDO::class);
            $sth = $db->prepare("DELETE FROM `measurement` WHERE id = :id");
            $sth->execute(['id' => $args['id']]);
            $status = $sth->rowCount() === 0 ? 404 : 200;
            $msg = $status === 404 ? 'Mesure introuvable' : 'Mesure supprimée';
            $response->getBody()->write(json_encode(['message' => $msg]));
            return $response->withStatus($status)->withHeader('Content-Type', 'application/json');
        });

    })->add(new \App\Middleware\RoleMiddleware())->add(new JwtMiddleware());
};

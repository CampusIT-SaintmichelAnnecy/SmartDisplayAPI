<?php

declare(strict_types=1);

use Phinx\Seed\AbstractSeed;

/**
 * Données de démonstration FICTIVES, alignées sur les exemples du contrat du prof :
 * zones batiment-b et hall, salles b204 et hall, écrans self (b204) et hall (hall).
 * La salle réelle f101 et sa zone batiment-b sont créées par une migration (AddRoomF101) :
 * ce seeder réutilise la zone batiment-b si elle existe déjà.
 *
 * À lancer sur une base qui vient d'être migrée, après RoleSeeder. Ignoré si la salle b204 existe déjà.
 * Mot de passe du compte admin : variable d'environnement DEMO_ADMIN_PASSWORD.
 * Nombre de jours de mesures : variable DEMO_DAYS (7 par défaut).
 */
class DemoSeeder extends AbstractSeed
{
    public function getDependencies(): array
    {
        return ['RoleSeeder'];
    }

    public function run(): void
    {
        // 1. Vérifications avant d'insérer quoi que ce soit
        $password = getenv('DEMO_ADMIN_PASSWORD');
        if ($password === false || $password === '') {
            throw new RuntimeException('Définir DEMO_ADMIN_PASSWORD avant de lancer DemoSeeder.');
        }
        if ($this->fetchRow("SELECT id FROM room WHERE code = 'b204'") !== false) {
            $this->getOutput()->writeln('La salle de démo b204 existe déjà : DemoSeeder ignoré.');
            return;
        }
        $days = (int) (getenv('DEMO_DAYS') ?: 7);
        $now = time();

        // 2. Zones (code = nom dans les topics contents/{zone} et alerts/{zone})
        //    batiment-b peut déjà exister (migration AddRoomF101) : on ne crée que les zones manquantes.
        $zones = $this->idsByCode('zone');
        $missing = [];
        foreach (['batiment-b' => 'Bâtiment B', 'hall' => 'Hall'] as $code => $name) {
            if (!isset($zones[$code])) {
                $missing[] = ['code' => $code, 'name' => $name];
            }
        }
        if ($missing !== []) {
            $this->table('zone')->insert($missing)->saveData();
        }
        $zones = $this->idsByCode('zone');

        // 3. Salles (code = nom dans les topics sensors/{salle}/...)
        $this->table('room')->insert([
            ['zone_id' => $zones['batiment-b'], 'code' => 'b204', 'name' => 'Salle B204'],
            ['zone_id' => $zones['hall'],       'code' => 'hall', 'name' => 'Hall'],
        ])->saveData();
        $rooms = $this->idsByCode('room');

        // 4. Écrans : self en ligne (dernier état du contrat), hall hors ligne (Last Will)
        $this->table('display')->insert([
            [
                'room_id' => $rooms['b204'], 'code' => 'self', 'name' => 'Écran self',
                'ip_address' => '192.168.50.11', 'version' => '1.3.0',
                'last_heartbeat_at' => gmdate('Y-m-d H:i:s', $now - 20),
                'status' => 'online', 'cpu' => 23.5, 'cpu_temp' => 52.1, 'uptime_s' => 86400, 'page' => 'meteo',
            ],
            [
                'room_id' => $rooms['hall'], 'code' => 'hall', 'name' => 'Écran hall',
                'ip_address' => '192.168.50.12', 'version' => '1.3.0',
                'last_heartbeat_at' => gmdate('Y-m-d H:i:s', $now - 3600),
                'status' => 'offline', 'cpu' => null, 'cpu_temp' => null, 'uptime_s' => null, 'page' => null,
            ],
        ])->saveData();

        // 5. Capteurs dont le modèle est connu (code de l'équipe Edge).
        //    Température, humidité et bruit : modèles à confirmer, donc pas encore inventoriés.
        $this->table('sensor')->insert([
            ['room_id' => $rooms['b204'], 'model' => 'SDS011', 'type' => 'pm25',     'unit' => 'µg/m³', 'bus' => 'UART'],
            ['room_id' => $rooms['b204'], 'model' => 'SDS011', 'type' => 'pm10',     'unit' => 'µg/m³', 'bus' => 'UART'],
            ['room_id' => $rooms['b204'], 'model' => 'PIR',    'type' => 'presence', 'unit' => 'bool',  'bus' => 'GPIO'],
        ])->saveData();

        // 6. Compte admin fictif (le mot de passe n'est stocké que sous forme de hash)
        $adminRoleId = (int) $this->fetchRow("SELECT id FROM role WHERE name = 'admin'")['id'];
        $algo = defined('PASSWORD_ARGON2ID') ? PASSWORD_ARGON2ID : PASSWORD_DEFAULT;
        $this->table('user')->insert([
            'role_id' => $adminRoleId,
            'email' => 'admin@smartdisplay.local',
            'password_hash' => password_hash($password, $algo),
            'is_active' => 1,
        ])->saveData();
        $adminId = (int) $this->fetchRow("SELECT id FROM `user` WHERE email = 'admin@smartdisplay.local'")['id'];

        // 7. Contenus : un validé sur les deux zones, un en attente (ne doit pas s'afficher),
        //    un validé mais expiré (ne doit pas s'afficher non plus)
        $this->table('content')->insert([
            [
                'author_id' => $adminId, 'type' => 'announcement', 'title' => 'Bienvenue',
                'body' => 'Bienvenue sur le Smart Display du lycée.',
                'start_at' => gmdate('Y-m-d H:i:s', $now - 86400), 'end_at' => gmdate('Y-m-d H:i:s', $now + 30 * 86400),
                'duration_s' => 10, 'priority' => 1, 'moderation_status' => 'valide',
            ],
            [
                'author_id' => $adminId, 'type' => 'event', 'title' => 'Portes ouvertes',
                'body' => 'Samedi de 9 h à 13 h.',
                'start_at' => gmdate('Y-m-d H:i:s', $now - 86400), 'end_at' => gmdate('Y-m-d H:i:s', $now + 30 * 86400),
                'duration_s' => 15, 'priority' => 0, 'moderation_status' => 'en_attente',
            ],
            [
                'author_id' => $adminId, 'type' => 'announcement', 'title' => 'Message expiré',
                'body' => 'Ce contenu est terminé.',
                'start_at' => gmdate('Y-m-d H:i:s', $now - 10 * 86400), 'end_at' => gmdate('Y-m-d H:i:s', $now - 86400),
                'duration_s' => 10, 'priority' => 0, 'moderation_status' => 'valide',
            ],
        ])->saveData();
        $contents = [];
        foreach ($this->fetchAll('SELECT id, title FROM content') as $row) {
            $contents[$row['title']] = (int) $row['id'];
        }
        $this->table('content_zone')->insert([
            ['content_id' => $contents['Bienvenue'],       'zone_id' => $zones['batiment-b']],
            ['content_id' => $contents['Bienvenue'],       'zone_id' => $zones['hall']],
            ['content_id' => $contents['Portes ouvertes'], 'zone_id' => $zones['hall']],
            ['content_id' => $contents['Message expiré'],  'zone_id' => $zones['hall']],
        ])->saveData();

        // 8. Une alerte d'exercice PPMS, déjà fermée (aucune alerte active)
        $this->table('alert')->insert([
            'zone_id' => null, 'type' => 'ppms', 'level' => 'critical',
            'title' => 'Exercice de confinement', 'message' => 'Exercice terminé.',
            'active' => 0, 'created_by' => $adminId,
            'closed_at' => gmdate('Y-m-d H:i:s', $now - 2 * 86400),
        ])->saveData();

        // 9. Mesures de la salle b204 : une valeur par minute et par type, plus fortes en journée
        mt_srand(42); // mêmes valeurs à chaque exécution
        $start = intdiv($now, 60) * 60 - $days * 86400;
        $table = $this->table('measurement');
        $batch = [];
        for ($t = $start; $t < $now; $t += 60) {
            $at = gmdate('Y-m-d H:i:s', $t);
            $hour = ((int) gmdate('G', $t) + 1) % 24; // heure française approximative
            $weekday = (int) gmdate('N', $t) <= 5;
            $day = max(0.0, sin(($hour - 7) / 12 * M_PI)); // 0 la nuit, 1 vers 13 h
            $inClass = $weekday && $hour >= 8 && $hour < 18;

            $pm25 = 8 + 7 * $day + mt_rand(-20, 20) / 10;
            $values = [
                'pm25'        => [round($pm25, 1), 'µg/m³'],
                'pm10'        => [round($pm25 * 1.6 + mt_rand(-20, 20) / 10, 1), 'µg/m³'],
                'temperature' => [round(19 + 3 * $day + mt_rand(-5, 5) / 10, 1), '°C'],
                'humidity'    => [round(45 + 8 * $day + mt_rand(-20, 20) / 10, 1), '%'],
                'noise'       => [round(($inClass ? 55 : 32) + mt_rand(-60, 60) / 10, 1), 'dBA'],
                'presence'    => [($inClass && mt_rand(1, 10) <= 8) ? 1 : 0, 'bool'],
            ];
            foreach ($values as $type => [$value, $unit]) {
                $batch[] = ['room_id' => $rooms['b204'], 'type' => $type, 'value' => $value, 'unit' => $unit, 'measured_at' => $at];
            }

            if (count($batch) >= 1500) {
                $table->insert($batch)->saveData();
                $batch = [];
            }
        }
        if ($batch !== []) {
            $table->insert($batch)->saveData();
        }
    }

    /**
     * Renvoie [code => id] pour une table qui a une colonne code, par exemple ['b204' => 1].
     */
    private function idsByCode(string $table): array
    {
        $ids = [];
        foreach ($this->fetchAll("SELECT id, code FROM $table") as $row) {
            $ids[$row['code']] = (int) $row['id'];
        }
        return $ids;
    }
}

<?php

declare(strict_types=1);

use Phinx\Seed\AbstractSeed;

/**
 * Données de démonstration (fictives) : zones, salles, écrans, capteurs,
 * un compte admin, un contenu et plusieurs jours de mesures.
 *
 * À lancer sur une base qui vient d'être migrée, après RoleSeeder.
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
        $zoneCount = (int) $this->fetchRow('SELECT COUNT(*) AS nb FROM zone')['nb'];
        if ($zoneCount > 0) {
            $this->getOutput()->writeln('La base contient déjà des zones : DemoSeeder ignoré.');
            return;
        }
        $days = (int) (getenv('DEMO_DAYS') ?: 7);

        // 2. Zones
        $this->table('zone')->insert([
            ['name' => 'Hall'],
            ['name' => 'Self'],
            ['name' => 'Couloir BTS'],
            ['name' => 'Bâtiment B'],
        ])->saveData();
        $zones = $this->idsBy('zone', 'name');

        // 3. Salles (code = nom de la salle dans les topics MQTT)
        $this->table('room')->insert([
            ['zone_id' => $zones['Hall'],        'code' => 'hall',        'name' => 'Hall'],
            ['zone_id' => $zones['Self'],        'code' => 'self',        'name' => 'Self'],
            ['zone_id' => $zones['Couloir BTS'], 'code' => 'couloir-bts', 'name' => 'Couloir BTS'],
            ['zone_id' => $zones['Bâtiment B'],  'code' => 'b12',         'name' => 'Salle B12'],
        ])->saveData();
        $rooms = $this->idsBy('room', 'code');

        // 4. Écrans : trois en ligne, un hors ligne (dernier heartbeat il y a 1 h)
        $now = time();
        $recent = gmdate('Y-m-d H:i:s', $now - 20);
        $old = gmdate('Y-m-d H:i:s', $now - 3600);
        $this->table('display')->insert([
            ['room_id' => $rooms['hall'],        'name' => 'ecran-hall',        'ip_address' => '192.168.50.11', 'version' => '0.1.0', 'last_heartbeat_at' => $recent],
            ['room_id' => $rooms['self'],        'name' => 'ecran-self',        'ip_address' => '192.168.50.12', 'version' => '0.1.0', 'last_heartbeat_at' => $recent],
            ['room_id' => $rooms['couloir-bts'], 'name' => 'ecran-couloir-bts', 'ip_address' => '192.168.50.13', 'version' => '0.1.0', 'last_heartbeat_at' => $recent],
            ['room_id' => $rooms['b12'],         'name' => 'ecran-b12',         'ip_address' => '192.168.50.14', 'version' => '0.1.0', 'last_heartbeat_at' => $old],
        ])->saveData();

        // 5. Capteurs (inventaire, d'après le code de l'équipe Edge)
        $this->table('sensor')->insert([
            ['room_id' => $rooms['couloir-bts'], 'model' => 'SDS011', 'type' => 'pm25',     'unit' => 'µg/m³', 'bus' => 'UART'],
            ['room_id' => $rooms['couloir-bts'], 'model' => 'SDS011', 'type' => 'pm10',     'unit' => 'µg/m³', 'bus' => 'UART'],
            ['room_id' => $rooms['b12'],         'model' => 'MQ-7',   'type' => 'co',       'unit' => 'ppm',   'bus' => 'ANALOG'],
            ['room_id' => $rooms['hall'],        'model' => 'PIR',    'type' => 'presence', 'unit' => 'bool',  'bus' => 'GPIO'],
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

        // 7. Un contenu validé
        $this->table('content')->insert([
            'author_id' => $adminId,
            'type' => 'texte',
            'title' => 'Bienvenue',
            'body' => 'Bienvenue sur le Smart Display du lycée.',
            'moderation_status' => 'valide',
        ])->saveData();

        // 8. Mesures : une valeur par minute, plus élevées en journée
        mt_srand(42); // mêmes valeurs à chaque exécution
        $start = intdiv($now, 60) * 60 - $days * 86400;
        $table = $this->table('measurement');
        $batch = [];
        for ($t = $start; $t < $now; $t += 60) {
            $at = gmdate('Y-m-d H:i:s', $t);
            $hour = ((int) gmdate('G', $t) + 1) % 24; // heure française approximative
            $day = max(0.0, sin(($hour - 7) / 12 * M_PI)); // 0 la nuit, 1 vers 13 h

            $pm25 = 8 + 7 * $day + mt_rand(-20, 20) / 10;
            $pm10 = $pm25 * 1.6 + mt_rand(-20, 20) / 10;
            $co = max(0.0, 1.2 + 2.5 * $day + mt_rand(-5, 5) / 10);

            $batch[] = ['room_id' => $rooms['couloir-bts'], 'type' => 'pm25', 'value' => round($pm25, 1), 'unit' => 'µg/m³', 'measured_at' => $at];
            $batch[] = ['room_id' => $rooms['couloir-bts'], 'type' => 'pm10', 'value' => round($pm10, 1), 'unit' => 'µg/m³', 'measured_at' => $at];
            $batch[] = ['room_id' => $rooms['b12'],         'type' => 'co',   'value' => round($co, 1),   'unit' => 'ppm',   'measured_at' => $at];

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
     * Renvoie [valeur de la colonne => id] pour une table, par exemple ['hall' => 1].
     */
    private function idsBy(string $table, string $column): array
    {
        $ids = [];
        foreach ($this->fetchAll("SELECT id, $column FROM $table") as $row) {
            $ids[$row[$column]] = (int) $row['id'];
        }
        return $ids;
    }
}

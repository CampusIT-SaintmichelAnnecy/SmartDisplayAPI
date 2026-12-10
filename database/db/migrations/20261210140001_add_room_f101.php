<?php

declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

/**
 * Salle réelle F101 (capteurs et écran du projet), décidée avec le prof le 10/12 :
 * - zone   batiment-b  "Bâtiment B"  (topic alerts/batiment-b)
 * - salle  f101        "Salle F101"  (topics sensors/f101/…)
 * - écran  ecran-f101  "Écran F101"  (topics displays/ecran-f101/…)
 *
 * Donnée réelle, nécessaire aussi en production : sans la salle f101,
 * l'ingestion ignore les mesures de la Pi. C'est pourquoi c'est une migration
 * (lancée à chaque déploiement) et pas un seeder de démo.
 *
 * La zone batiment-b peut déjà exister (données de démo) : elle n'est créée que si elle manque.
 * Adresse IP provisoire 192.0.2.101 : plage réservée à la documentation (RFC 5737),
 * jamais utilisée sur un vrai réseau. À remplacer quand l'écran sera branché.
 */
final class AddRoomF101 extends AbstractMigration
{
    public function up(): void
    {
        // 1. Zone batiment-b, seulement si elle n'existe pas encore
        $this->execute(<<<'SQL'
            INSERT INTO zone (code, name)
            SELECT 'batiment-b', 'Bâtiment B'
            FROM DUAL
            WHERE NOT EXISTS (SELECT 1 FROM zone WHERE code = 'batiment-b')
            SQL);

        // 2. Salle f101 dans la zone batiment-b
        $this->execute(<<<'SQL'
            INSERT INTO room (zone_id, code, name)
            SELECT id, 'f101', 'Salle F101'
            FROM zone
            WHERE code = 'batiment-b'
            SQL);

        // 3. Écran ecran-f101 dans la salle f101 (pas encore de heartbeat : statut vide)
        $this->execute(<<<'SQL'
            INSERT INTO display (room_id, code, name, ip_address)
            SELECT id, 'ecran-f101', 'Écran F101', '192.0.2.101'
            FROM room
            WHERE code = 'f101'
            SQL);
    }

    public function down(): void
    {
        // 1. Refus si la salle a déjà de vraies données : un rollback ne doit pas les détruire
        $used = $this->fetchRow(<<<'SQL'
            SELECT (SELECT COUNT(*) FROM measurement m JOIN room r ON r.id = m.room_id WHERE r.code = 'f101')
                 + (SELECT COUNT(*) FROM course c JOIN room r ON r.id = c.room_id WHERE r.code = 'f101')
                 + (SELECT COUNT(*) FROM sensor s JOIN room r ON r.id = s.room_id WHERE r.code = 'f101') AS nb
            SQL);
        if ((int) $used['nb'] > 0) {
            throw new RuntimeException('La salle f101 a déjà des mesures, des cours ou des capteurs : rollback refusé.');
        }

        // 2. L'écran, puis la salle
        $this->execute("DELETE FROM display WHERE code = 'ecran-f101'");
        $this->execute("DELETE FROM room WHERE code = 'f101'");

        // 3. La zone, seulement si plus rien ne l'utilise (elle peut servir aux données de démo)
        $this->execute(<<<'SQL'
            DELETE FROM zone
            WHERE code = 'batiment-b'
              AND NOT EXISTS (SELECT 1 FROM room WHERE room.zone_id = zone.id)
              AND NOT EXISTS (SELECT 1 FROM content_zone WHERE content_zone.zone_id = zone.id)
              AND NOT EXISTS (SELECT 1 FROM alert WHERE alert.zone_id = zone.id)
            SQL);
    }
}

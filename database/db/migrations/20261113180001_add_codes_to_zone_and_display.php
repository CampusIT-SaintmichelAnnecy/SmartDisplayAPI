<?php

declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

/**
 * Codes texte uniques, identiques à ceux des topics MQTT (contrat v1) :
 * zone "batiment-b", salle "b204", écran "self".
 * Format imposé par une contrainte CHECK : minuscules, chiffres et tirets.
 * Le code de zone "global" est interdit (topic réservé alerts/global).
 */
final class AddCodesToZoneAndDisplay extends AbstractMigration
{
    public function up(): void
    {
        // 1. Zones : colonne code unique + format + "global" interdit
        $this->table('zone')
            ->addColumn('code', 'string', ['limit' => 50, 'null' => false, 'after' => 'id'])
            ->addIndex('code', ['unique' => true, 'name' => 'uq_zone_code'])
            ->update();
        $this->execute("ALTER TABLE zone ADD CONSTRAINT ck_zone_code CHECK (code REGEXP '^[a-z0-9-]+$' AND code <> 'global')");

        // 2. Salles : la colonne existe déjà, on ajoute seulement le format
        $this->execute("ALTER TABLE room ADD CONSTRAINT ck_room_code CHECK (code REGEXP '^[a-z0-9-]+$')");

        // 3. Écrans : colonne code unique + format
        $this->table('display')
            ->addColumn('code', 'string', ['limit' => 50, 'null' => false, 'after' => 'room_id'])
            ->addIndex('code', ['unique' => true, 'name' => 'uq_display_code'])
            ->update();
        $this->execute("ALTER TABLE display ADD CONSTRAINT ck_display_code CHECK (code REGEXP '^[a-z0-9-]+$')");
    }

    public function down(): void
    {
        $this->execute('ALTER TABLE display DROP CHECK ck_display_code');
        $this->table('display')
            ->removeIndexByName('uq_display_code')
            ->removeColumn('code')
            ->update();

        $this->execute('ALTER TABLE room DROP CHECK ck_room_code');

        $this->execute('ALTER TABLE zone DROP CHECK ck_zone_code');
        $this->table('zone')
            ->removeIndexByName('uq_zone_code')
            ->removeColumn('code')
            ->update();
    }
}

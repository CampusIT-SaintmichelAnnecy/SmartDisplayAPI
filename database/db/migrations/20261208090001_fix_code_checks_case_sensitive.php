<?php

declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

/**
 * Correction : les CHECK de format des codes acceptaient les MAJUSCULES.
 *
 * Avec la collation utf8mb4_0900_ai_ci (insensible à la casse), REGEXP l'est aussi :
 * 'F101' REGEXP '^[a-z0-9-]+$' vaut 1. Testé sur MySQL 8.
 * REGEXP_LIKE(code, motif, 'c') force une comparaison sensible à la casse.
 *
 * On ne modifie jamais une migration déjà appliquée : on remplace les contraintes ici.
 */
final class FixCodeChecksCaseSensitive extends AbstractMigration
{
    public function up(): void
    {
        // 1. Zones (le code "global" reste interdit)
        $this->execute('ALTER TABLE zone DROP CHECK ck_zone_code');
        $this->execute("ALTER TABLE zone ADD CONSTRAINT ck_zone_code CHECK (REGEXP_LIKE(code, '^[a-z0-9-]+$', 'c') AND code <> 'global')");

        // 2. Salles
        $this->execute('ALTER TABLE room DROP CHECK ck_room_code');
        $this->execute("ALTER TABLE room ADD CONSTRAINT ck_room_code CHECK (REGEXP_LIKE(code, '^[a-z0-9-]+$', 'c'))");

        // 3. Écrans
        $this->execute('ALTER TABLE display DROP CHECK ck_display_code');
        $this->execute("ALTER TABLE display ADD CONSTRAINT ck_display_code CHECK (REGEXP_LIKE(code, '^[a-z0-9-]+$', 'c'))");
    }

    public function down(): void
    {
        $this->execute('ALTER TABLE display DROP CHECK ck_display_code');
        $this->execute("ALTER TABLE display ADD CONSTRAINT ck_display_code CHECK (code REGEXP '^[a-z0-9-]+$')");

        $this->execute('ALTER TABLE room DROP CHECK ck_room_code');
        $this->execute("ALTER TABLE room ADD CONSTRAINT ck_room_code CHECK (code REGEXP '^[a-z0-9-]+$')");

        $this->execute('ALTER TABLE zone DROP CHECK ck_zone_code');
        $this->execute("ALTER TABLE zone ADD CONSTRAINT ck_zone_code CHECK (code REGEXP '^[a-z0-9-]+$' AND code <> 'global')");
    }
}

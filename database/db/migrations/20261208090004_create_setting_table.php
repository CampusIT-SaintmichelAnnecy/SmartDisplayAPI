<?php

declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

/**
 * Réglages généraux de l'écran : ville météo, durées d'affichage, délai d'un capteur silencieux…
 * Une ligne par réglage. La valeur est stockée en texte : l'application la convertit.
 */
final class CreateSettingTable extends AbstractMigration
{
    public function up(): void
    {
        $this->execute(<<<'SQL'
            CREATE TABLE setting (
                id INT UNSIGNED NOT NULL AUTO_INCREMENT,
                name VARCHAR(50) NOT NULL,
                value VARCHAR(255) NOT NULL,
                description VARCHAR(200) NOT NULL DEFAULT '',
                updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                PRIMARY KEY (id),
                UNIQUE KEY uq_setting_name (name),
                CONSTRAINT ck_setting_name CHECK (REGEXP_LIKE(name, '^[a-z0-9_]+$', 'c'))
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci
            SQL);
    }

    public function down(): void
    {
        $this->execute('DROP TABLE setting');
    }
}

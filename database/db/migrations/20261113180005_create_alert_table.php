<?php

declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

/**
 * Alertes (PPMS, CO2…) : une zone, ou tout le parc si zone_id est NULL (topic alerts/global).
 *
 * Règle du contrat : une seule alerte active par zone (sinon l'API renvoie 409).
 * MySQL n'a pas d'index unique partiel, donc on utilise une colonne générée :
 * active_key = numéro de zone (0 pour global) si l'alerte est active, NULL sinon.
 * L'index unique sur active_key refuse une 2e alerte active sur la même zone,
 * et ignore les alertes fermées (plusieurs NULL sont permis dans un index unique).
 *
 * En SQL brut parce que Phinx ne sait pas créer de colonne générée.
 * MySQL interdit CASCADE sur la clé étrangère d'une colonne utilisée par une colonne générée :
 * fk_alert_zone est donc en RESTRICT pour la suppression ET la mise à jour.
 */
final class CreateAlertTable extends AbstractMigration
{
    public function up(): void
    {
        $this->execute(<<<'SQL'
            CREATE TABLE alert (
                id INT UNSIGNED NOT NULL AUTO_INCREMENT,
                zone_id INT UNSIGNED NULL,
                type VARCHAR(20) NOT NULL,
                level VARCHAR(10) NOT NULL,
                title VARCHAR(150) NOT NULL,
                message TEXT NOT NULL,
                active TINYINT(1) NOT NULL DEFAULT 1,
                active_key INT UNSIGNED GENERATED ALWAYS AS (IF(active = 1, COALESCE(zone_id, 0), NULL)) STORED,
                created_by INT UNSIGNED NOT NULL,
                created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                closed_at DATETIME NULL,
                PRIMARY KEY (id),
                UNIQUE KEY uq_alert_active_key (active_key),
                KEY idx_alert_zone (zone_id),
                KEY idx_alert_created_by (created_by),
                CONSTRAINT fk_alert_zone FOREIGN KEY (zone_id) REFERENCES zone (id) ON DELETE RESTRICT ON UPDATE RESTRICT,
                CONSTRAINT fk_alert_user FOREIGN KEY (created_by) REFERENCES `user` (id) ON DELETE RESTRICT ON UPDATE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci
            SQL);
    }

    public function down(): void
    {
        $this->execute('DROP TABLE alert');
    }
}

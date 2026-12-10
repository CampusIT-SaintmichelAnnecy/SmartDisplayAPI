<?php

declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

/**
 * Seuils d'interprétation d'une grandeur : Bon, Moyen, Mauvais… avec une couleur
 * et un indicateur d'alerte. Modifiables depuis l'application admin.
 *
 * Règle : un niveau s'applique quand min_value <= valeur < max_value
 * (NULL = pas de limite de ce côté).
 * sort_order : 1 = niveau des valeurs les plus basses.
 * Supprimer une grandeur supprime ses seuils (CASCADE).
 */
final class CreateThresholdTable extends AbstractMigration
{
    public function up(): void
    {
        $this->execute(<<<'SQL'
            CREATE TABLE threshold (
                id INT UNSIGNED NOT NULL AUTO_INCREMENT,
                measure_type_id INT UNSIGNED NOT NULL,
                sort_order TINYINT UNSIGNED NOT NULL,
                label VARCHAR(40) NOT NULL,
                min_value DECIMAL(8,2) NULL,
                max_value DECIMAL(8,2) NULL,
                color CHAR(7) NOT NULL,
                is_alert TINYINT(1) NOT NULL DEFAULT 0,
                PRIMARY KEY (id),
                UNIQUE KEY uq_threshold_type_order (measure_type_id, sort_order),
                CONSTRAINT fk_threshold_measure_type FOREIGN KEY (measure_type_id) REFERENCES measure_type (id) ON DELETE CASCADE ON UPDATE CASCADE,
                CONSTRAINT ck_threshold_bounds CHECK (min_value IS NULL OR max_value IS NULL OR min_value < max_value),
                CONSTRAINT ck_threshold_color CHECK (REGEXP_LIKE(color, '^#[0-9A-Fa-f]{6}$', 'c'))
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci
            SQL);
    }

    public function down(): void
    {
        $this->execute('DROP TABLE threshold');
    }
}

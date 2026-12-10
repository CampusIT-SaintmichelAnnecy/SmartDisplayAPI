<?php

declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

/**
 * Catalogue des grandeurs mesurées (pm25, temperature, noise…), demandé par l'écran.
 *
 * code = valeur de measurement.type et du {type} des topics sensors/{salle}/{type}.
 * range_min / range_max = plage physique du capteur (fiche technique) :
 * une valeur en dehors est une erreur de lecture, que l'ingestion peut rejeter.
 * decimals = nombre de décimales à afficher.
 *
 * Pas de clé étrangère depuis measurement.type : une nouvelle grandeur du contrat
 * (ex. co2) ne doit pas bloquer l'ingestion pendant le déploiement.
 * En SQL brut (comme la table alert) pour les contraintes CHECK.
 */
final class CreateMeasureTypeTable extends AbstractMigration
{
    public function up(): void
    {
        $this->execute(<<<'SQL'
            CREATE TABLE measure_type (
                id INT UNSIGNED NOT NULL AUTO_INCREMENT,
                code VARCHAR(20) NOT NULL,
                label VARCHAR(60) NOT NULL,
                unit VARCHAR(10) NOT NULL,
                model VARCHAR(60) NULL,
                decimals TINYINT UNSIGNED NOT NULL DEFAULT 1,
                range_min DECIMAL(8,2) NOT NULL,
                range_max DECIMAL(8,2) NOT NULL,
                PRIMARY KEY (id),
                UNIQUE KEY uq_measure_type_code (code),
                CONSTRAINT ck_measure_type_code CHECK (REGEXP_LIKE(code, '^[a-z0-9_]+$', 'c')),
                CONSTRAINT ck_measure_type_range CHECK (range_min < range_max)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci
            SQL);
    }

    public function down(): void
    {
        $this->execute('DROP TABLE measure_type');
    }
}

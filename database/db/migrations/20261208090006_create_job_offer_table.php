<?php

declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

/**
 * Offres de stage, d'alternance et d'emploi affichées sur l'écran.
 * type : internship (stage), apprenticeship (alternance), job (emploi).
 * expires_on NULL = sans date limite.
 */
final class CreateJobOfferTable extends AbstractMigration
{
    public function up(): void
    {
        $this->execute(<<<'SQL'
            CREATE TABLE job_offer (
                id INT UNSIGNED NOT NULL AUTO_INCREMENT,
                type VARCHAR(20) NOT NULL,
                job_title VARCHAR(100) NOT NULL,
                company VARCHAR(100) NOT NULL,
                location VARCHAR(80) NOT NULL,
                duration VARCHAR(120) NOT NULL,
                contact VARCHAR(150) NOT NULL,
                expires_on DATE NULL,
                is_active TINYINT(1) NOT NULL DEFAULT 1,
                created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (id),
                KEY idx_job_offer_expires (expires_on),
                CONSTRAINT ck_job_offer_type CHECK (type IN ('internship', 'apprenticeship', 'job'))
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci
            SQL);
    }

    public function down(): void
    {
        $this->execute('DROP TABLE job_offer');
    }
}

<?php

declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

/**
 * Emploi du temps hebdomadaire d'une salle (affiché sur l'écran de la salle).
 * weekday : 1 = lundi … 7 = dimanche. Heures locales du lycée.
 * Une salle qui a encore des cours ne peut pas être supprimée (RESTRICT).
 */
final class CreateCourseTable extends AbstractMigration
{
    public function up(): void
    {
        $this->execute(<<<'SQL'
            CREATE TABLE course (
                id INT UNSIGNED NOT NULL AUTO_INCREMENT,
                room_id INT UNSIGNED NOT NULL,
                class_name VARCHAR(30) NOT NULL,
                subject VARCHAR(80) NOT NULL,
                teacher VARCHAR(80) NOT NULL,
                weekday TINYINT UNSIGNED NOT NULL,
                start_time TIME NOT NULL,
                end_time TIME NOT NULL,
                PRIMARY KEY (id),
                KEY idx_course_room_day (room_id, weekday, start_time),
                CONSTRAINT fk_course_room FOREIGN KEY (room_id) REFERENCES room (id) ON DELETE RESTRICT ON UPDATE CASCADE,
                CONSTRAINT ck_course_weekday CHECK (weekday BETWEEN 1 AND 7),
                CONSTRAINT ck_course_times CHECK (end_time > start_time)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci
            SQL);
    }

    public function down(): void
    {
        $this->execute('DROP TABLE course');
    }
}

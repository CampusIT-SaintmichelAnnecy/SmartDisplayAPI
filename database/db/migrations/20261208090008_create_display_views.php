<?php

declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

/**
 * Vues prêtes à l'emploi pour l'écran, l'API et Grafana.
 *
 * SQL SECURITY INVOKER : la vue s'exécute avec les droits de celui qui l'interroge.
 * Un compte ne lit donc rien de plus par une vue que par les tables elles-mêmes,
 * et une sauvegarde restaurée sur Azure (autres comptes) reste utilisable.
 *
 * Dates : tout est en UTC (UTC_TIMESTAMP, UTC_DATE), comme dans le reste de la base.
 */
final class CreateDisplayViews extends AbstractMigration
{
    public function up(): void
    {
        // 1. Dernière valeur de chaque grandeur dans chaque salle, avec son niveau et sa couleur
        $this->execute(<<<'SQL'
            CREATE SQL SECURITY INVOKER VIEW v_latest_measurements AS
            SELECT r.code AS room,
                   z.code AS zone,
                   m.type,
                   mt.label,
                   m.value,
                   m.unit,
                   mt.decimals,
                   m.measured_at,
                   TIMESTAMPDIFF(SECOND, m.measured_at, UTC_TIMESTAMP()) AS age_s,
                   t.label AS level,
                   t.color,
                   t.is_alert
            FROM (
                SELECT room_id, type, MAX(measured_at) AS last_at
                FROM measurement
                GROUP BY room_id, type
            ) last_m
            JOIN measurement m ON m.room_id = last_m.room_id
                              AND m.type = last_m.type
                              AND m.measured_at = last_m.last_at
            JOIN room r ON r.id = m.room_id
            JOIN zone z ON z.id = r.zone_id
            LEFT JOIN measure_type mt ON mt.code = m.type
            LEFT JOIN threshold t ON t.measure_type_id = mt.id
                                 AND (t.min_value IS NULL OR m.value >= t.min_value)
                                 AND (t.max_value IS NULL OR m.value < t.max_value)
            SQL);

        // 2. Contenus à afficher maintenant (annonces, événements…), une ligne par zone ciblée
        $this->execute(<<<'SQL'
            CREATE SQL SECURITY INVOKER VIEW v_active_contents AS
            SELECT z.code AS zone,
                   c.id,
                   c.type,
                   c.category,
                   c.title,
                   c.body,
                   c.media_url,
                   c.duration_s,
                   c.priority,
                   c.start_at,
                   c.end_at,
                   c.event_at
            FROM content c
            JOIN content_zone cz ON cz.content_id = c.id
            JOIN zone z ON z.id = cz.zone_id
            WHERE c.moderation_status = 'valide'
              AND (c.start_at IS NULL OR c.start_at <= UTC_TIMESTAMP())
              AND (c.end_at IS NULL OR c.end_at > UTC_TIMESTAMP())
            SQL);

        // 3. Événements validés d'aujourd'hui et à venir, dans leur période d'affichage,
        //    avec le nombre de jours restants
        $this->execute(<<<'SQL'
            CREATE SQL SECURITY INVOKER VIEW v_upcoming_events AS
            SELECT z.code AS zone,
                   c.id,
                   c.category,
                   c.title,
                   c.body,
                   c.event_at,
                   DATEDIFF(c.event_at, UTC_DATE()) AS days_until
            FROM content c
            JOIN content_zone cz ON cz.content_id = c.id
            JOIN zone z ON z.id = cz.zone_id
            WHERE c.type = 'event'
              AND c.moderation_status = 'valide'
              AND c.event_at >= UTC_DATE()
              AND (c.start_at IS NULL OR c.start_at <= UTC_TIMESTAMP())
              AND (c.end_at IS NULL OR c.end_at > UTC_TIMESTAMP())
            SQL);

        // 4. Offres encore valables
        $this->execute(<<<'SQL'
            CREATE SQL SECURITY INVOKER VIEW v_active_job_offers AS
            SELECT id, type, job_title, company, location, duration, contact, created_at, expires_on
            FROM job_offer
            WHERE is_active = 1
              AND (expires_on IS NULL OR expires_on >= UTC_DATE())
            SQL);

        // 5. Cours du jour, toutes salles (jour calculé en UTC : décalé entre minuit et 1 h en hiver)
        $this->execute(<<<'SQL'
            CREATE SQL SECURITY INVOKER VIEW v_today_courses AS
            SELECT r.code AS room,
                   c.class_name,
                   c.subject,
                   c.teacher,
                   c.start_time,
                   c.end_time
            FROM course c
            JOIN room r ON r.id = c.room_id
            WHERE c.weekday = WEEKDAY(UTC_DATE()) + 1
            SQL);
    }

    public function down(): void
    {
        $this->execute('DROP VIEW IF EXISTS v_today_courses, v_active_job_offers, v_upcoming_events, v_active_contents, v_latest_measurements');
    }
}

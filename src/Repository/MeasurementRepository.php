<?php

declare(strict_types=1);

namespace App\Repository;

use PDO;

/**
 * Les salles sont désignées par leur `code` (room_code), pas par leur id.
 * Les mesures elles-mêmes gardent leur id.
 */
class MeasurementRepository
{
    private PDO $db;

    public function __construct(PDO $db)
    {
        $this->db = $db;
    }

    public function findById(int $id): ?array
    {
        $sth = $this->db->prepare(
            "SELECT m.id, r.code AS room_code, m.type, m.value, m.unit, m.measured_at
             FROM `measurement` m
             JOIN `room` r ON r.id = m.room_id
             WHERE m.id = :id"
        );
        $sth->execute(['id' => $id]);
        return $sth->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    /** Dernières mesures d'une salle (toutes grandeurs confondues) */
    public function findRecentByRoom(string $roomCode, int $limit = 100): array
    {
        $sth = $this->db->prepare(
            "SELECT m.measured_at, m.type, m.value, m.unit
             FROM `measurement` m
             JOIN `room` r ON r.id = m.room_id
             WHERE r.code = :room_code
             ORDER BY m.measured_at DESC
             LIMIT :limit"
        );
        $sth->bindValue('room_code', $roomCode, PDO::PARAM_STR);
        $sth->bindValue('limit', $limit, PDO::PARAM_INT);
        $sth->execute();
        return $sth->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * GET /measurements?room=<code>&type=&from=&to=
     * $from et $to au format 'AAAA-MM-JJ HH:MM:SS', en UTC.
     * Sans période : renvoie les 100 dernières mesures.
     * L'index unique (room_id, type, measured_at) est utilisé quand $type est fourni.
     */
    public function search(string $roomCode, ?string $type = null, ?string $from = null, ?string $to = null): array
    {
        $sql = "SELECT m.measured_at, m.type, m.value, m.unit
                FROM `measurement` m
                JOIN `room` r ON r.id = m.room_id
                WHERE r.code = :room_code";
        $params = ['room_code' => $roomCode];

        if ($type !== null && $type !== '') {
            $sql .= " AND m.type = :type";
            $params['type'] = $type;
        }

        if ($from !== null && $from !== '' && $to !== null && $to !== '') {
            $sql .= " AND m.measured_at BETWEEN :from AND :to ORDER BY m.measured_at, m.type";
            $params['from'] = $from;
            $params['to'] = $to;
        } else {
            $sql .= " ORDER BY m.measured_at DESC LIMIT 100";
        }

        $sth = $this->db->prepare($sql);
        $sth->execute($params);
        return $sth->fetchAll(PDO::FETCH_ASSOC);
    }

    /** Dernière valeur de chaque grandeur dans une salle (ex. PM2.5 du couloir BTS) */
    public function findLatestByRoom(string $roomCode): array
    {
        // La salle est résolue une seule fois (CTE) : un seul paramètre à passer
        $sth = $this->db->prepare(
            "WITH target AS (
                 SELECT id FROM room WHERE code = :room_code
             )
             SELECT m.type, m.value, m.unit, m.measured_at
             FROM measurement m
             JOIN target t ON t.id = m.room_id
             JOIN (
                 SELECT mm.type, MAX(mm.measured_at) AS last_at
                 FROM measurement mm
                 JOIN target t2 ON t2.id = mm.room_id
                 GROUP BY mm.type
             ) last_m ON last_m.type = m.type AND last_m.last_at = m.measured_at"
        );
        $sth->execute(['room_code' => $roomCode]);
        return $sth->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * $measuredAt (UTC) facultatif : par défaut, l'instant présent en UTC.
     * Renvoie l'id de la mesure créée, ou null si la salle n'existe pas.
     */
    public function create(string $roomCode, string $type, float $value, string $unit, ?string $measuredAt = null): ?int
    {
        $sth = $this->db->prepare(
            "INSERT INTO `measurement` (room_id, type, value, unit, measured_at)
             SELECT r.id, :type, :value, :unit, COALESCE(:measured_at, UTC_TIMESTAMP())
             FROM `room` r
             WHERE r.code = :room_code"
        );
        $sth->execute([
            'room_code'   => $roomCode,
            'type'        => $type,
            'value'       => $value,
            'unit'        => $unit,
            'measured_at' => $measuredAt,
        ]);
        return $sth->rowCount() > 0 ? (int) $this->db->lastInsertId() : null;
    }

    public function delete(int $id): bool
    {
        $sth = $this->db->prepare("DELETE FROM `measurement` WHERE id = :id");
        $sth->execute(['id' => $id]);
        return $sth->rowCount() > 0;
    }
}

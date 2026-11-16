<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Measurement;
use PDO;

/**
 * Mesures des capteurs.
 * Les salles sont désignées par leur CODE (b204), comme dans les topics MQTT.
 * Toutes les dates sont en UTC : la connexion PDO doit exécuter SET time_zone = '+00:00'.
 */
class MeasurementRepository
{
    public function __construct(private PDO $db)
    {
    }

    public function findById(int $id): ?Measurement
    {
        $sth = $this->db->prepare("SELECT * FROM `measurement` WHERE id = :id");
        $sth->execute(['id' => $id]);
        $row = $sth->fetch(PDO::FETCH_ASSOC);
        return $row ? Measurement::fromArray($row) : null;
    }

    /**
     * Dernières mesures d'une salle (toutes grandeurs).
     * Utilise l'index (room_id, measured_at) : pas de tri de toute la table.
     *
     * @return Measurement[]
     */
    public function findRecentByRoom(string $roomCode, int $limit = 100): array
    {
        $sth = $this->db->prepare(
            "SELECT m.measured_at, m.type, m.value, m.unit
             FROM `measurement` m
             WHERE m.room_id = (SELECT id FROM room WHERE code = :room)
             ORDER BY m.measured_at DESC
             LIMIT :limit"
        );
        $sth->bindValue('room', $roomCode);
        $sth->bindValue('limit', $limit, PDO::PARAM_INT);
        $sth->execute();
        return array_map(fn(array $r) => Measurement::fromArray($r), $sth->fetchAll(PDO::FETCH_ASSOC));
    }

    /**
     * GET /measurements?room=&type=&from=&to=
     * $from et $to au format 'AAAA-MM-JJ HH:MM:SS', en UTC.
     * Sans période : renvoie les 100 dernières mesures.
     * Avec $type : index unique (room_id, type, measured_at). Sans $type : index (room_id, measured_at).
     *
     * @return Measurement[]
     */
    public function search(string $roomCode, ?string $type = null, ?string $from = null, ?string $to = null): array
    {
        $sql = "SELECT m.measured_at, m.type, m.value, m.unit
                FROM `measurement` m
                WHERE m.room_id = (SELECT id FROM room WHERE code = :room)";
        $params = ['room' => $roomCode];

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
        return array_map(fn(array $r) => Measurement::fromArray($r), $sth->fetchAll(PDO::FETCH_ASSOC));
    }

    /**
     * Dernière valeur de chaque grandeur dans une salle, sur la dernière heure.
     * La fenêtre d'une heure garde la requête rapide quel que soit le volume,
     * et évite d'afficher la valeur d'un capteur muet depuis longtemps.
     *
     * @return Measurement[]
     */
    public function findLatestByRoom(string $roomCode): array
    {
        $sth = $this->db->prepare(
            "SELECT m.type, m.value, m.unit, m.measured_at
             FROM measurement m
             JOIN (
                 SELECT type, MAX(measured_at) AS last_at
                 FROM measurement
                 WHERE room_id = (SELECT id FROM room WHERE code = :room_sub)
                   AND measured_at >= UTC_TIMESTAMP() - INTERVAL 1 HOUR
                 GROUP BY type
             ) last_m ON last_m.type = m.type AND last_m.last_at = m.measured_at
             WHERE m.room_id = (SELECT id FROM room WHERE code = :room)"
        );
        // Un même nom de paramètre ne peut pas être réutilisé : on en passe deux
        $sth->execute(['room_sub' => $roomCode, 'room' => $roomCode]);
        return array_map(fn(array $r) => Measurement::fromArray($r), $sth->fetchAll(PDO::FETCH_ASSOC));
    }

    /**
     * Enregistre une mesure reçue sur sensors/{salle}/{type}.
     * INSERT IGNORE : un message MQTT reçu deux fois (QoS 1) est ignoré grâce à l'index unique.
     * $measuredAt (UTC) facultatif : par défaut, l'instant présent en UTC.
     *
     * @return bool true si la mesure a été ajoutée, false si doublon ou salle inconnue
     */
    public function create(string $roomCode, string $type, float $value, string $unit, ?string $measuredAt = null): bool
    {
        $sth = $this->db->prepare(
            "INSERT IGNORE INTO `measurement` (room_id, type, value, unit, measured_at)
             SELECT id, :type, :value, :unit, COALESCE(:measured_at, UTC_TIMESTAMP())
             FROM room
             WHERE code = :room"
        );
        $sth->execute([
            'room'        => $roomCode,
            'type'        => $type,
            'value'       => $value,
            'unit'        => $unit,
            'measured_at' => $measuredAt,
        ]);
        return $sth->rowCount() === 1;
    }

    public function delete(int $id): bool
    {
        $sth = $this->db->prepare("DELETE FROM `measurement` WHERE id = :id");
        $sth->execute(['id' => $id]);
        return $sth->rowCount() > 0;
    }
}

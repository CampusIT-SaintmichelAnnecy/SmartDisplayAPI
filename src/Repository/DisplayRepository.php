<?php

declare(strict_types=1);

namespace App\Repository;

use PDO;

/**
 * Les écrans, salles et zones sont désignés par leur `code`, pas par leur id.
 */
class DisplayRepository
{
    /**
     * is_online = 1 si le dernier heartbeat date de moins de 90 s
     * (heartbeat toutes les 30 s → 3 manqués = hors ligne).
     */
    private const SELECT = "SELECT d.code, d.name, d.ip_address, d.version, d.last_heartbeat_at,
                                   (d.last_heartbeat_at >= UTC_TIMESTAMP() - INTERVAL 90 SECOND) AS is_online,
                                   r.code AS room_code, r.name AS room_name,
                                   z.code AS zone_code, z.name AS zone_name
                            FROM display d
                            JOIN room r ON r.id = d.room_id
                            JOIN zone z ON z.id = r.zone_id";

    public function __construct(private PDO $db)
    {
    }

    public function findAll(): array
    {
        return $this->db->query(self::SELECT . " ORDER BY z.name, r.name, d.name")->fetchAll(PDO::FETCH_ASSOC);
    }

    public function findByCode(string $code): ?array
    {
        $sth = $this->db->prepare(self::SELECT . " WHERE d.code = :code");
        $sth->execute(['code' => $code]);
        return $sth->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    /** Écrans d'une salle, à partir du code de la salle */
    public function findByRoom(string $roomCode): array
    {
        $sth = $this->db->prepare(self::SELECT . " WHERE r.code = :room_code ORDER BY d.name");
        $sth->execute(['room_code' => $roomCode]);
        return $sth->fetchAll(PDO::FETCH_ASSOC);
    }

    /** false si la salle n'existe pas (aucune ligne insérée) */
    public function create(string $code, string $name, string $ipAddress, string $roomCode, ?string $version = null): bool
    {
        $sth = $this->db->prepare(
            "INSERT INTO `display` (code, name, ip_address, version, room_id)
             SELECT :code, :name, :ip_address, :version, r.id
             FROM `room` r
             WHERE r.code = :room_code"
        );
        $sth->execute([
            'code'       => $code,
            'name'       => $name,
            'ip_address' => $ipAddress,
            'version'    => $version,
            'room_code'  => $roomCode,
        ]);
        return $sth->rowCount() > 0;
    }

    /** Enregistre un heartbeat (date en UTC). false si l'écran n'existe pas. */
    public function heartbeat(string $code): bool
    {
        $sth = $this->db->prepare("UPDATE `display` SET last_heartbeat_at = UTC_TIMESTAMP() WHERE code = :code");
        $sth->execute(['code' => $code]);
        return $sth->rowCount() > 0;
    }

    public function delete(string $code): bool
    {
        $sth = $this->db->prepare("DELETE FROM `display` WHERE code = :code");
        $sth->execute(['code' => $code]);
        return $sth->rowCount() > 0;
    }
}

<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Display;
use PDO;

/**
 * Écrans. Désignés par leur CODE (self, hall), comme dans le topic displays/{id}/status.
 * Toutes les dates sont en UTC : la connexion PDO doit exécuter SET time_zone = '+00:00'.
 */
class DisplayRepository
{
    /**
     * is_online = 1 si le dernier heartbeat date de moins de 90 s
     * (heartbeat toutes les 30 s → 3 manqués = hors ligne).
     * status, cpu, cpu_temp, uptime_s, page : dernier état reçu par MQTT.
     */
    private const SELECT = "SELECT d.id, d.code, d.name, d.ip_address, d.version, d.last_heartbeat_at,
                                   d.status, d.cpu, d.cpu_temp, d.uptime_s, d.page,
                                   (d.last_heartbeat_at >= UTC_TIMESTAMP() - INTERVAL 90 SECOND) AS is_online,
                                   r.id AS room_id, r.code AS room_code, r.name AS room_name,
                                   z.code AS zone_code, z.name AS zone_name
                            FROM display d
                            JOIN room r ON r.id = d.room_id
                            JOIN zone z ON z.id = r.zone_id";

    public function __construct(private PDO $db)
    {
    }

    /** @return Display[] */
    public function findAll(): array
    {
        $rows = $this->db->query(self::SELECT . " ORDER BY z.code, r.code, d.code")->fetchAll(PDO::FETCH_ASSOC);
        return array_map(fn(array $r) => Display::fromArray($r), $rows);
    }

    public function findById(int $id): ?Display
    {
        $sth = $this->db->prepare(self::SELECT . " WHERE d.id = :id");
        $sth->execute(['id' => $id]);
        $row = $sth->fetch(PDO::FETCH_ASSOC);
        return $row ? Display::fromArray($row) : null;
    }

    /** GET /displays/{id} : {id} est le code de l'écran (ex. self) */
    public function findByCode(string $code): ?Display
    {
        $sth = $this->db->prepare(self::SELECT . " WHERE d.code = :code");
        $sth->execute(['code' => $code]);
        $row = $sth->fetch(PDO::FETCH_ASSOC);
        return $row ? Display::fromArray($row) : null;
    }

    /** @return Display[] */
    public function findByRoom(string $roomCode): array
    {
        $sth = $this->db->prepare(self::SELECT . " WHERE r.code = :room ORDER BY d.code");
        $sth->execute(['room' => $roomCode]);
        return array_map(fn(array $r) => Display::fromArray($r), $sth->fetchAll(PDO::FETCH_ASSOC));
    }

    /** $code : minuscules, chiffres et tirets (contrainte CHECK en base) */
    public function create(string $code, string $name, string $ipAddress, int $roomId, ?string $version = null): int
    {
        $sth = $this->db->prepare(
            "INSERT INTO `display` (code, name, ip_address, version, room_id)
             VALUES (:code, :name, :ip_address, :version, :room_id)"
        );
        $sth->execute([
            'code'       => $code,
            'name'       => $name,
            'ip_address' => $ipAddress,
            'version'    => $version,
            'room_id'    => $roomId,
        ]);
        return (int) $this->db->lastInsertId();
    }

    /**
     * Dernier état reçu sur displays/{id}/status (pas d'historique).
     * $ts (UTC, 'AAAA-MM-JJ HH:MM:SS') facultatif : par défaut, l'instant présent.
     *
     * @return bool false si aucun écran n'a ce code
     */
    public function updateStatus(
        string $code,
        string $status,
        ?string $version = null,
        ?float $cpu = null,
        ?float $cpuTemp = null,
        ?int $uptimeS = null,
        ?string $page = null,
        ?string $ts = null
    ): bool {
        $sth = $this->db->prepare(
            "UPDATE `display`
             SET status = :status, version = COALESCE(:version, version),
                 cpu = :cpu, cpu_temp = :cpu_temp, uptime_s = :uptime_s, page = :page,
                 last_heartbeat_at = COALESCE(:ts, UTC_TIMESTAMP())
             WHERE code = :code"
        );
        $sth->execute([
            'code'     => $code,
            'status'   => $status,
            'version'  => $version,
            'cpu'      => $cpu,
            'cpu_temp' => $cpuTemp,
            'uptime_s' => $uptimeS,
            'page'     => $page,
            'ts'       => $ts,
        ]);
        return $sth->rowCount() > 0;
    }

    /** Last Will {"v":1,"status":"offline"} : seul le statut change */
    public function setOffline(string $code): void
    {
        $sth = $this->db->prepare("UPDATE `display` SET status = 'offline' WHERE code = :code");
        $sth->execute(['code' => $code]);
    }

    public function delete(int $id): bool
    {
        $sth = $this->db->prepare("DELETE FROM `display` WHERE id = :id");
        $sth->execute(['id' => $id]);
        return $sth->rowCount() > 0;
    }
}

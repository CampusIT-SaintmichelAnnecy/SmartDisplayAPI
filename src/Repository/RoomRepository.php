<?php

declare(strict_types=1);

namespace App\Repository;

use PDO;

/**
 * Les salles et les zones sont désignées par leur `code`, pas par leur id.
 */
class RoomRepository
{
    private const SELECT = "SELECT r.code, r.name, z.code AS zone_code
                            FROM `room` r
                            JOIN `zone` z ON z.id = r.zone_id";
    private PDO $db;

    public function __construct(PDO $db)
    {
        $this->db = $db;
    }

    public function findAll(): array
    {
        return $this->db->query(self::SELECT . " ORDER BY r.name")->fetchAll(PDO::FETCH_ASSOC);
    }

    public function findByCode(string $code): ?array
    {
        $sth = $this->db->prepare(self::SELECT . " WHERE r.code = :code");
        $sth->execute(['code' => $code]);
        return $sth->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    /** Salles d'une zone, à partir du code de la zone */
    public function findByZone(string $zoneCode): array
    {
        $sth = $this->db->prepare(self::SELECT . " WHERE z.code = :zone_code ORDER BY r.name");
        $sth->execute(['zone_code' => $zoneCode]);
        return $sth->fetchAll(PDO::FETCH_ASSOC);
    }

    /** false si la zone n'existe pas (aucune ligne insérée) */
    public function create(string $code, string $name, string $zoneCode): bool
    {
        $sth = $this->db->prepare(
            "INSERT INTO `room` (code, name, zone_id)
             SELECT :code, :name, z.id
             FROM `zone` z
             WHERE z.code = :zone_code"
        );
        $sth->execute(['code' => $code, 'name' => $name, 'zone_code' => $zoneCode]);
        return $sth->rowCount() > 0;
    }

    public function delete(string $code): bool
    {
        $sth = $this->db->prepare("DELETE FROM `room` WHERE code = :code");
        $sth->execute(['code' => $code]);
        return $sth->rowCount() > 0;
    }
}

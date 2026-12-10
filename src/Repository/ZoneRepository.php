<?php

declare(strict_types=1);

namespace App\Repository;

use PDO;

/**
 * Les zones sont désignées par leur `code`, pas par leur id.
 */
class ZoneRepository
{
    private PDO $db;

    public function __construct(PDO $db)
    {
        $this->db = $db;
    }

    public function findAll(): array
    {
        return $this->db->query("SELECT code, name FROM `zone` ORDER BY name")->fetchAll(PDO::FETCH_ASSOC);
    }

    public function findByCode(string $code): ?array
    {
        $sth = $this->db->prepare("SELECT code, name FROM `zone` WHERE code = :code");
        $sth->execute(['code' => $code]);
        return $sth->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    public function create(string $code, string $name): void
    {
        $sth = $this->db->prepare("INSERT INTO `zone` (code, name) VALUES (:code, :name)");
        $sth->execute(['code' => $code, 'name' => $name]);
    }

    public function delete(string $code): bool
    {
        $sth = $this->db->prepare("DELETE FROM `zone` WHERE code = :code");
        $sth->execute(['code' => $code]);
        return $sth->rowCount() > 0;
    }
}

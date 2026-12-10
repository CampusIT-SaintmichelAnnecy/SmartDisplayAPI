<?php

declare(strict_types=1);

namespace App\Repository;

use PDO;

class RoleRepository
{
    public function __construct(private PDO $db)
    {
    }

    public function findAll(): array
    {
        return $this->db->query("SELECT id, name FROM `role` ORDER BY id")->fetchAll(PDO::FETCH_ASSOC);
    }

    public function findById(int $id): ?array
    {
        $sth = $this->db->prepare("SELECT id, name FROM `role` WHERE id = :id");
        $sth->execute(['id' => $id]);
        return $sth->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    public function create(string $name): int
    {
        $sth = $this->db->prepare("INSERT INTO `role` (name) VALUES (:name)");
        $sth->execute(['name' => $name]);
        return (int) $this->db->lastInsertId();
    }

    public function delete(int $id): bool
    {
        $sth = $this->db->prepare("DELETE FROM `role` WHERE id = :id");
        $sth->execute(['id' => $id]);
        return $sth->rowCount() > 0;
    }
}

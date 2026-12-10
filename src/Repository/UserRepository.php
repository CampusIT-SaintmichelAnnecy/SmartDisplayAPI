<?php

declare(strict_types=1);

namespace App\Repository;

use PDO;

class UserRepository
{
    public function __construct(private PDO $db)
    {
    }

    /**
     * Pour POST /auth/login : renvoie aussi password_hash.
     * Vérifier le mot de passe en PHP avec password_verify(), refuser si is_active = 0.
     */
    public function findByEmail(string $email): ?array
    {
        $sth = $this->db->prepare(
            "SELECT u.id, u.email, u.password_hash, u.is_active, r.name AS role
             FROM `user` u
             JOIN role r ON r.id = u.role_id
             WHERE u.email = :email"
        );
        $sth->execute(['email' => $email]);
        return $sth->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    /** Sans password_hash : sûr à renvoyer par l'API */
    public function findAll(): array
    {
        return $this->db->query(
            "SELECT u.id, u.email, u.is_active, u.role_id, r.name AS role
             FROM `user` u
             JOIN role r ON r.id = u.role_id
             ORDER BY u.email"
        )->fetchAll(PDO::FETCH_ASSOC);
    }

    public function findById(int $id): ?array
    {
        $sth = $this->db->prepare(
            "SELECT u.id, u.email, u.is_active, u.role_id, r.name AS role
             FROM `user` u
             JOIN role r ON r.id = u.role_id
             WHERE u.id = :id"
        );
        $sth->execute(['id' => $id]);
        return $sth->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    /** Le hachage est fait ici : on reçoit le mot de passe en clair */
    public function create(string $email, string $plainPassword, int $roleId): int
    {
        $sth = $this->db->prepare(
            "INSERT INTO `user` (email, password_hash, role_id) VALUES (:email, :hash, :role_id)"
        );
        $sth->execute([
            'email'   => $email,
            'hash'    => password_hash($plainPassword, PASSWORD_DEFAULT),
            'role_id' => $roleId,
        ]);
        return (int) $this->db->lastInsertId();
    }

    public function delete(int $id): bool
    {
        $sth = $this->db->prepare("DELETE FROM `user` WHERE id = :id");
        $sth->execute(['id' => $id]);
        return $sth->rowCount() > 0;
    }
}

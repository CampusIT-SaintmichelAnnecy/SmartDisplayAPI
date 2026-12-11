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
     * Pour POST /auth/login :
     * Renvoie également password_hash pour vérifier le mot de passe.
     */
    public function findByEmail(string $email): ?array
    {
        $sth = $this->db->prepare(
            "SELECT u.id, u.name, u.email, u.password_hash,
                    u.is_active, r.name AS role
             FROM `user` u
             JOIN role r ON r.id = u.role_id
             WHERE u.email = :email"
        );

        $sth->execute(['email' => $email]);

        return $sth->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    /**
     * Liste les utilisateurs sans exposer password_hash.
     */
    public function findAll(): array
    {
        return $this->db->query(
            "SELECT u.id, u.name, u.email, u.is_active,
                    u.role_id, r.name AS role
             FROM `user` u
             JOIN role r ON r.id = u.role_id
             ORDER BY u.email"
        )->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Récupère un utilisateur par son identifiant.
     */
    public function findById(int $id): ?array
    {
        $sth = $this->db->prepare(
            "SELECT u.id, u.name, u.email, u.is_active,
                    u.role_id, r.name AS role
             FROM `user` u
             JOIN role r ON r.id = u.role_id
             WHERE u.id = :id"
        );

        $sth->execute(['id' => $id]);

        return $sth->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    /**
     * Crée un utilisateur avec son nom et un mot de passe haché.
     */
    public function create(
        string $name,
        string $email,
        string $plainPassword,
        int $roleId
    ): int {
        $sth = $this->db->prepare(
            "INSERT INTO `user` (name, email, password_hash, role_id)
             VALUES (:name, :email, :hash, :role_id)"
        );

        $sth->execute([
            'name'    => $name,
            'email'   => $email,
            'hash'    => password_hash($plainPassword, PASSWORD_DEFAULT),
            'role_id' => $roleId,
        ]);

        return (int) $this->db->lastInsertId();
    }

    /**
     * Supprime un utilisateur.
     */
    public function delete(int $id): bool
    {
        $sth = $this->db->prepare(
            "DELETE FROM `user` WHERE id = :id"
        );

        $sth->execute(['id' => $id]);

        return $sth->rowCount() > 0;
    }
}

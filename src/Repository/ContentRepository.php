<?php

declare(strict_types=1);

namespace App\Repository;

use PDO;

class ContentRepository
{
    public const MODERATION_STATUSES = ['en_attente', 'valide', 'refuse'];
    private PDO $db;

    public function __construct(PDO $db)
    {
        $this->db = $db;
    }

    public function findAll(): array
    {
        return $this->db->query("SELECT * FROM `content` ORDER BY id DESC")->fetchAll(PDO::FETCH_ASSOC);
    }

    public function findById(int $id): ?array
    {
        $sth = $this->db->prepare("SELECT * FROM `content` WHERE id = :id");
        $sth->execute(['id' => $id]);
        return $sth->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    public function findByAuthor(int $authorId): array
    {
        $sth = $this->db->prepare("SELECT * FROM `content` WHERE author_id = :author_id ORDER BY id DESC");
        $sth->execute(['author_id' => $authorId]);
        return $sth->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * moderation_status vaut 'en_attente' par défaut : on ne le passe pas.
     * $authorId doit venir du JWT, pas du corps de la requête.
     * $mediaUrl : URL du média (colonne media_url, ex-file_path).
     */
    public function create(int $authorId, string $type, string $title, ?string $body = null, ?string $mediaUrl = null): int
    {
        $sth = $this->db->prepare(
            "INSERT INTO `content` (author_id, type, title, body, media_url)
             VALUES (:author_id, :type, :title, :body, :media_url)"
        );
        $sth->execute([
            'author_id' => $authorId,
            'type'      => $type,
            'title'     => $title,
            'body'      => $body,
            'media_url' => $mediaUrl,
        ]);
        return (int) $this->db->lastInsertId();
    }

    /** Renvoie false si le contenu n'existe pas ou si le statut est invalide */
    public function updateModerationStatus(int $id, string $status): bool
    {
        if (!in_array($status, self::MODERATION_STATUSES, true)) {
            return false;
        }
        $sth = $this->db->prepare("UPDATE `content` SET moderation_status = :status WHERE id = :id");
        $sth->execute(['status' => $status, 'id' => $id]);
        // rowCount() vaut 0 si le statut est déjà identique : on vérifie l'existence
        return $this->findById($id) !== null;
    }

    public function delete(int $id): bool
    {
        $sth = $this->db->prepare("DELETE FROM `content` WHERE id = :id");
        $sth->execute(['id' => $id]);
        return $sth->rowCount() > 0;
    }
}

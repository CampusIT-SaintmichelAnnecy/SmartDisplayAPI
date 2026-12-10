<?php

declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

/**
 * Noms de rôles du contrat du prof : admin, editor, reader, device.
 * Renomme les rôles déjà présents. Sur une base vide, ne fait rien
 * (le RoleSeeder insère directement les noms anglais).
 */
final class RenameRolesToEnglish extends AbstractMigration
{
    public function up(): void
    {
        $this->execute("UPDATE role SET name = 'editor' WHERE name = 'editeur'");
        $this->execute("UPDATE role SET name = 'reader' WHERE name = 'lecteur'");
    }

    public function down(): void
    {
        $this->execute("UPDATE role SET name = 'editeur' WHERE name = 'editor'");
        $this->execute("UPDATE role SET name = 'lecteur' WHERE name = 'reader'");
    }
}

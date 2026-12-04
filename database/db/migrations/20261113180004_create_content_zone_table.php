<?php

declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

/**
 * Un contenu peut cibler plusieurs zones (POST /contents : "zones": ["hall","batiment-b"]).
 * Table de liaison : une ligne par couple (contenu, zone).
 * Supprimer un contenu supprime ses liaisons (CASCADE) ; une zone encore ciblée ne peut pas être supprimée.
 */
final class CreateContentZoneTable extends AbstractMigration
{
    public function change(): void
    {
        $this->table('content_zone', ['id' => false, 'primary_key' => ['content_id', 'zone_id']])
            ->addColumn('content_id', 'integer', ['signed' => false, 'null' => false])
            ->addColumn('zone_id', 'integer', ['signed' => false, 'null' => false])
            ->addIndex('zone_id', ['name' => 'idx_content_zone_zone'])
            ->addForeignKey('content_id', 'content', 'id', [
                'delete' => 'CASCADE',
                'update' => 'CASCADE',
                'constraint' => 'fk_content_zone_content',
            ])
            ->addForeignKey('zone_id', 'zone', 'id', [
                'delete' => 'RESTRICT',
                'update' => 'CASCADE',
                'constraint' => 'fk_content_zone_zone',
            ])
            ->create();
    }
}

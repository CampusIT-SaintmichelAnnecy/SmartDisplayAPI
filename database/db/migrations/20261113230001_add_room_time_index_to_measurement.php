<?php

declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

/**
 * Index (room_id, measured_at) pour les requêtes « dernières mesures d'une salle » sans type.
 * L'index unique (room_id, type, measured_at) ne peut pas trier par date toutes grandeurs
 * confondues : MySQL triait toute la salle (45 ms pour 60 000 lignes, et ça grandit avec le volume).
 * Avec cet index : environ 1 ms, sans tri.
 */
final class AddRoomTimeIndexToMeasurement extends AbstractMigration
{
    public function change(): void
    {
        $this->table('measurement')
            ->addIndex(['room_id', 'measured_at'], ['name' => 'idx_measurement_room_time'])
            ->update();
    }
}

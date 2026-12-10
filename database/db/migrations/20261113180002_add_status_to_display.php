<?php

declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

/**
 * Dernier état reçu sur displays/{id}/status (contrat MQTT v1).
 * Pas d'historique : seule la dernière valeur est gardée (décision du 13/11).
 * Le Last Will "offline" ne contient que le statut : les autres colonnes peuvent rester vides.
 */
final class AddStatusToDisplay extends AbstractMigration
{
    public function change(): void
    {
        $this->table('display')
            ->addColumn('status', 'string', ['limit' => 10, 'null' => true, 'after' => 'last_heartbeat_at'])
            ->addColumn('cpu', 'decimal', ['precision' => 5, 'scale' => 2, 'null' => true, 'after' => 'status'])
            ->addColumn('cpu_temp', 'decimal', ['precision' => 5, 'scale' => 2, 'null' => true, 'after' => 'cpu'])
            ->addColumn('uptime_s', 'integer', ['signed' => false, 'null' => true, 'after' => 'cpu_temp'])
            ->addColumn('page', 'string', ['limit' => 50, 'null' => true, 'after' => 'uptime_s'])
            ->update();
    }
}

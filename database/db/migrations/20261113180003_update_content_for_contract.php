<?php

declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

/**
 * Contenus alignés sur le contrat du prof :
 * - file_path devient media_url (adresse du média) ;
 * - période de diffusion (start_at, end_at, en UTC), durée d'affichage et priorité.
 * Types attendus (validés par l'API) : announcement, event, image, video, flyer, url.
 */
final class UpdateContentForContract extends AbstractMigration
{
    public function change(): void
    {
        $this->table('content')
            ->renameColumn('file_path', 'media_url')
            ->update();

        $this->table('content')
            ->addColumn('start_at', 'datetime', ['null' => true, 'after' => 'media_url'])
            ->addColumn('end_at', 'datetime', ['null' => true, 'after' => 'start_at'])
            ->addColumn('duration_s', 'smallinteger', ['signed' => false, 'default' => 10, 'null' => false, 'after' => 'end_at'])
            ->addColumn('priority', 'tinyinteger', ['signed' => false, 'default' => 0, 'null' => false, 'after' => 'duration_s'])
            ->update();
    }
}

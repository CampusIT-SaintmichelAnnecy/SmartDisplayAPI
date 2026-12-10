<?php

declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

/**
 * Annonces et événements de l'écran, rangés dans content (types announcement et event) :
 * - category : Important, Projet, Vie scolaire, BDE, Administration (facultative) ;
 * - event_at : date et heure de l'événement, en UTC (types event seulement).
 *   À ne pas confondre avec start_at / end_at, qui sont la période d'AFFICHAGE.
 */
final class AddCategoryAndEventAtToContent extends AbstractMigration
{
    public function change(): void
    {
        $this->table('content')
            ->addColumn('category', 'string', ['limit' => 30, 'null' => true, 'after' => 'type'])
            ->addColumn('event_at', 'datetime', ['null' => true, 'after' => 'end_at'])
            ->update();
    }
}

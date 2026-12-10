<?php

declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

final class CreateRoomTable extends AbstractMigration
{
    /**
     * Change Method.
     *
     * Write your reversible migrations using this method.
     *
     * More information on writing migrations is available here:
     * https://book.cakephp.org/phinx/0/en/migrations.html#the-change-method
     *
     * Remember to call "create()" or "update()" and NOT "save()" when working
     * with the Table class.
     */
    public function change(): void
    {
        $this->table('room', ['signed' => false])
            ->addColumn('zone_id', 'integer', ['signed' => false, 'null' => false])
            ->addColumn('name', 'string', ['limit' => 100, 'null' => false])
            ->addIndex('name', ['unique' => true, 'name' => 'uq_room_name'])
            ->addForeignKey('zone_id', 'zone', 'id', [
                'delete' => 'RESTRICT',
                'update' => 'CASCADE',
                'constraint' => 'fk_room_zone',
            ])
            ->create();
    }
}

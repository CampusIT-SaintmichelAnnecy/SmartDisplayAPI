<?php

declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

final class CreateDisplayTable extends AbstractMigration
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
        $this->table('display', ['signed' => false])
            ->addColumn('room_id', 'integer', ['signed' => false, 'null' => false])
            ->addColumn('name', 'string', ['limit' => 100, 'null' => false])
            ->addColumn('ip_address', 'string', ['limit' => 45, 'null' => true])
            ->addColumn('version', 'string', ['limit' => 50, 'null' => true])
            ->addColumn('last_heartbeat_at', 'datetime', ['null' => true])
            ->addIndex('name', ['unique' => true, 'name' => 'uq_display_name'])
            ->addForeignKey('room_id', 'room', 'id', [
                'delete' => 'RESTRICT',
                'update' => 'CASCADE',
                'constraint' => 'fk_display_room',
            ])
            ->create();
    }
}

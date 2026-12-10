<?php

declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

final class CreateSensorTable extends AbstractMigration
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
	$this->table('sensor', ['signed' => false])
    ->addColumn('room_id', 'integer', ['signed' => false, 'null' => false])
    ->addColumn('model', 'string', ['limit' => 30, 'null' => false])
    ->addColumn('type', 'string', ['limit' => 20, 'null' => false])
    ->addColumn('unit', 'string', ['limit' => 10, 'null' => false])
    ->addColumn('bus', 'string', ['limit' => 10, 'null' => true])
    ->addColumn('address', 'string', ['limit' => 10, 'null' => true])
    ->addColumn('is_active', 'boolean', ['default' => true, 'null' => false])
    ->addColumn('created_at', 'timestamp', ['default' => 'CURRENT_TIMESTAMP', 'null' => false])
    ->addIndex(['room_id', 'model', 'type'], [
        'unique' => true,
        'name' => 'uq_sensor_room_model_type',
    ])
    ->addForeignKey('room_id', 'room', 'id', [
        'delete' => 'RESTRICT',
        'update' => 'CASCADE',
        'constraint' => 'fk_sensor_room',
    ])
    ->create();
    }
}

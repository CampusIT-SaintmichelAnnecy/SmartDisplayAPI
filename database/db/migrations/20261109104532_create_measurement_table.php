<?php

declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

final class CreateMeasurementTable extends AbstractMigration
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
	$this->table('measurement', ['signed' => false])
    ->addColumn('room_id', 'integer', ['signed' => false, 'null' => false])
    ->addColumn('type', 'string', ['limit' => 20, 'null' => false])
    ->addColumn('value', 'decimal', ['precision' => 10, 'scale' => 2, 'null' => false])
    ->addColumn('unit', 'string', ['limit' => 10, 'null' => false])
    ->addColumn('measured_at', 'datetime', ['null' => false])
    ->addColumn('received_at', 'timestamp', ['default' => 'CURRENT_TIMESTAMP', 'null' => false])
    ->addIndex(['room_id', 'type', 'measured_at'], [
        'unique' => true,
        'name' => 'uq_measurement_room_type_time',
    ])
    ->addForeignKey('room_id', 'room', 'id', [
        'delete' => 'RESTRICT',
        'update' => 'CASCADE',
        'constraint' => 'fk_measurement_room',
    ])
    ->create();
    }
}

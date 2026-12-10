<?php

declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

final class CreateContentTable extends AbstractMigration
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
	$this->table('content', ['signed' => false])
    ->addColumn('author_id', 'integer', ['signed' => false, 'null' => false])
    ->addColumn('type', 'string', ['limit' => 20, 'null' => false])
    ->addColumn('title', 'string', ['limit' => 150, 'null' => false])
    ->addColumn('body', 'text', ['null' => true])
    ->addColumn('file_path', 'string', ['limit' => 255, 'null' => true])
    ->addColumn('moderation_status', 'string', ['limit' => 20, 'default' => 'en_attente', 'null' => false])
    ->addColumn('created_at', 'timestamp', ['default' => 'CURRENT_TIMESTAMP', 'null' => false])
    ->addForeignKey('author_id', 'user', 'id', [
        'delete' => 'RESTRICT',
        'update' => 'CASCADE',
        'constraint' => 'fk_content_user',
    ])
    ->create();
    }
}

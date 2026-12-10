<?php

declare(strict_types=1);

use Phinx\Seed\AbstractSeed;

class RoleSeeder extends AbstractSeed
{
    /**
     * Les 4 rôles du contrat. INSERT IGNORE : relançable sans doublon
     * grâce à l'index unique uq_role_name.
     */
    public function run(): void
    {
        $this->execute("INSERT IGNORE INTO role (name) VALUES ('admin'), ('editor'), ('reader'), ('device')");
    }
}

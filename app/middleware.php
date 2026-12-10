<?php

declare(strict_types=1);

use Slim\App;

return function (App $app): void {
    // Aucun middleware global supplémentaire.
    // L'authentification JWT est appliquée directement aux routes protégées.
};
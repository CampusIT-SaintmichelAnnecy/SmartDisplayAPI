<?php

declare(strict_types=1);

use App\Application\Settings\Settings;
use App\Application\Settings\SettingsInterface;
use App\Support\Env;
use DI\ContainerBuilder;
use Monolog\Logger;

return function (ContainerBuilder $containerBuilder) {

    // Global Settings Object
    $containerBuilder->addDefinitions([
        SettingsInterface::class => function () {
            return new Settings([
                'displayErrorDetails' => Env::get('APP_DEBUG', '0') === '1', // details des erreurs seulement si APP_DEBUG=1 (jamais en prod)
                'logError'            => false,
                'logErrorDetails'     => false,

                // Configuration des logs
                'logger' => [
                    'name'  => 'slim-app',
                    'path'  => isset($_ENV['docker'])
                        ? 'php://stdout'
                        : __DIR__ . '/../logs/app.log',
                    'level' => Logger::DEBUG,
                ],

                // Configuration de la base de données
                'db' => [
                    'host'     => Env::get('DB_HOST', '127.0.0.1'),
                    'port'     => (int) Env::get('DB_PORT', '3306'),
                    'database' => Env::get('DB_NAME', 'smart_display'),
                    'username' => Env::get('DB_USER', 'root'),
                    'password' => Env::get('DB_PASSWORD', ''),
                    'charset'  => 'utf8mb4',

                    'flags' => [
                        PDO::ATTR_PERSISTENT         => false,
                        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                        PDO::ATTR_EMULATE_PREPARES   => true,
                        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                        PDO::MYSQL_ATTR_INIT_COMMAND => "SET time_zone = '+00:00'",
                    ],
                ],
            ]);
        }
    ]);
};

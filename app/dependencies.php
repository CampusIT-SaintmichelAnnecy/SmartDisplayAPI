<?php

declare(strict_types=1);

use App\Application\Settings\SettingsInterface;
use App\Repository\ContentRepository;
use App\Repository\DisplayRepository;
use App\Repository\MeasurementRepository;
use App\Repository\RoleRepository;
use App\Repository\RoomRepository;
use App\Repository\UserRepository;
use App\Repository\ZoneRepository;
use DI\ContainerBuilder;
use Monolog\Handler\StreamHandler;
use Monolog\Logger;
use Monolog\Processor\UidProcessor;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

return function (ContainerBuilder $containerBuilder) {
    $containerBuilder->addDefinitions([

        // Configuration du logger
        LoggerInterface::class => function (ContainerInterface $c) {
            $settings = $c->get(SettingsInterface::class);

            $loggerSettings = $settings->get('logger');
            $logger = new Logger($loggerSettings['name']);

            $processor = new UidProcessor();
            $logger->pushProcessor($processor);

            $handler = new StreamHandler(
                $loggerSettings['path'],
                $loggerSettings['level']
            );

            $logger->pushHandler($handler);

            return $logger;
        },

        // Connexion à la base de données MySQL
        PDO::class => function (ContainerInterface $c) {
            $settings = $c->get(SettingsInterface::class);
            $dbSettings = $settings->get('db');

            $host = $dbSettings['host'];
            $port = $dbSettings['port'];
            $dbname = $dbSettings['database'];
            $username = $dbSettings['username'];
            $password = $dbSettings['password'];
            $charset = $dbSettings['charset'];
            $flags = $dbSettings['flags'];

            $dsn = "mysql:host=$host;port=$port;dbname=$dbname;charset=$charset";

            return new PDO($dsn, $username, $password, $flags);
        },

        // Repositories Smart Display (PDO injecté automatiquement)
        RoleRepository::class        => \DI\autowire(),
        ZoneRepository::class        => \DI\autowire(),
        RoomRepository::class        => \DI\autowire(),
        UserRepository::class        => \DI\autowire(),
        ContentRepository::class     => \DI\autowire(),
        DisplayRepository::class     => \DI\autowire(),
        MeasurementRepository::class => \DI\autowire(),
    ]);
};

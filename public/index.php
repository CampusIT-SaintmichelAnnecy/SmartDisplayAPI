<?php

declare(strict_types=1);

use App\Application\Handlers\HttpErrorHandler;
use App\Application\Handlers\ShutdownHandler;
use App\Application\ResponseEmitter\ResponseEmitter;
use App\Application\Settings\SettingsInterface;
use App\Support\Env;
use DI\ContainerBuilder;
use Slim\Factory\AppFactory;
use Slim\Factory\ServerRequestCreatorFactory;

require __DIR__ . '/../vendor/autoload.php';

// Chargement des variables d'environnement
Env::load(__DIR__ . '/../.env');

// Création du conteneur PHP-DI
$containerBuilder = new ContainerBuilder();

// Compilation du conteneur en production si nécessaire
if (false) {
    $containerBuilder->enableCompilation(__DIR__ . '/../var/cache');
}

// Configuration des paramètres
$settings = require __DIR__ . '/../app/settings.php';
$settings($containerBuilder);

// Configuration des dépendances
$dependencies = require __DIR__ . '/../app/dependencies.php';
$dependencies($containerBuilder);

// Configuration des repositories
$repositories = require __DIR__ . '/../app/repositories.php';
$repositories($containerBuilder);

// Construction du conteneur
$container = $containerBuilder->build();

// Création de l'application Slim
AppFactory::setContainer($container);
$app = AppFactory::create();

$callableResolver = $app->getCallableResolver();

// Enregistrement des middlewares
$middleware = require __DIR__ . '/../app/middleware.php';
$middleware($app);

// Enregistrement des routes principales
$routes = require __DIR__ . '/../app/routes.php';
$routes($app);

// Enregistrement des routes JWT
$jwtRoutes = require __DIR__ . '/../src/routes/routesJWT.php';
$jwtRoutes($app);

/** @var SettingsInterface $settings */
$settings = $container->get(SettingsInterface::class);

$displayErrorDetails = $settings->get('displayErrorDetails');
$logError = $settings->get('logError');
$logErrorDetails = $settings->get('logErrorDetails');

// Création de la requête HTTP
$serverRequestCreator = ServerRequestCreatorFactory::create();
$request = $serverRequestCreator->createServerRequestFromGlobals();

// Création du gestionnaire d'erreurs
$responseFactory = $app->getResponseFactory();
$errorHandler = new HttpErrorHandler($callableResolver, $responseFactory);

// Gestionnaire d'arrêt
$shutdownHandler = new ShutdownHandler(
    $request,
    $errorHandler,
    $displayErrorDetails
);

register_shutdown_function($shutdownHandler);

// Middleware de routage
$app->addRoutingMiddleware();

// Middleware de lecture du corps des requêtes
$app->addBodyParsingMiddleware();

// Middleware de gestion des erreurs
$errorMiddleware = $app->addErrorMiddleware(
    $displayErrorDetails,
    $logError,
    $logErrorDetails
);

$errorMiddleware->setDefaultErrorHandler($errorHandler);

// Exécution de l'application
$response = $app->handle($request);

$responseEmitter = new ResponseEmitter();
$responseEmitter->emit($response);

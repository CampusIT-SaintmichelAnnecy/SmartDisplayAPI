#!/usr/bin/env php
<?php

/**
 * Worker MQTT → base de données.
 *
 * Lancer :   php bin/mqtt_worker.php
 * En continu : l'exécuter sous systemd ou supervisor (il s'arrête proprement sur SIGTERM / Ctrl+C).
 * Une seule instance à la fois (client_id fixe).
 *
 * Abonnements :
 *   sensors/#                  → table measurement (INSERT IGNORE sur la clé unique room_id, type, measured_at)
 *   displays/+/status          → display.last_heartbeat_at (+ version, ip_address)
 *   displays/+/cmd/ack         → journalisé pour l'instant
 *
 * Configuration : variables d'environnement / fichier .env (voir .env.example).
 */

declare(strict_types=1);

use App\Mqtt\IngestService;
use App\Mqtt\MqttFactory;
use App\Support\Env;
use Monolog\Handler\StreamHandler;
use Monolog\Logger;
use PhpMqtt\Client\MqttClient;

require __DIR__ . '/../vendor/autoload.php';

Env::load(__DIR__ . '/../.env');

$logger = new Logger('mqtt-worker');
$logger->pushHandler(new StreamHandler('php://stderr', Env::get('MQTT_DEBUG') ? Logger::DEBUG : Logger::INFO));

// Le worker tourne en ligne de commande : il ne passe pas par app/settings.php
// (qui choisit la base d'après SERVER_NAME, absent en CLI).
$pdoFactory = static function (): PDO {
    $dsn = sprintf(
        'mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4',
        Env::getRequired('DB_HOST'),
        Env::get('DB_PORT', '3306'),
        Env::getRequired('DB_NAME')
    );
    $pdo = new PDO($dsn, Env::getRequired('DB_USER'), Env::get('DB_PASSWORD', ''), [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
        PDO::MYSQL_ATTR_FOUND_ROWS   => true,
    ]);
    $pdo->exec("SET time_zone = '+00:00'"); // toutes les dates en UTC
    return $pdo;
};

$ingest = new IngestService($pdoFactory, $logger);

$running = true;
$mqtt = null;

if (function_exists('pcntl_async_signals')) {
    pcntl_async_signals(true);
    $stop = function () use (&$running, &$mqtt, $logger): void {
        $logger->info('Arrêt demandé');
        $running = false;
        if ($mqtt !== null) {
            $mqtt->interrupt();
        }
    };
    pcntl_signal(SIGTERM, $stop);
    pcntl_signal(SIGINT, $stop);
}

/** Une erreur sur un message ne doit pas arrêter le worker. */
$safe = static function (callable $handler) use ($logger): callable {
    return static function (string $topic, string $message) use ($handler, $logger): void {
        try {
            $handler($topic, $message);
        } catch (Throwable $e) {
            $logger->error('Erreur de traitement', ['topic' => $topic, 'error' => $e->getMessage()]);
        }
    };
};

while ($running) {
    try {
        $mqtt = MqttFactory::client(MqttFactory::workerClientId(), $logger);

        // Session persistante (clean session = false) : avec un client_id fixe, le broker garde
        // les messages QoS 1 reçus pendant une coupure du worker.
        $mqtt->connect(MqttFactory::settings('WORKER'), false);
        $logger->info('Connecté au broker', ['client_id' => MqttFactory::workerClientId()]);

        $mqtt->subscribe('sensors/#', $safe([$ingest, 'handleSensor']), MqttClient::QOS_AT_LEAST_ONCE);
        $mqtt->subscribe('displays/+/status', $safe([$ingest, 'handleStatus']), MqttClient::QOS_AT_LEAST_ONCE);
        $mqtt->subscribe('displays/+/cmd/ack', $safe([$ingest, 'handleAck']), MqttClient::QOS_AT_LEAST_ONCE);

        $mqtt->loop(true);
    } catch (Throwable $e) {
        $logger->error('Connexion MQTT interrompue', ['error' => $e->getMessage()]);
    } finally {
        if ($mqtt !== null && $mqtt->isConnected()) {
            try {
                $mqtt->disconnect();
            } catch (Throwable $e) {
                // déjà fermée
            }
        }
    }

    if ($running) {
        sleep(5); // pause avant de se reconnecter
    }
}

$logger->info('Worker arrêté');

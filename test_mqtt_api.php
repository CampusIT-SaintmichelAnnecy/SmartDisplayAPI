<?php
declare(strict_types=1);

require __DIR__ . '/vendor/autoload.php';

use App\Support\Env;
use App\Mqtt\MqttFactory;

try {
    Env::load(__DIR__ . '/.env');

    $client = MqttFactory::client(
        MqttFactory::apiClientId()
    );

    $client->connect(MqttFactory::settings('API'), true);

    echo "CONNEXION MQTT API REUSSIE !" . PHP_EOL;

    $client->disconnect();

} catch (Throwable $e) {
    echo "ERREUR MQTT : " . $e->getMessage() . PHP_EOL;
    exit(1);
}

<?php

declare(strict_types=1);

namespace App\Mqtt;

use App\Support\Env;
use PhpMqtt\Client\ConnectionSettings;
use PhpMqtt\Client\MqttClient;
use Psr\Log\LoggerInterface;

/**
 * Construit les clients MQTT à partir des variables d'environnement.
 *
 * Deux comptes distincts :
 * WORKER : abonnements et réception des données.
 * API    : publications.
 */
final class MqttFactory
{
    /**
     * Client ID fixe du worker.
     */
    public static function workerClientId(): string
    {
        return Env::get('MQTT_WORKER_CLIENT_ID', 'smartdisplay-worker');
    }

    /**
     * Client ID unique pour chaque connexion API.
     */
    public static function apiClientId(): string
    {
        return 'smartdisplay-api-' . bin2hex(random_bytes(6));
    }

    /**
     * Création du client MQTT.
     */
    public static function client(
        string $clientId,
        ?LoggerInterface $logger = null
    ): MqttClient {
        return new MqttClient(
            Env::getRequired('MQTT_HOST'),
            (int) Env::get('MQTT_PORT', '8883'),
            $clientId,
            MqttClient::MQTT_3_1_1,
            null,
            $logger
        );
    }

    /**
     * Configuration de la connexion.
     *
     * @param 'WORKER'|'API' $account
     */
    public static function settings(string $account): ConnectionSettings
    {
        $username = Env::getRequired("MQTT_{$account}_USERNAME");
        $password = Env::getRequired("MQTT_{$account}_PASSWORD");

        $caFile = Env::get(
            'MQTT_TLS_CA_FILE',
            dirname(__DIR__, 2) . '/certificates/ca-azure.crt'
        );

        if (!is_file($caFile)) {
            throw new \RuntimeException(
                'Certificat MQTT CA introuvable : ' . $caFile
            );
        }

        return (new ConnectionSettings())
            ->setUsername($username)
            ->setPassword($password)
            ->setConnectTimeout(10)
            ->setKeepAliveInterval(30)
            ->setUseTls(true)
            ->setTlsVerifyPeer(true)
            ->setTlsVerifyPeerName(true)
            ->setTlsSelfSignedAllowed(false)
            ->setTlsCertificateAuthorityFile($caFile);
    }
}

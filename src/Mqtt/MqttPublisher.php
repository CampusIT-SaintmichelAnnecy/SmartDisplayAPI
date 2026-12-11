<?php

declare(strict_types=1);

namespace App\Mqtt;

use InvalidArgumentException;
use Psr\Log\LoggerInterface;

/**
 * Publications de l'API vers le broker (compte "api").
 *
 * Chaque appel ouvre une connexion avec un client_id unique (voir MqttFactory::apiClientId),
 * publie, attend l'accusé du broker (QoS 1) puis se déconnecte : adapté à PHP, qui ne garde
 * pas de connexion entre deux requêtes HTTP.
 *
 * Topics et formats : SUPPOSÉS, à confirmer (constantes ci-dessous).
 */
final class MqttPublisher
{
    public const TOPIC_CMD      = 'displays/%s/cmd';       // %s = code de l'écran
    public const TOPIC_CONTENTS = 'displays/%s/contents';  // %s = code de l'écran
    public const TOPIC_ALERTS   = 'alerts/%s';             // %s = code de la salle

    public function __construct(private ?LoggerInterface $logger = null)
    {
    }

    /** Envoie une commande à un écran. Renvoie l'id de la commande (à retrouver dans l'accusé cmd/ack). */
    public function publishCommand(string $displayCode, string $command, array $params = []): string
    {
        $id = bin2hex(random_bytes(8));
        $this->publish(
            sprintf(self::TOPIC_CMD, $this->segment($displayCode)),
            ['id' => $id, 'cmd' => $command, 'params' => (object) $params, 'ts' => gmdate('c')]
        );
        return $id;
    }

    /** Pousse un contenu vers un écran. Conservé par le broker (retain) : un écran qui se reconnecte le reçoit. */
    public function publishContent(string $displayCode, array $content): void
    {
        $this->publish(sprintf(self::TOPIC_CONTENTS, $this->segment($displayCode)), $content, 1, true);
    }

    /** Publie une alerte pour une salle. */
    public function publishAlert(string $roomCode, array $alert): void
    {
        $this->publish(sprintf(self::TOPIC_ALERTS, $this->segment($roomCode)), $alert);
    }

    public function publish(string $topic, array|string $payload, int $qos = 1, bool $retain = false): void
    {
        $message = is_array($payload)
            ? json_encode($payload, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
            : $payload;

        $client = MqttFactory::client(MqttFactory::apiClientId(), $this->logger);
        $client->connect(MqttFactory::settings('API'), true);
        try {
            $client->publish($topic, $message, $qos, $retain);
            $client->loop(true, true); // attend le PUBACK du broker, puis rend la main
        } finally {
            $client->disconnect();
        }
    }

    /**
     * Un code vient de la requête HTTP : on refuse tout ce qui pourrait changer le topic
     * (/, +, #, espaces…).
     */
    private function segment(string $code): string
    {
        if (preg_match('/^[A-Za-z0-9_-]{1,64}$/', $code) !== 1) {
            throw new InvalidArgumentException('Code invalide pour un topic MQTT : ' . $code);
        }
        return $code;
    }
}

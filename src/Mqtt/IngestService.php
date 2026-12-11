<?php

declare(strict_types=1);

namespace App\Mqtt;

use Closure;
use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;
use PDO;
use PDOException;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Écrit en base ce que le worker reçoit du broker.
 *
 * Formats de messages :
 * sensors/{room_code}/{type}
 *   {"value": 12.3, "unit": "µg/m³", "ts": "2026-11-16T08:30:00Z"}
 *
 * displays/{display_code}/status
 *   {"version": "1.2.0", "ip": "192.168.1.20"}
 *
 * displays/{display_code}/cmd/ack
 *   Texte ou JSON, simplement journalisé pour l'instant.
 */
final class IngestService
{
    private ?PDO $pdo = null;
    private Closure $pdoFactory;
    private LoggerInterface $logger;

    /**
     * @param Closure():PDO $pdoFactory
     */
    public function __construct(Closure $pdoFactory, LoggerInterface $logger)
    {
        $this->logger = $logger;
        $this->pdoFactory = $pdoFactory;
    }

    // -----------------------------------------------------------------
    // sensors/{room_code}/{type}
    // -----------------------------------------------------------------

    public function handleSensor(string $topic, string $payload): void
    {
        $parts = explode('/', $topic);

        if (
            count($parts) !== 3
            || $parts[0] !== 'sensors'
            || $parts[1] === ''
            || $parts[2] === ''
        ) {
            $this->logger->warning('Topic sensors invalide', [
                'topic' => $topic,
            ]);
            return;
        }

        [, $roomCode, $type] = $parts;

        $data = json_decode($payload, true);

        if (
            !is_array($data)
            || !isset($data['value'])
            || !is_numeric($data['value'])
            || !is_finite((float) $data['value'])
        ) {
            $this->logger->warning('Mesure ignorée : JSON ou value invalide', [
                'topic' => $topic,
                'payload' => $this->cut($payload),
            ]);
            return;
        }

        // L'horodatage vient du message MQTT.
        try {
            $measuredAt = self::toUtc($data['ts'] ?? null);
        } catch (Throwable $e) {
            $this->logger->warning('Mesure ignorée : ts absent ou invalide', [
                'topic' => $topic,
                'payload' => $this->cut($payload),
            ]);
            return;
        }

        $unit = isset($data['unit']) && is_string($data['unit'])
            ? $data['unit']
            : '';

        $value = (string) (float) $data['value'];

        $inserted = $this->run(
            function (PDO $pdo) use (
                $roomCode,
                $type,
                $value,
                $unit,
                $measuredAt
            ): bool {
                // INSERT IGNORE évite les doublons.
                $sth = $pdo->prepare(
                    "INSERT IGNORE INTO `measurement`
                    (room_id, type, value, unit, measured_at)
                    SELECT r.id, :type, :value, :unit, :measured_at
                    FROM `room` r
                    WHERE r.code = :room_code"
                );

                $sth->execute([
                    'type' => $type,
                    'value' => $value,
                    'unit' => $unit,
                    'measured_at' => $measuredAt,
                    'room_code' => $roomCode,
                ]);

                if ($sth->rowCount() > 0) {
                    return true;
                }

                // Vérifie si la salle existe ou si c'est un doublon.
                $check = $pdo->prepare(
                    "SELECT 1 FROM `room` WHERE code = :code"
                );

                $check->execute([
                    'code' => $roomCode,
                ]);

                if ($check->fetchColumn() === false) {
                    $this->logger->warning(
                        'Mesure ignorée : salle inconnue',
                        ['room' => $roomCode]
                    );
                } else {
                    $this->logger->debug('Doublon ignoré', [
                        'room' => $roomCode,
                        'type' => $type,
                        'measured_at' => $measuredAt,
                    ]);
                }

                return false;
            }
        );

        if ($inserted) {
            $this->logger->debug('Mesure enregistrée', [
                'room' => $roomCode,
                'type' => $type,
                'measured_at' => $measuredAt,
            ]);
        }
    }

    // -----------------------------------------------------------------
    // displays/{display_code}/status
    // Heartbeat + version + adresse IP
    // -----------------------------------------------------------------

    public function handleStatus(string $topic, string $payload): void
    {
        $parts = explode('/', $topic);

        if (
            count($parts) !== 3
            || $parts[0] !== 'displays'
            || $parts[1] === ''
            || $parts[2] !== 'status'
        ) {
            $this->logger->warning('Topic status invalide', [
                'topic' => $topic,
            ]);
            return;
        }

        $displayCode = $parts[1];

        $data = json_decode($payload, true);

        /*
         * Détection d'un écran hors ligne.
         *
         * Formats acceptés :
         * - offline
         * - {"online": false}
         * - {"status": "offline"}
         *
         * Le heartbeat n'est pas actualisé dans ces cas.
         */
        $isOffline =
            strtolower(trim($payload)) === 'offline'
            || (
                is_array($data)
                && (
                    ($data['online'] ?? true) === false
                    || (
                        is_string($data['status'] ?? null)
                        && strtolower(trim($data['status'])) === 'offline'
                    )
                )
            );

        if ($isOffline) {
            $this->logger->info('Écran signalé hors ligne', [
                'display' => $displayCode,
            ]);
            return;
        }

        // Récupération facultative de la version.
        $version = (
            is_array($data)
            && isset($data['version'])
            && is_string($data['version'])
        )
            ? $data['version']
            : null;

        // Récupération et validation de l'adresse IP.
        $ip = null;

        if (is_array($data)) {
            $candidate = $data['ip'] ?? $data['ip_address'] ?? null;

            if (
                is_string($candidate)
                && filter_var($candidate, FILTER_VALIDATE_IP) !== false
            ) {
                $ip = $candidate;
            }
        }

        $found = $this->run(
            function (PDO $pdo) use (
                $displayCode,
                $version,
                $ip
            ): bool {
                $sth = $pdo->prepare(
                    "UPDATE `display`
                    SET last_heartbeat_at = UTC_TIMESTAMP(),
                        version = COALESCE(:version, version),
                        ip_address = COALESCE(:ip, ip_address)
                    WHERE code = :code"
                );

                $sth->execute([
                    'version' => $version,
                    'ip' => $ip,
                    'code' => $displayCode,
                ]);

                return $sth->rowCount() > 0;
            }
        );

        if (!$found) {
            $this->logger->warning('Status ignoré : écran inconnu', [
                'display' => $displayCode,
            ]);
        }
    }

    // -----------------------------------------------------------------
    // displays/{display_code}/cmd/ack
    // -----------------------------------------------------------------

    public function handleAck(string $topic, string $payload): void
    {
        $parts = explode('/', $topic);

        if (
            count($parts) !== 4
            || $parts[0] !== 'displays'
            || $parts[1] === ''
            || $parts[2] !== 'cmd'
            || $parts[3] !== 'ack'
        ) {
            $this->logger->warning('Topic ack invalide', [
                'topic' => $topic,
            ]);
            return;
        }

        // TODO : enregistrer l'accusé en base lorsqu'une table existera.
        $this->logger->info('Accusé de commande reçu', [
            'display' => $parts[1],
            'payload' => $this->cut($payload),
        ]);
    }

    // -----------------------------------------------------------------
    // Outils
    // -----------------------------------------------------------------

    /**
     * Convertit un horodatage en date UTC.
     *
     * Accepte :
     * - secondes ou millisecondes depuis 1970 ;
     * - date ISO 8601 ;
     * - format AAAA-MM-JJ HH:MM:SS (sans fuseau = UTC).
     *
     * @throws InvalidArgumentException
     */
    public static function toUtc(mixed $ts): string
    {
        $utc = new DateTimeZone('UTC');

        if (
            is_int($ts)
            || is_float($ts)
            || (is_string($ts) && is_numeric($ts))
        ) {
            $seconds = (float) $ts;

            if ($seconds > 1e11) {
                // Conversion des millisecondes en secondes.
                $seconds /= 1000;
            }

            $date = new DateTimeImmutable('@' . (int) floor($seconds));
        } elseif (is_string($ts) && trim($ts) !== '') {
            try {
                $date = new DateTimeImmutable($ts, $utc);
            } catch (\Exception $e) {
                throw new InvalidArgumentException(
                    'ts illisible : ' . $ts,
                    0,
                    $e
                );
            }
        } else {
            throw new InvalidArgumentException('ts absent');
        }

        return $date
            ->setTimezone($utc)
            ->format('Y-m-d H:i:s');
    }

    /**
     * Exécute une requête avec reconnexion MySQL si nécessaire.
     */
    private function run(callable $fn): mixed
    {
        try {
            return $fn($this->pdo());
        } catch (PDOException $e) {
            if (!$this->isConnectionLost($e)) {
                throw $e;
            }

            $this->logger->warning(
                'Connexion MySQL perdue, nouvelle tentative',
                ['error' => $e->getMessage()]
            );

            $this->pdo = null;

            return $fn($this->pdo());
        }
    }

    private function pdo(): PDO
    {
        return $this->pdo ??= ($this->pdoFactory)();
    }

    private function isConnectionLost(PDOException $e): bool
    {
        $driverCode = $e->errorInfo[1] ?? null;

        return in_array($driverCode, [2006, 2013, 2055], true)
            || str_contains($e->getMessage(), 'server has gone away')
            || str_contains($e->getMessage(), 'Lost connection');
    }

    private function cut(string $text, int $max = 300): string
    {
        return mb_strlen($text) > $max
            ? mb_substr($text, 0, $max) . '…'
            : $text;
    }
}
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
 * Formats de messages supposés (à confirmer, voir mqtt_worker.php) :
 *   sensors/{room_code}/{type}      {"value": 12.3, "unit": "µg/m³", "ts": "2026-11-16T08:30:00Z"}
 *   displays/{display_code}/status  {"version": "1.2.0", "ip": "192.168.1.20"}  (champs facultatifs)
 *   displays/{display_code}/cmd/ack texte ou JSON, pour l'instant simplement journalisé
 *
 * Le PDO doit être ouvert avec PDO::MYSQL_ATTR_FOUND_ROWS => true : rowCount() d'un UPDATE
 * compte alors les lignes trouvées, pas seulement modifiées (deux status dans la même seconde
 * ne doivent pas faire croire que l'écran est inconnu).
 */
final class IngestService
{
    private ?PDO $pdo = null;
    private Closure $pdoFactory;
    private LoggerInterface $logger;

    /** @param Closure():PDO $pdoFactory appelée à la première requête et après une connexion perdue */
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
        if (count($parts) !== 3 || $parts[0] !== 'sensors' || $parts[1] === '' || $parts[2] === '') {
            $this->logger->warning('Topic sensors invalide', ['topic' => $topic]);
            return;
        }
        [, $roomCode, $type] = $parts;

        $data = json_decode($payload, true);
        if (!is_array($data)
            || !isset($data['value'])
            || !is_numeric($data['value'])
            || !is_finite((float) $data['value'])
        ) {
            $this->logger->warning('Mesure ignorée : JSON ou value invalide', ['topic' => $topic, 'payload' => $this->cut($payload)]);
            return;
        }

        // L'horodatage vient du message : c'est lui qui, avec (room_id, type), identifie un doublon
        try {
            $measuredAt = self::toUtc($data['ts'] ?? null);
        } catch (Throwable $e) {
            $this->logger->warning('Mesure ignorée : ts absent ou invalide', ['topic' => $topic, 'payload' => $this->cut($payload)]);
            return;
        }

        $unit = isset($data['unit']) && is_string($data['unit']) ? $data['unit'] : '';
        $value = (string) (float) $data['value'];

        $inserted = $this->run(function (PDO $pdo) use ($roomCode, $type, $value, $unit, $measuredAt): bool {
            // INSERT IGNORE : un doublon (room_id, type, measured_at) est ignoré sans erreur
            $sth = $pdo->prepare(
                "INSERT IGNORE INTO `measurement` (room_id, type, value, unit, measured_at)
                 SELECT r.id, :type, :value, :unit, :measured_at
                 FROM `room` r
                 WHERE r.code = :room_code"
            );
            $sth->execute([
                'type'        => $type,
                'value'       => $value,
                'unit'        => $unit,
                'measured_at' => $measuredAt,
                'room_code'   => $roomCode,
            ]);
            if ($sth->rowCount() > 0) {
                return true;
            }

            // 0 ligne : salle inconnue ou doublon ? (on ne le vérifie que dans ce cas)
            $check = $pdo->prepare("SELECT 1 FROM `room` WHERE code = :code");
            $check->execute(['code' => $roomCode]);
            if ($check->fetchColumn() === false) {
                $this->logger->warning('Mesure ignorée : salle inconnue', ['room' => $roomCode]);
            } else {
                $this->logger->debug('Doublon ignoré', ['room' => $roomCode, 'type' => $type, 'measured_at' => $measuredAt]);
            }
            return false;
        });

        if ($inserted) {
            $this->logger->debug('Mesure enregistrée', ['room' => $roomCode, 'type' => $type, 'measured_at' => $measuredAt]);
        }
    }

    // -----------------------------------------------------------------
    // displays/{display_code}/status : heartbeat (+ version / IP si fournies)
    // -----------------------------------------------------------------
    public function handleStatus(string $topic, string $payload): void
    {
        $parts = explode('/', $topic);
        if (count($parts) !== 3 || $parts[0] !== 'displays' || $parts[1] === '' || $parts[2] !== 'status') {
            $this->logger->warning('Topic status invalide', ['topic' => $topic]);
            return;
        }
        $displayCode = $parts[1];

        $data = json_decode($payload, true);

        // Message de fin de connexion : on ne rafraîchit pas le heartbeat,
        // l'écran passera hors ligne tout seul au bout de 90 s.
        if (strtolower(trim($payload)) === 'offline' || (is_array($data) && ($data['online'] ?? true) === false)) {
            $this->logger->info('Écran signalé hors ligne', ['display' => $displayCode]);
            return;
        }

        $version = is_array($data) && isset($data['version']) && is_string($data['version']) ? $data['version'] : null;
        $ip = null;
        if (is_array($data)) {
            $candidate = $data['ip'] ?? $data['ip_address'] ?? null;
            if (is_string($candidate) && filter_var($candidate, FILTER_VALIDATE_IP) !== false) {
                $ip = $candidate;
            }
        }

        $found = $this->run(function (PDO $pdo) use ($displayCode, $version, $ip): bool {
            $sth = $pdo->prepare(
                "UPDATE `display`
                 SET last_heartbeat_at = UTC_TIMESTAMP(),
                     version = COALESCE(:version, version),
                     ip_address = COALESCE(:ip, ip_address)
                 WHERE code = :code"
            );
            $sth->execute(['version' => $version, 'ip' => $ip, 'code' => $displayCode]);
            return $sth->rowCount() > 0;
        });

        if (!$found) {
            $this->logger->warning('Status ignoré : écran inconnu', ['display' => $displayCode]);
        }
    }

    // -----------------------------------------------------------------
    // displays/{display_code}/cmd/ack
    // -----------------------------------------------------------------
    public function handleAck(string $topic, string $payload): void
    {
        $parts = explode('/', $topic);
        if (count($parts) !== 4 || $parts[0] !== 'displays' || $parts[1] === '' || $parts[2] !== 'cmd' || $parts[3] !== 'ack') {
            $this->logger->warning('Topic ack invalide', ['topic' => $topic]);
            return;
        }

        // TODO : écrire l'accusé en base quand la table existera (le SQL V1 n'en a pas).
        $this->logger->info('Accusé de commande reçu', ['display' => $parts[1], 'payload' => $this->cut($payload)]);
    }

    // -----------------------------------------------------------------
    // Outils
    // -----------------------------------------------------------------

    /**
     * Convertit un horodatage de message en 'AAAA-MM-JJ HH:MM:SS' UTC.
     * Accepte : secondes ou millisecondes depuis 1970 (nombre ou chaîne),
     * ou une date ISO 8601 / 'AAAA-MM-JJ HH:MM:SS' (sans fuseau = UTC).
     *
     * @throws InvalidArgumentException si la valeur est absente ou illisible
     */
    public static function toUtc(mixed $ts): string
    {
        $utc = new DateTimeZone('UTC');

        if (is_int($ts) || is_float($ts) || (is_string($ts) && is_numeric($ts))) {
            $seconds = (float) $ts;
            if ($seconds > 1e11) { // millisecondes
                $seconds /= 1000;
            }
            $date = new DateTimeImmutable('@' . (int) floor($seconds));
        } elseif (is_string($ts) && trim($ts) !== '') {
            try {
                $date = new DateTimeImmutable($ts, $utc);
            } catch (\Exception $e) {
                throw new InvalidArgumentException('ts illisible : ' . $ts, 0, $e);
            }
        } else {
            throw new InvalidArgumentException('ts absent');
        }

        return $date->setTimezone($utc)->format('Y-m-d H:i:s');
    }

    /** Exécute $fn avec le PDO ; si la connexion MySQL est tombée, se reconnecte et réessaie une fois. */
    private function run(callable $fn): mixed
    {
        try {
            return $fn($this->pdo());
        } catch (PDOException $e) {
            if (!$this->isConnectionLost($e)) {
                throw $e;
            }
            $this->logger->warning('Connexion MySQL perdue, nouvelle tentative', ['error' => $e->getMessage()]);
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
        return mb_strlen($text) > $max ? mb_substr($text, 0, $max) . '…' : $text;
    }
}

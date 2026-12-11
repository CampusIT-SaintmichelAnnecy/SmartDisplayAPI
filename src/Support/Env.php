<?php

declare(strict_types=1);

namespace App\Support;

use RuntimeException;

/**
 * Lecture minimale d'un fichier .env (KEY=VALUE), sans dépendance.
 * Les variables déjà définies dans l'environnement ne sont jamais écrasées.
 */
final class Env
{
    public static function load(string $path): void
    {
        if (!is_readable($path)) {
            return;
        }

        foreach (file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [] as $line) {
            $line = trim($line);
            if ($line === '' || $line[0] === '#' || !str_contains($line, '=')) {
                continue;
            }

            [$key, $value] = explode('=', $line, 2);
            $key = trim($key);
            $value = trim($value);

            // Guillemets autour de la valeur : "..." ou '...'
            if (strlen($value) >= 2 && ($value[0] === '"' || $value[0] === "'") && $value[-1] === $value[0]) {
                $value = substr($value, 1, -1);
            }

            if ($key !== '' && self::get($key) === null) {
                $_ENV[$key] = $value;
                putenv($key . '=' . $value);
            }
        }
    }

    public static function get(string $key, ?string $default = null): ?string
    {
        $value = $_ENV[$key] ?? getenv($key);
        if ($value === false || $value === null || $value === '') {
            return $default;
        }
        return (string) $value;
    }

    public static function getRequired(string $key): string
    {
        $value = self::get($key);
        if ($value === null) {
            throw new RuntimeException("Variable d'environnement manquante : $key (voir .env.example)");
        }
        return $value;
    }
}

<?php

declare(strict_types=1);

namespace App\Middleware;

use App\Support\Env;
use Exception;
use Firebase\JWT\JWT;
use Firebase\JWT\Key;
use RuntimeException;

class JwtHelper
{
    private static string $algorithm = 'HS256';

    private static function getSecretKey(): string
    {
        $secretKey = Env::getRequired('JWT_SECRET');

        if (strlen($secretKey) < 32) {
            throw new RuntimeException(
                'JWT_SECRET doit contenir au moins 32 caractères.'
            );
        }

        return $secretKey;
    }

    public static function generateToken($data, $expiry = 3600)
    {
        $issuedAt = time();
        $expiration = $issuedAt + $expiry;

        $payload = [
            'iat' => $issuedAt,
            'exp' => $expiration,
            'data' => $data
        ];

        return JWT::encode(
            $payload,
            self::getSecretKey(),
            self::$algorithm
        );
    }

    public static function validateToken($token)
    {
        try {
            return JWT::decode(
                $token,
                new Key(self::getSecretKey(), self::$algorithm)
            );
        } catch (Exception $e) {
            return null;
        }
    }
}
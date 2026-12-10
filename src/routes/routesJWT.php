<?php

declare(strict_types=1);

use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;
use App\Middleware\JwtMiddleware;
use App\Middleware\JwtHelper;
use App\Repository\UserRepository;
use Slim\App;

return function (App $app) {

    // Route publique (login) : POST /auth/login, corps { "email": ..., "password": ... }
    $app->post('/auth/login', function (Request $request, Response $response) {
        $params = (array) $request->getParsedBody();
        $email = (string) ($params['email'] ?? '');
        $password = (string) ($params['password'] ?? '');

        $users = new UserRepository($this->get(PDO::class));
        $user = $email !== '' ? $users->findByEmail($email) : null;

        // Même réponse si l'email est inconnu ou si le mot de passe est faux
        if (!$user || !password_verify($password, $user['password_hash'])) {
            $response->getBody()->write(json_encode(['error' => 'Invalid credentials']));
            return $response->withStatus(401)->withHeader('Content-Type', 'application/json');
        }

        // Compte désactivé : refusé, mais seulement après vérification du mot de passe
        if ((int) $user['is_active'] === 0) {
            $response->getBody()->write(json_encode(['error' => 'Account disabled']));
            return $response->withStatus(403)->withHeader('Content-Type', 'application/json');
        }

        // Le token contient l'id, l'email et le rôle ('editor' ou 'reader')
        $token = JwtHelper::generateToken([
            'id'    => (int) $user['id'],
            'email' => $user['email'],
            'role'  => $user['role'],
        ]);

        $response->getBody()->write(json_encode(['token' => $token, 'role' => $user['role']]));
        return $response->withHeader('Content-Type', 'application/json');
    });

    // Route protégée d'exemple
    $app->get('/protected', function (Request $request, Response $response) {
        $user = $request->getAttribute('user');
        $response->getBody()->write(json_encode(['message' => 'Hello, ' . $user->email, 'role' => $user->role]));
        return $response->withHeader('Content-Type', 'application/json');
    })->add(new JwtMiddleware());
};

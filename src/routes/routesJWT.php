<?php

declare(strict_types=1);

use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;
use App\Middleware\JwtMiddleware;
use App\Middleware\JwtHelper;
use App\Repository\UserRepository;
use Slim\App;

return function (App $app) {

    // Route publique : POST /auth/login
    $app->post('/auth/login', function (Request $request, Response $response) {

        $params = (array) $request->getParsedBody();

        $email = (string) ($params['email'] ?? '');
        $password = (string) ($params['password'] ?? '');

        $users = new UserRepository($this->get(PDO::class));
        $user = $email !== '' ? $users->findByEmail($email) : null;

        // Vérification des identifiants
        if (!$user || !password_verify($password, $user['password_hash'])) {
            $response->getBody()->write(json_encode([
                'error' => 'Invalid credentials'
            ]));

            return $response
                ->withStatus(401)
                ->withHeader('Content-Type', 'application/json');
        }

        // Vérification du compte
        if ((int) $user['is_active'] === 0) {
            $response->getBody()->write(json_encode([
                'error' => 'Account disabled'
            ]));

            return $response
                ->withStatus(403)
                ->withHeader('Content-Type', 'application/json');
        }

        // Génération du JWT avec id, name, email et rôle
        $token = JwtHelper::generateToken([
            'id'    => (int) $user['id'],
            'name'  => $user['name'],
            'email' => $user['email'],
            'role'  => $user['role'],
        ]);

        // Réponse du login
        $response->getBody()->write(json_encode([
            'token' => $token,
            'role'  => $user['role'],
            'user'  => [
                'id'    => (int) $user['id'],
                'name'  => $user['name'],
                'email' => $user['email'],
                'role'  => $user['role'],
            ]
        ]));

        return $response->withHeader('Content-Type', 'application/json');
    });

    // Route protégée : GET /api/me
    $app->get('/api/me', function (Request $request, Response $response) {

        $user = $request->getAttribute('user');

        $response->getBody()->write(json_encode([
            'id'    => $user->id,
            'name'  => $user->name,
            'email' => $user->email,
            'role'  => $user->role,
        ]));

        return $response->withHeader('Content-Type', 'application/json');

    })->add(new JwtMiddleware());

    // Route protégée d'exemple conservée
    $app->get('/protected', function (Request $request, Response $response) {

        $user = $request->getAttribute('user');

        $response->getBody()->write(json_encode([
            'message' => 'Hello, ' . $user->email,
            'role' => $user->role
        ]));

        return $response->withHeader('Content-Type', 'application/json');

    })->add(new JwtMiddleware());
};

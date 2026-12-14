<?php

declare(strict_types=1);

namespace App\Middleware;

use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;
use Psr\Http\Server\RequestHandlerInterface as RequestHandler;

/**
 * Droits par role sur /api. S'execute apres JwtMiddleware, qui a place le jeton
 * decode dans l'attribut "user" (champ role : admin, editor, reader ou device).
 *
 * - /api/users : admin seulement, y compris en lecture (la liste contient les emails)
 * - lecture (GET, HEAD, OPTIONS) : tout compte connecte
 * - ecriture (POST, PUT, PATCH, DELETE) : admin et editor
 * - ecriture sur /api/users et /api/roles : admin seulement
 * - heartbeat d'un ecran (POST /api/displays/{code}/heartbeat) : aussi le role device
 */
class RoleMiddleware
{
    private const LECTURE = ['GET', 'HEAD', 'OPTIONS'];

    public function __invoke(Request $request, RequestHandler $handler): Response
    {
        $user = $request->getAttribute('user');
        $role = is_object($user) && isset($user->role) ? (string) $user->role : '';
        $path = $request->getUri()->getPath();

        if (preg_match('#^/api/users(/|$)#', $path) === 1) {
            $autorises = ['admin'];
        } elseif (in_array(strtoupper($request->getMethod()), self::LECTURE, true)) {
            return $handler->handle($request);
        } elseif (preg_match('#^/api/roles(/|$)#', $path) === 1) {
            $autorises = ['admin'];
        } elseif (preg_match('#^/api/displays/[^/]+/heartbeat$#', $path) === 1) {
            $autorises = ['admin', 'editor', 'device'];
        } else {
            $autorises = ['admin', 'editor'];
        }

        if (!in_array($role, $autorises, true)) {
            $response = new \Slim\Psr7\Response();
            $response->getBody()->write(json_encode(['error' => 'Forbidden']));
            return $response->withStatus(403)->withHeader('Content-Type', 'application/json');
        }

        return $handler->handle($request);
    }
}

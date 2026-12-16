<?php

declare(strict_types=1);

namespace CrunzUI\Tools;

use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface as RequestHandler;

/**
 * Allows access to a route only to the indicated user types (userType of the JWT token).
 */
class RequireUserType implements MiddlewareInterface {

    private array $allowed;

    /**
     * @param string[] $allowed User types allowed to access the route, e.g. ['admin', 'user']
     */
    public function __construct(array $allowed) {
        $this->allowed = $allowed;
    }

    public static function matches(Request $request, array $allowed): bool {
        $token = $request->getAttribute("token");
        return !empty($token["userType"]) && in_array($token["userType"], $allowed, true);
    }

    public function process(Request $request, RequestHandler $handler): Response {

        if(self::matches($request, $this->allowed)){
            return $handler->handle($request);
        }

        $data = [];
        $data["status"] = "Authorization error";
        $data["message"] = "You are not allowed to perform this operation";

        $response = new \Slim\Psr7\Response(403);
        $response->getBody()->write(json_encode($data, JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT));
        return $response->withHeader("Content-Type", "application/json");
    }
}

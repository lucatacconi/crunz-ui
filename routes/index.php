<?php

use DI\Container;
use Psr\Http\Message\ServerRequestInterface as Request;
use Psr\Http\Message\ResponseInterface as Response;
use Slim\Exception\HttpException;
use Slim\Factory\AppFactory;
use Slim\Routing\RouteCollectorProxy;

require '../vendor/autoload.php';

$dotenv = Dotenv\Dotenv::createImmutable("../");
$dotenv->load();


// Registering config parameters
$config_path = "../config/";
$container_config = [];
foreach (glob($config_path."*.json") as $filename) {
    $config_content = file_get_contents($filename);

    if(!empty($config_content)){
        $container_config["app_configs"][ str_replace(array($config_path, ".json"), "", $filename) ] = json_decode($config_content, true);
    }
}


//Base application path calculation
$adir = explode("/", __DIR__);
$dir = implode("/", $adir);

while (!\file_exists($dir.'/'.'composer.json')) {
    array_pop($adir);
    $dir = implode("/", $adir);
}

$container_config["app_configs"]["paths"] = [];
$container_config["app_configs"]["paths"]["base_path"] = $dir;


$container = new Container();
$container->set('configs', $container_config);

$container->set('errorHandler', function ($container) {
    return function ($request, $response, $exception) use ($container) {
        $data = [];
        $data["status"] = "Engine error";
        $data["message"] = $exception->getMessage();

        $response->getBody()->write(json_encode($data, JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT));
        return $response->withStatus(500)
                        ->withHeader("Content-Type", "application/json");
    };
});


AppFactory::setContainer($container);


//Starting Slim
$app = AppFactory::create();
$base_path = str_replace('/index.php', '', $_SERVER['SCRIPT_NAME']);
$app->setBasePath($base_path);


//Starting Jwt Authenticationim
$app->add(new Tuupola\Middleware\JwtAuthentication([
    "secure" => false,
    "secret" => $_ENV["JWT_SECRET"],

    "ignore" => [$base_path."/auth/login", $base_path."/tools" ],

    "error" => function ($response, $arguments) {
        $data = [];
        $data["status"] = "Authentication error";
        $data["message"] = $arguments["message"];

        $response->getBody()->write(json_encode($data, JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT));
        return $response->withHeader("Content-Type", "application/json");
    }
]));

$app->add(new Tuupola\Middleware\HttpBasicAuthentication([
    "path" => [ $base_path."/tools" ],
    "realm" => "Protected",
    "users" => [
        $_ENV["TOOLS_LOGIN"] => $_ENV["TOOLS_PASSWORD"]
    ],

    "error" => function ($response, $arguments) {
        $data = [];
        $data["status"] = "Authentication error";
        $data["message"] = $arguments["message"];

        $response->getBody()->write(json_encode($data, JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT));
        return $response->withHeader("Content-Type", "application/json");
    }
]));


// Add Custom Error Handler
$customErrorHandler = function (
    Request $request,
    Throwable $exception,
    bool $displayErrorDetails,
    bool $logErrors,
    bool $logErrorDetails,
    ?LoggerInterface $logger = null
) use ($app) {

    //Slim HTTP exceptions (403, 404, 405...) keep their own status code, all the others are 500
    $http_status = $exception instanceof HttpException ? $exception->getCode() : 500;

    $data = [];
    $data["status"] = $http_status == 403 ? "Authorization error" : "Engine error";
    $data["message"] = $exception->getMessage();

    $response = $app->getResponseFactory()->createResponse();
    $response->getBody()->write(json_encode($data, JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT));
    return $response->withStatus($http_status)
                    ->withHeader("Content-Type", "application/json");
};

$errorMiddleware = $app->addErrorMiddleware(true, true, true);
$errorMiddleware->setDefaultErrorHandler($customErrorHandler);


require_once __DIR__ . "/classes/RequireUserType.php";

$route_path = "./api";

$directoryIterator = new \RecursiveDirectoryIterator($route_path);
$recursiveIterator = new \RecursiveIteratorIterator($directoryIterator);


$quotedSuffix = \preg_quote('.php', '/');
$regexIterator = new \RegexIterator( $recursiveIterator, "/^.+{$quotedSuffix}$/i", \RecursiveRegexIterator::GET_MATCH );

$files = \array_map(
    static function (array $file) {
        return new \SplFileInfo(\reset($file));
    },
    \iterator_to_array($regexIterator)
);

foreach ($files as $route_file) {
    require_once $route_file;
}

$app->addBodyParsingMiddleware();
$app->run();

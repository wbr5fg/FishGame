<?php
/**
 * Front controller. App Engine sends every non-static request here.
 * Locally:  php -S localhost:8080 index.php
 */
declare(strict_types=1);

// Built-in dev server: let it serve real files under /static directly.
if (PHP_SAPI === 'cli-server') {
    $file = __DIR__ . parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
    if (str_starts_with(parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH), '/static/') && is_file($file)) {
        return false;
    }
}

require __DIR__ . '/src/bootstrap.php';
require __DIR__ . '/src/game.php';
require __DIR__ . '/src/recipes.php';

send_security_headers();
start_session();

$method = $_SERVER['REQUEST_METHOD'];
$path = rtrim(parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH) ?: '/', '/') ?: '/';

// Every POST must carry a valid CSRF token.
if ($method === 'POST') {
    csrf_check();
}

$routes = [
    'GET /'                 => 'home',
    'GET /login'            => 'login_form',
    'POST /login'           => 'login',
    'GET /register'         => 'register_form',
    'POST /register'        => 'register',
    'POST /logout'          => 'logout',
    'GET /map'              => 'map',
    'GET /fish'             => 'fishing',
    'POST /api/cast'        => 'api_cast',
    'POST /api/spawn'       => 'api_spawn',
    'POST /api/catch'       => 'api_catch',
    'GET /fishbowl'         => 'fishbowl',
    'POST /fishbowl/rename' => 'fish_rename',
    'POST /fishbowl/release'=> 'fish_release',
    'POST /fishbowl/combine'=> 'fish_combine',
    'GET /fishbowl/export'  => 'fish_export',
    'POST /fishbowl/rest'   => 'fish_rest',
    'GET /schools'          => 'schools',
    'POST /schools/create'  => 'school_create',
    'POST /schools/rename'  => 'school_rename',
    'POST /schools/add'     => 'school_add',
    'POST /schools/remove'  => 'school_remove',
    'POST /schools/delete'  => 'school_delete',
    'GET /battle'           => 'battle_pick',
    'POST /battle/start'    => 'battle_start',
    'GET /battle/arena'     => 'battle_arena',
    'POST /api/battle/turn' => 'api_battle_turn',
    'POST /battle/forfeit'  => 'battle_forfeit',
    'POST /battle/finish'   => 'battle_finish',
    'GET /history'          => 'history',
    'GET /leaderboard'      => 'leaderboard',
    'GET /account'          => 'account',
    'POST /account/name'    => 'account_name',
    'POST /account/password'=> 'account_password',
    'POST /account/delete'  => 'account_delete',
    'GET /admin'            => 'admin',
    'GET /admin/player'     => 'admin_player',
    'POST /admin/rename'    => 'admin_rename',
    'POST /admin/delete'    => 'admin_delete',
];

require __DIR__ . '/src/routes.php';

$handler = $routes["$method $path"] ?? null;
if ($handler === null) {
    http_response_code(404);
    render('not_found', [], 'Not found');
}

try {
    ('route_' . $handler)();
} catch (Throwable $e) {
    $msg = friendly_error($e);
    if (is_api_request()) {
        json_out(['error' => $msg], $e instanceof GameError || ($e instanceof PDOException && ($e->errorInfo[0] ?? '') === '45000') ? 400 : 500);
    }
    if ($method === 'POST') {
        flash('error', $msg);
        $back = parse_url($_SERVER['HTTP_REFERER'] ?? '', PHP_URL_PATH) ?: '/';
        $q = parse_url($_SERVER['HTTP_REFERER'] ?? '', PHP_URL_QUERY);
        redirect($back . ($q ? '?' . $q : ''));
    }
    http_response_code(500);
    render('error', ['message' => $msg], 'Error');
}

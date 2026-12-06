<?php
/**
 * Route handlers. Each function is named route_<handler> (see index.php).
 */
declare(strict_types=1);

// ------------------------------------------------------------------ auth
function route_home(): void
{
    redirect(current_user_id() ? '/map' : '/login');
}

function route_login_form(): void
{
    if (current_user_id()) {
        redirect('/map');
    }
    render('login', [], 'Bait & Tackle — Log in');
}

function route_login(): void
{
    // Simple brute-force brake: 5 failures locks this session for 60 seconds.
    $fails = $_SESSION['login_fails'] ?? ['n' => 0, 't' => 0];
    if ($fails['n'] >= 5 && time() - $fails['t'] < 60) {
        flash('error', 'Too many failed attempts. Wait a minute and try again.');
        redirect('/login');
    }

    $name = post_str('displayName', 20);
    $pw = $_POST['password'] ?? '';
    $st = db()->prepare('SELECT userID, password FROM `user` WHERE displayName = ?');
    $st->execute([$name]);
    $row = $st->fetch();

    // Always run password_verify so response time doesn't reveal whether the name exists.
    $hash = $row['password'] ?? '$2y$10$GoML1r2Nbp/WmldDtM07Gu43lMDNoJGOpFTyELlkbasohgy46gQda';
    $ok = is_string($pw) && password_verify($pw, $hash) && $row !== false;

    if (!$ok) {
        $_SESSION['login_fails'] = ['n' => $fails['n'] + 1, 't' => time()];
        usleep(300000);
        flash('error', 'Wrong username or password.');
        redirect('/login');
    }
    if (password_needs_rehash($row['password'], PASSWORD_DEFAULT)) {
        db()->prepare('UPDATE `user` SET password = ? WHERE userID = ?')
            ->execute([password_hash($pw, PASSWORD_DEFAULT), $row['userID']]);
    }
    unset($_SESSION['login_fails']);
    login_user((int)$row['userID']);
    redirect('/map');
}

function route_register_form(): void
{
    if (current_user_id()) {
        redirect('/map');
    }
    render('register', [], 'Bait & Tackle — New player');
}

function route_register(): void
{
    try {
        $name = validate_display_name(post_str('displayName', 40));
        $pw = is_string($_POST['password'] ?? null) ? $_POST['password'] : '';
        validate_password($pw);
        if ($pw !== ($_POST['password2'] ?? '')) {
            throw new GameError('The two passwords do not match.');
        }
        $uid = register_user($name, $pw);
    } catch (Throwable $e) {
        flash('error', friendly_error($e));
        redirect('/register');
    }
    login_user($uid);
    flash('ok', 'Welcome! Pick a fishing spot and catch your first fish: a Minnow.');
    redirect('/map');
}

function route_logout(): void
{
    logout_user();
    redirect('/login');
}

// ------------------------------------------------------------- fishing
function route_map(): void
{
    $uid = require_login();
    render('map', ['wins' => user_wins($uid), 'progress' => (int)current_user()['catchProgress']], 'World Map');
}

function route_fishing(): void
{
    $uid = require_login();
    $slug = get_str('t');
    if (!isset(TERRITORIES[$slug])) {
        redirect('/map');
    }
    if (!territory_unlocked($slug, user_wins($uid))) {
        flash('error', 'Win ' . TERRITORIES[$slug]['wins'] . ' battles to unlock ' . TERRITORIES[$slug]['name'] . '.');
        redirect('/map');
    }
    render('fishing', ['slug' => $slug, 'territory' => TERRITORIES[$slug]], TERRITORIES[$slug]['name']);
}

function route_api_cast(): void
{
    $uid = require_login();
    $slug = (string)(json_body()['territory'] ?? '');
    if (!territory_unlocked($slug, user_wins($uid))) {
        json_out(['error' => 'You cannot fish there yet.'], 403);
    }
    if ((int)current_user()['fishCount'] >= MAX_FISH) {
        json_out(['error' => 'Your fishbowl is full (10/10). Release a fish first.'], 400);
    }
    // The server decides which fish swim past (weighted by rarity) and remembers them,
    // so the player can only catch a fish that was really spawned for this cast.
    // 'p' = catchProgress: only fish this player may catch yet are spawned. It can only
    // change by catching, which ends the cast, so it's safe to remember for the cast.
    $_SESSION['cast'] = ['t' => $slug, 'p' => (int)current_user()['catchProgress'], 'fish' => [],
                         'next' => 1, 'lastSpawn' => microtime(true)];
    $fish = [];
    for ($i = 0; $i < 3; $i++) {
        $fish[] = spawn_cast_fish($_SESSION['cast']);
    }
    json_out(['fish' => $fish]);
}

/** Another fish swims into view while the line is in the water. */
function route_api_spawn(): void
{
    require_login();
    if (!isset($_SESSION['cast'])) {
        json_out(['error' => 'Cast your line first.'], 400);
    }
    $now = microtime(true);
    if ($now - $_SESSION['cast']['lastSpawn'] < 0.8) {
        json_out(['error' => 'Slow down.'], 429);
    }
    $_SESSION['cast']['lastSpawn'] = $now;
    json_out(['fish' => spawn_cast_fish($_SESSION['cast'])]);
}

/** Roll a fish for the current cast and remember it (only the most recent 20). */
function spawn_cast_fish(array &$cast): array
{
    $id = $cast['next']++;
    $type = roll_fish_type($cast['t'], $cast['p']);
    $cast['fish'][$id] = $type;
    $cast['fish'] = array_slice($cast['fish'], -20, null, true);
    return ['id' => $id, 'type' => $type, 'img' => fish_img($type)];
}

function route_api_catch(): void
{
    $uid = require_login();
    $cast = $_SESSION['cast'] ?? null;
    unset($_SESSION['cast']);
    if (!$cast) {
        json_out(['error' => 'Cast your line first.'], 400);
    }
    $id = (int)(json_body()['id'] ?? 0);
    $type = $cast['fish'][$id] ?? null;
    if ($type === null) {
        json_out(['missed' => 'The fish got away!']);
    }
    $fish = catch_fish($uid, $type);
    $fish['count'] = (int)current_user()['fishCount'] + 1;
    json_out(['fish' => $fish]);
}

// ------------------------------------------------------------ fishbowl
function fishbowl_filters(): array
{
    return [
        'q'      => get_str('q', 30),
        'rarity' => in_array(get_str('rarity'), RARITIES, true) ? get_str('rarity') : '',
        'sort'   => in_array(get_str('sort'), ['newest', 'name', 'type', 'health'], true) ? get_str('sort') : 'newest',
        'dir'    => get_str('dir') === 'asc' ? 'asc' : 'desc',
    ];
}

function route_fishbowl(): void
{
    $uid = require_login();
    $f = fishbowl_filters();
    $fish = list_fish($uid, $f['q'], $f['rarity'], $f['sort'], $f['dir']);

    // Combine partners come from the whole bowl, not just the fish the search shows.
    $all = ($f['q'] === '' && $f['rarity'] === '') ? $fish : list_fish($uid);
    $battling = battling_fish_ids();
    $progress = (int)current_user()['catchProgress'];
    $ready = array_filter($all, fn($x) => combine_blocker($x, $battling, $progress) === null);
    foreach ($fish as &$x) {
        $x['combineBlocker'] = combine_blocker($x, $battling, $progress);
        $x['partners'] = $x['combineBlocker'] !== null ? [] : array_values(array_filter($ready,
            fn($p) => $p['fishType'] === $x['fishType'] && $p['fishID'] !== $x['fishID']));
    }
    unset($x);

    render('fishbowl', ['fish' => $fish, 'filters' => $f, 'total' => (int)current_user()['fishCount'],
                        'restWait' => rest_wait(current_user()['lastRestAt']),
                        'openID' => (int)get_str('open', 10)], 'Fishbowl');
}

/** IDs of the player's fish in the battle that's in progress (empty if none). */
function battling_fish_ids(): array
{
    $b = $_SESSION['battle'] ?? null;
    if (!$b || $b['over']) {
        return [];
    }
    return array_map(fn($f) => (int)$f['fishID'], $b['me']['fish']);
}

function route_fish_combine(): void
{
    $uid = require_login();
    $new = combine_fish($uid, [post_int('fishID'), post_int('partnerID')], battling_fish_ids());
    flash('ok', 'Your fish combined into a ' . $new['fishType'] . '! Give it a name below.');
    redirect('/fishbowl?open=' . $new['fishID']);
}

function route_fish_rest(): void
{
    $uid = require_login();
    if (!empty($_SESSION['battle']) && !$_SESSION['battle']['over']) {
        throw new GameError("You can't rest in the middle of a battle.");
    }
    $n = rest_fish($uid);
    flash('ok', "Your fish rested at the reef. $n fish are back to full health.");
    redirect('/fishbowl');
}

function route_fish_rename(): void
{
    $uid = require_login();
    rename_fish($uid, post_int('fishID'), post_str('nickname', 60));
    flash('ok', 'Renamed!');
    redirect('/fishbowl');
}

function route_fish_release(): void
{
    $uid = require_login();
    $name = release_fish($uid, post_int('fishID'));
    flash('ok', "$name swam back into the ocean.");
    redirect('/fishbowl');
}

function route_fish_export(): void
{
    $uid = require_login();
    $f = fishbowl_filters();
    $rows = list_fish($uid, $f['q'], $f['rarity'], $f['sort'], $f['dir']);
    $user = current_user();
    $stamp = date('Y-m-d');

    $out = array_map(fn($r) => [
        'fishID'      => $r['fishID'],
        'nickname'    => $r['nickname'],
        'fishType'    => $r['fishType'],
        'rarity'      => $r['rarity'],
        'healthScore' => $r['healthScore'],
        'maxHealth'   => $r['maxHealth'],
        'school'      => $r['schoolName'],
        'moves'       => $r['moves'] ? explode(', ', $r['moves']) : [],
    ], $rows);

    header('Cache-Control: no-store');
    if (get_str('format') === 'json') {
        header('Content-Type: application/json; charset=utf-8');
        header("Content-Disposition: attachment; filename=\"fishbowl-$stamp.json\"");
        echo json_encode([
            'player'     => $user['displayName'],
            'exportedAt' => date(DATE_ATOM),
            'filters'    => $f,
            'fish'       => $out,
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
        exit;
    }

    header('Content-Type: text/csv; charset=utf-8');
    header("Content-Disposition: attachment; filename=\"fishbowl-$stamp.csv\"");
    $fh = fopen('php://output', 'w');
    fputcsv($fh, ['fishID', 'nickname', 'fishType', 'rarity', 'healthScore', 'maxHealth', 'school', 'moves']);
    // Neutralise spreadsheet formulas in user-typed text (CSV injection).
    $safe = fn($v) => is_string($v) && preg_match('/^[=+\-@\t\r]/', $v) ? "'" . $v : $v;
    foreach ($out as $r) {
        $r['moves'] = implode('; ', $r['moves']);
        fputcsv($fh, array_map($safe, array_values($r)));
    }
    fclose($fh);
    exit;
}

// ------------------------------------------------------------- schools
function route_schools(): void
{
    $uid = require_login();
    render('schools', ['schools' => list_schools($uid), 'free' => unassigned_fish($uid)], 'Schools');
}

function route_school_create(): void
{
    $uid = require_login();
    $ids = array_filter((array)($_POST['fish'] ?? []), fn($v) => is_string($v) && ctype_digit($v));
    $name = post_str('schoolName', 60);
    tx(fn(PDO $pdo) => create_school($pdo, $uid, $name, $ids));
    flash('ok', 'School created!');
    redirect('/schools');
}

function route_school_rename(): void
{
    $uid = require_login();
    rename_school($uid, post_int('schoolID'), post_str('schoolName', 60));
    flash('ok', 'School renamed.');
    redirect('/schools');
}

function route_school_add(): void
{
    $uid = require_login();
    tx(fn(PDO $pdo) => add_to_school($pdo, $uid, post_int('schoolID'), post_int('fishID')));
    flash('ok', 'Fish added to the school.');
    redirect('/schools');
}

function route_school_remove(): void
{
    $uid = require_login();
    remove_from_school($uid, post_int('schoolID'), post_int('fishID'));
    flash('ok', 'Fish removed from the school.');
    redirect('/schools');
}

function route_school_delete(): void
{
    $uid = require_login();
    delete_school($uid, post_int('schoolID'));
    flash('ok', 'School disbanded. Its fish are still in your fishbowl.');
    redirect('/schools');
}

// -------------------------------------------------------------- battle
function route_battle_pick(): void
{
    $uid = require_login();
    if (!empty($_SESSION['battle']) && !$_SESSION['battle']['over']) {
        redirect('/battle/arena');
    }
    $q = get_str('q', 30);
    $sort = in_array(get_str('sort'), ['power', 'name', 'size'], true) ? get_str('sort') : 'power';
    render('battle_pick', [
        'mine'   => list_schools($uid),
        'rivals' => rival_schools($uid, $q, $sort),
        'q'      => $q,
        'sort'   => $sort,
    ], 'Battle');
}

function route_battle_start(): void
{
    $uid = require_login();
    if (!empty($_SESSION['battle']) && !$_SESSION['battle']['over']) {
        redirect('/battle/arena');
    }
    $mine = load_school_for_battle($uid, post_int('mySchool'));
    if (!$mine) {
        throw new GameError('Pick one of your schools.');
    }
    if (!preg_match('/^(\d+):(\d+)$/', post_str('rival', 30), $m) || (int)$m[1] === $uid) {
        throw new GameError('Pick a rival school.');
    }
    $foe = load_school_for_battle((int)$m[1], (int)$m[2]);
    if (!$foe) {
        throw new GameError('That rival school no longer exists.');
    }
    $_SESSION['battle'] = [
        'me' => $mine, 'foe' => $foe, 'turn' => 1, 'over' => false, 'won' => null,
        'log' => ["{$foe['player']} wants to battle with {$foe['schoolName']}!"], 'saved' => false,
    ];
    redirect('/battle/arena');
}

function route_battle_arena(): void
{
    require_login();
    if (empty($_SESSION['battle'])) {
        redirect('/battle');
    }
    render('battle_arena', ['state' => battle_public_state($_SESSION['battle'])], 'Battle!');
}

function finish_and_save(int $uid): array
{
    $b = &$_SESSION['battle'];
    $extra = [];
    if ($b['over'] && !$b['saved']) {
        $b['saved'] = true;
        $winsBefore = user_wins($uid);
        try {
            record_battle($b);
            if ($b['won']) {
                $extra[] = 'Your fish each gained +1 max HP.';
                foreach (TERRITORIES as $t) {
                    if ($t['wins'] === $winsBefore + 1) {
                        $extra[] = "New fishing spot unlocked: {$t['name']}!";
                    }
                }
            }
        } catch (Throwable $e) {
            $extra[] = friendly_error($e);
        }
    }
    return $extra;
}

function route_api_battle_turn(): void
{
    $uid = require_login();
    if (empty($_SESSION['battle'])) {
        json_out(['error' => 'No battle in progress.'], 400);
    }
    $action = (string)(json_body()['action'] ?? '');
    battle_turn($_SESSION['battle'], $action);
    persist_battle_damage($_SESSION['battle'], $uid);   // wounds are permanent; 0 HP = dead
    battle_advance($_SESSION['battle']);
    $extra = finish_and_save($uid);
    $_SESSION['battle']['log'] = array_merge($_SESSION['battle']['log'], $extra);
    json_out(['state' => battle_public_state($_SESSION['battle'])]);
}

function route_battle_forfeit(): void
{
    $uid = require_login();
    if (!empty($_SESSION['battle']) && !$_SESSION['battle']['over']) {
        $_SESSION['battle']['over'] = true;
        $_SESSION['battle']['won'] = false;
        finish_and_save($uid);
        flash('ok', 'You fled the battle. It counts as a loss.');
    }
    unset($_SESSION['battle']);
    redirect('/history');
}

function route_battle_finish(): void
{
    require_login();
    unset($_SESSION['battle']);
    redirect('/history');
}

function route_history(): void
{
    $uid = require_login();
    $result = in_array(get_str('result'), ['win', 'loss'], true) ? get_str('result') : '';
    $sort = get_str('sort') === 'asc' ? 'asc' : 'desc';
    render('history', ['rows' => battle_history($uid, $result, $sort), 'result' => $result,
                       'sort' => $sort, 'uid' => $uid], 'Battle history');
}

function route_leaderboard(): void
{
    require_login();
    $sorts = ['wins' => 'wins DESC, losses ASC', 'fish' => 'fishCount DESC', 'name' => 'displayName ASC'];
    $sort = array_key_exists(get_str('sort'), $sorts) ? get_str('sort') : 'wins';
    $rows = db()->query("SELECT displayName, fishCount, wins, losses FROM leaderboard
                         ORDER BY {$sorts[$sort]}, displayName LIMIT 100")->fetchAll();
    render('leaderboard', ['rows' => $rows, 'sort' => $sort], 'Leaderboard');
}

// ------------------------------------------------------------- account
function route_account(): void
{
    $uid = require_login();
    render('account', ['wins' => user_wins($uid)], 'Account');
}

function route_account_name(): void
{
    $uid = require_login();
    $name = validate_display_name(post_str('displayName', 40));
    db()->prepare('UPDATE `user` SET displayName = ? WHERE userID = ?')->execute([$name, $uid]);
    flash('ok', 'Username changed.');
    redirect('/account');
}

function route_account_password(): void
{
    $uid = require_login();
    if (!check_password($uid, (string)($_POST['current'] ?? ''))) {
        throw new GameError('Your current password is wrong.');
    }
    $pw = (string)($_POST['password'] ?? '');
    validate_password($pw);
    if ($pw !== ($_POST['password2'] ?? '')) {
        throw new GameError('The two new passwords do not match.');
    }
    db()->prepare('UPDATE `user` SET password = ? WHERE userID = ?')
        ->execute([password_hash($pw, PASSWORD_DEFAULT), $uid]);
    session_regenerate_id(true);
    flash('ok', 'Password changed.');
    redirect('/account');
}

function route_account_delete(): void
{
    $uid = require_login();
    if (!check_password($uid, (string)($_POST['password'] ?? ''))) {
        throw new GameError('Wrong password — account not deleted.');
    }
    delete_account($uid);
    logout_user();
    start_session();
    flash('ok', 'Your account and fish are gone. Thanks for playing!');
    redirect('/login');
}

// --------------------------------------------------------------- admin
function route_admin(): void
{
    require_admin();
    $q = get_str('q', 20);
    $sort = in_array(get_str('sort'), ['name', 'fish', 'wins', 'newest'], true) ? get_str('sort') : 'name';
    render('admin', ['players' => admin_players($q, $sort), 'q' => $q, 'sort' => $sort], 'Admin');
}

function route_admin_player(): void
{
    require_admin();
    $id = ctype_digit(get_str('id')) ? (int)get_str('id') : 0;
    $player = admin_player($id);
    if (!$player) {
        flash('error', 'Player not found.');
        redirect('/admin');
    }
    render('admin_player', ['player' => $player], 'Admin · ' . $player['displayName']);
}

function route_admin_rename(): void
{
    require_admin();
    admin_reset_name(post_int('userID'));
    flash('ok', 'Username reset.');
    redirect('/admin');
}

function route_admin_delete(): void
{
    $me = require_admin();
    $target = post_int('userID');
    if ($target === $me) {
        throw new GameError("You can't delete your own account from here.");
    }
    admin_delete_player($target);
    flash('ok', 'Player deleted.');
    redirect('/admin');
}

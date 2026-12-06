<?php
/**
 * Game rules and the queries that implement them.
 * Queries follow Milestone 2 where possible (comments mark them "M2").
 * Every query that touches player data is scoped by the logged-in userID,
 * which always comes from the session, never from the request.
 */
declare(strict_types=1);

const REST_COOLDOWN = 300;   // seconds between "rest" heals

// Per-type data that doesn't belong in the 3NF schema (rarity, catch odds, HP range).
// weight = relative chance of a bite; 'area' = the only territory a special fish lives in.
const FISH_TYPES = [
    // normal fish: every area
    'Minnow'            => ['rarity' => 'Common',   'hp' => [8, 12],  'weight' => 300],
    'Goldfish'          => ['rarity' => 'Common',   'hp' => [10, 14], 'weight' => 280],
    'Catfish'           => ['rarity' => 'Uncommon', 'hp' => [14, 18], 'weight' => 150],
    'Barracuda'         => ['rarity' => 'Uncommon', 'hp' => [16, 20], 'weight' => 120],
    'Tuna'              => ['rarity' => 'Rare',     'hp' => [20, 26], 'weight' => 60],
    'Swordfish'         => ['rarity' => 'Rare',     'hp' => [22, 28], 'weight' => 50],
    'Great White Shark' => ['rarity' => 'Rare',     'hp' => [30, 36], 'weight' => 25],
    // special fish: one area each
    'Bigfin Squid'      => ['rarity' => 'Special',  'hp' => [26, 32], 'weight' => 12, 'area' => 'big-squid-beach'],
    'Mermaid'           => ['rarity' => 'Special',  'hp' => [26, 32], 'weight' => 12, 'area' => 'siren-sea'],
    'Giant Clam'        => ['rarity' => 'Special',  'hp' => [32, 38], 'weight' => 12, 'area' => 'giant-clam-cove'],
    'Narwhal'           => ['rarity' => 'Special',  'hp' => [28, 34], 'weight' => 12, 'area' => 'narwhal-narrows'],
    // anywhere, extremely rare
    'Moby Dick'         => ['rarity' => 'Mythic',   'hp' => [50, 60], 'weight' => 2,  'area' => '*'],
];

const RARITIES = ['Common', 'Uncommon', 'Rare', 'Special', 'Mythic'];

// Fishing territories from the world map. Win battles to unlock more.
const TERRITORIES = [
    'big-squid-beach' => ['name' => 'Big Squid Beach', 'wins' => 0, 'special' => 'Bigfin Squid'],
    'siren-sea'       => ['name' => 'Siren Sea',       'wins' => 1, 'special' => 'Mermaid'],
    'giant-clam-cove' => ['name' => 'Giant Clam Cove', 'wins' => 3, 'special' => 'Giant Clam'],
    'narwhal-narrows' => ['name' => 'Narwhal Narrows', 'wins' => 5, 'special' => 'Narwhal'],
];

function fish_slug(string $type): string
{
    return strtolower(str_replace(' ', '-', $type));
}

function fish_img(string $type): string
{
    return '/static/img/fish/' . fish_slug($type) . '.png';
}

function rarity_of(string $type): string
{
    return FISH_TYPES[$type]['rarity'] ?? 'Common';
}

function types_with_rarity(string $rarity): array
{
    return array_keys(array_filter(FISH_TYPES, fn($t) => $t['rarity'] === $rarity));
}

// ---------------------------------------------------------------------
// Catch progression (order in recipes.php, progress in user.catchProgress)
// ---------------------------------------------------------------------

/** 1–7 for the main fish (Minnow = 1), null for special / mythic fish. */
function catch_rank(string $type): ?int
{
    $i = array_search($type, CATCH_ORDER, true);
    return $i === false ? null : $i + 1;
}

/** Has a player with this progress ever caught this type? (Only main fish are tracked.) */
function has_caught(int $progress, string $type): bool
{
    $rank = catch_rank($type);
    return $rank !== null && $rank <= $progress;
}

/** Main fish: the ones already caught plus the next. Special / mythic: only after all 7. */
function can_catch(int $progress, string $type): bool
{
    $rank = catch_rank($type);
    return $rank === null ? $progress >= count(CATCH_ORDER) : $rank <= $progress + 1;
}

/** The next main fish to catch, or null once all 7 are caught. */
function next_catch(int $progress): ?string
{
    return CATCH_ORDER[$progress] ?? null;
}

/**
 * Fish that can bite in a territory: every normal fish, its special fish, and Moby Dick.
 * With $progress, only the ones that player is allowed to catch yet.
 */
function territory_pool(string $slug, ?int $progress = null): array
{
    return array_values(array_filter(array_keys(FISH_TYPES), fn($t) =>
        (!isset(FISH_TYPES[$t]['area']) || FISH_TYPES[$t]['area'] === '*' || FISH_TYPES[$t]['area'] === $slug)
        && ($progress === null || can_catch($progress, $t))));
}

/** Chance (in %) of each fish in a territory, for the map legend. */
function territory_odds(string $slug, ?int $progress = null): array
{
    $pool = territory_pool($slug, $progress);
    $total = array_sum(array_map(fn($t) => FISH_TYPES[$t]['weight'], $pool));
    $odds = [];
    foreach ($pool as $t) {
        $odds[$t] = FISH_TYPES[$t]['weight'] * 100 / $total;
    }
    return $odds;
}

// ---------------------------------------------------------------------
// Players
// ---------------------------------------------------------------------
function user_wins(int $uid): int
{
    $st = db()->prepare('SELECT COUNT(*) FROM battle WHERE winnerUser = ?');
    $st->execute([$uid]);
    return (int)$st->fetchColumn();
}

function territory_unlocked(string $slug, int $wins): bool
{
    return isset(TERRITORIES[$slug]) && $wins >= TERRITORIES[$slug]['wins'];
}

/** Create a player. They start with no fish and catchProgress 0 (their first catch is a Minnow). */
function register_user(string $displayName, string $password): int
{
    // M2 "Create user" (userID is AUTO_INCREMENT; fishCount and catchProgress start at 0)
    $pdo = db();
    $pdo->prepare('INSERT INTO `user` (displayName, password, fishCount) VALUES (?, ?, 0)')
        ->execute([$displayName, password_hash($password, PASSWORD_DEFAULT)]);
    return (int)$pdo->lastInsertId();
}

// ---------------------------------------------------------------------
// Fish
// ---------------------------------------------------------------------

/** Pick a fish type for a territory, weighted by rarity, from the fish this player may catch. */
function roll_fish_type(string $territory, int $progress): string
{
    $pool = territory_pool($territory, $progress);
    $r = random_int(1, array_sum(array_map(fn($t) => FISH_TYPES[$t]['weight'], $pool)));
    foreach ($pool as $t) {
        $r -= FISH_TYPES[$t]['weight'];
        if ($r <= 0) {
            return $t;
        }
    }
    return $pool[0];
}

/**
 * M2 "Automatically runs when a fish is caught": fish + owns (+ acts).
 * Call inside tx(). Locks the player's row first so two simultaneous
 * catches can't both squeeze past the 10-fish limit.
 */
function add_fish(PDO $pdo, int $uid, string $type): array
{
    $st = $pdo->prepare('SELECT fishCount FROM `user` WHERE userID = ? FOR UPDATE');
    $st->execute([$uid]);
    $count = $st->fetchColumn();
    if ($count === false) {
        throw new GameError('Account not found.');
    }
    if ((int)$count >= MAX_FISH) {
        throw new GameError('Your fishbowl is full (' . MAX_FISH . '/' . MAX_FISH . '). Release a fish first.');
    }

    [$lo, $hi] = FISH_TYPES[$type]['hp'];
    $hp = random_int($lo, $hi);
    $pdo->prepare('INSERT INTO fish (nickname, healthScore, maxHealth, fishType) VALUES (?, ?, ?, ?)')
        ->execute([$type, $hp, $hp, $type]);
    $fishID = (int)$pdo->lastInsertId();
    $pdo->prepare('INSERT INTO owns (fishID, userID) VALUES (?, ?)')->execute([$fishID, $uid]);

    // Every fish learns its strike and guard moves. Special fish always know
    // their special move; normal fish have a 50% chance.
    $st = $pdo->prepare('SELECT moveName, attack, defense FROM moves WHERE fishType = ?');
    $st->execute([$type]);
    $isSpecialFish = in_array(rarity_of($type), ['Special', 'Mythic'], true);
    $ins = $pdo->prepare('INSERT INTO acts (fishID, moveName, fishType) VALUES (?, ?, ?)');
    $learned = [];
    foreach ($st->fetchAll() as $m) {
        $isSpecialMove = $m['attack'] > 0 && $m['defense'] > 0;
        if (!$isSpecialMove || $isSpecialFish || random_int(0, 1) === 1) {
            $ins->execute([$fishID, $m['moveName'], $type]);
            $learned[] = $m['moveName'];
        }
    }

    return ['fishID' => $fishID, 'nickname' => $type, 'fishType' => $type, 'healthScore' => $hp,
            'maxHealth' => $hp, 'rarity' => rarity_of($type), 'moves' => $learned, 'img' => fish_img($type)];
}

/**
 * A player catches a fish: the fish is saved, and if it's the next fish in the
 * catch order the player's catchProgress goes up by one, in the same transaction.
 * Returns the fish (add_fish() shape) plus 'unlocked' = the newly catchable fish
 * type(s), if this catch unlocked any.
 */
function catch_fish(int $uid, string $type): array
{
    return tx(function (PDO $pdo) use ($uid, $type) {
        $st = $pdo->prepare('SELECT catchProgress FROM `user` WHERE userID = ? FOR UPDATE');
        $st->execute([$uid]);
        $progress = (int)$st->fetchColumn();
        if (!can_catch($progress, $type)) {
            throw new GameError("You can't catch a $type yet.");
        }
        $fish = add_fish($pdo, $uid, $type);
        $fish['unlocked'] = [];
        if (catch_rank($type) === $progress + 1) {
            // The WHERE re-checks the old value, so a progress step can never be skipped or repeated.
            $pdo->prepare('UPDATE `user` SET catchProgress = catchProgress + 1 WHERE userID = ? AND catchProgress = ?')
                ->execute([$uid, $progress]);
            $next = next_catch($progress + 1);
            $fish['unlocked'] = $next !== null ? [$next] : ['special fish'];
        }
        return $fish;
    });
}

/** Search / filter / sort the player's fish. Inputs are whitelisted or bound. */
function list_fish(int $uid, string $q = '', string $rarity = '', string $sort = 'newest', string $dir = 'desc'): array
{
    $sortCols = ['newest' => 'f.fishID', 'name' => 'f.nickname', 'type' => 'f.fishType', 'health' => 'f.healthScore'];
    $orderBy = $sortCols[$sort] ?? 'f.fishID';
    $dirSql = strtolower($dir) === 'asc' ? 'ASC' : 'DESC';

    $where = ['o.userID = ?'];
    $args = [$uid];
    if ($q !== '') {
        $where[] = '(f.nickname LIKE ? OR f.fishType LIKE ? OR s.schoolName LIKE ?)';
        $like = like_escape($q);
        array_push($args, $like, $like, $like);
    }
    if (in_array($rarity, RARITIES, true)) {
        $types = types_with_rarity($rarity);
        $where[] = 'f.fishType IN (' . implode(',', array_fill(0, count($types), '?')) . ')';
        array_push($args, ...$types);
    }

    // Extends M2 "SELECT f.fishID, f.fishType, f.healthScore FROM owns o JOIN fish f ..."
    $sql = "SELECT f.fishID, f.nickname, f.fishType, f.healthScore, f.maxHealth,
                   s.schoolID, s.schoolName,
                   GROUP_CONCAT(a.moveName ORDER BY m.attack, a.moveName SEPARATOR ', ') AS moves
            FROM owns o
            JOIN fish f            ON f.fishID = o.fishID
            LEFT JOIN in_school i  ON i.fishID = f.fishID
            LEFT JOIN school s     ON s.schoolID = i.schoolID AND s.userID = i.userID
            LEFT JOIN acts a       ON a.fishID = f.fishID
            LEFT JOIN moves m      ON m.moveName = a.moveName
            WHERE " . implode(' AND ', $where) . "
            GROUP BY f.fishID, f.nickname, f.fishType, f.healthScore, f.maxHealth, s.schoolID, s.schoolName
            ORDER BY $orderBy $dirSql, f.fishID DESC";
    $st = db()->prepare($sql);
    $st->execute($args);
    $rows = $st->fetchAll();
    foreach ($rows as &$r) {
        $r['rarity'] = rarity_of($r['fishType']);
        $r['img'] = fish_img($r['fishType']);
    }
    return $rows;
}

function rename_fish(int $uid, int $fishID, string $name): void
{
    $name = clean_name($name, 'Fish name');
    // Joining owns on the session's userID makes it impossible to rename someone else's fish.
    $st = db()->prepare('UPDATE fish f JOIN owns o ON o.fishID = f.fishID
                         SET f.nickname = ? WHERE f.fishID = ? AND o.userID = ?');
    $st->execute([$name, $fishID, $uid]);
    if ($st->rowCount() === 0 && !owns_fish($uid, $fishID)) {
        throw new GameError('Fish not found.');
    }
}

function owns_fish(int $uid, int $fishID): bool
{
    // M2 "SELECT userID FROM owns WHERE fishID = ?"
    $st = db()->prepare('SELECT userID FROM owns WHERE fishID = ?');
    $st->execute([$fishID]);
    return (int)$st->fetchColumn() === $uid;
}

/**
 * M2 "Automatically runs when a fish dies" — also used for releasing.
 * Call inside tx(). If the fish's school is now empty it is deleted too
 * (M2 "Delete school (triggered by no more fish in school)").
 * Returns the fish's name, or null if $uid doesn't own it.
 */
function kill_fish(PDO $pdo, int $uid, int $fishID): ?string
{
    $st = $pdo->prepare('SELECT f.nickname, i.schoolID
                         FROM owns o JOIN fish f ON f.fishID = o.fishID
                         LEFT JOIN in_school i ON i.fishID = f.fishID
                         WHERE o.fishID = ? AND o.userID = ? FOR UPDATE');
    $st->execute([$fishID, $uid]);
    $fish = $st->fetch();
    if (!$fish) {
        return null;
    }
    $pdo->prepare('DELETE FROM in_school WHERE fishID = ?')->execute([$fishID]);
    $pdo->prepare('DELETE FROM acts WHERE fishID = ?')->execute([$fishID]);
    $pdo->prepare('DELETE FROM owns WHERE fishID = ? AND userID = ?')->execute([$fishID, $uid]);  // fires fishCount trigger
    $pdo->prepare('DELETE FROM fish WHERE fishID = ?')->execute([$fishID]);
    if ($fish['schoolID'] !== null) {
        delete_school_if_empty($pdo, $uid, (int)$fish['schoolID']);
    }
    return $fish['nickname'];
}

/** Release a fish back into the ocean. */
function release_fish(int $uid, int $fishID): string
{
    $name = tx(fn(PDO $pdo) => kill_fish($pdo, $uid, $fishID));
    if ($name === null) {
        throw new GameError('Fish not found.');
    }
    return $name;
}

/**
 * Why a fish can't be used in a combine right now, or null if it can.
 * $f needs fishID, fishType, healthScore, maxHealth and schoolID (null = no school),
 * as returned by list_fish(). $battling = fish IDs in the player's current battle.
 * $progress = the player's catchProgress: you can only combine into a fish you've caught.
 */
function combine_blocker(array $f, array $battling, int $progress): ?string
{
    if (!isset(COMBINE_RECIPES[$f['fishType']])) {
        return in_array(rarity_of($f['fishType']), ['Special', 'Mythic'], true)
            ? 'Special fish can\'t be combined.'
            : "A {$f['fishType']} is already the biggest fish. It can't be combined.";
    }
    $into = COMBINE_RECIPES[$f['fishType']];
    if (!has_caught($progress, $into)) {
        return "Catch a $into first. You can only combine into fish you've already caught.";
    }
    if (in_array((int)$f['fishID'], $battling, true)) {
        return "{$f['nickname']} is in a battle right now.";
    }
    if ($f['schoolID'] !== null) {
        return "{$f['nickname']} is in a school. Remove it from the school first.";
    }
    if ((int)$f['healthScore'] < (int)$f['maxHealth']) {
        return "{$f['nickname']} must be at full health. Rest at the reef first.";
    }
    return null;
}

/**
 * Combine two of the player's fish of the same type into one fish of the next
 * type (recipes in recipes.php). The two fish are deleted and the new fish is
 * created exactly like a caught fish (default name, random HP, moves), all in
 * one transaction. Returns the new fish (same shape as add_fish()).
 */
function combine_fish(int $uid, array $fishIDs, array $battling = []): array
{
    $fishIDs = array_values(array_unique(array_map('intval', $fishIDs)));
    if (count($fishIDs) !== COMBINE_COUNT) {
        throw new GameError('Pick ' . COMBINE_COUNT . ' different fish to combine.');
    }
    return tx(function (PDO $pdo) use ($uid, $fishIDs, $battling) {
        // Lock the player row first (same order as add_fish / create_school), then the fish,
        // so two tabs can't combine, school or release the same fish at once.
        $st = $pdo->prepare('SELECT catchProgress FROM `user` WHERE userID = ? FOR UPDATE');
        $st->execute([$uid]);
        $progress = (int)$st->fetchColumn();
        $in = implode(',', array_fill(0, count($fishIDs), '?'));
        $st = $pdo->prepare("SELECT f.fishID, f.nickname, f.fishType, f.healthScore, f.maxHealth, i.schoolID
                             FROM owns o
                             JOIN fish f           ON f.fishID = o.fishID
                             LEFT JOIN in_school i ON i.fishID = f.fishID
                             WHERE o.userID = ? AND f.fishID IN ($in)
                             FOR UPDATE");
        $st->execute([$uid, ...$fishIDs]);
        $rows = $st->fetchAll();
        if (count($rows) !== count($fishIDs)) {
            throw new GameError('Fish not found.');
        }
        $type = $rows[0]['fishType'];
        foreach ($rows as $r) {
            if ($r['fishType'] !== $type) {
                throw new GameError('Only fish of the same type can be combined.');
            }
            if (($why = combine_blocker($r, $battling, $progress)) !== null) {
                throw new GameError($why);
            }
        }
        foreach ($rows as $r) {
            kill_fish($pdo, $uid, (int)$r['fishID']);   // acts, owns (fishCount trigger), fish
        }
        return add_fish($pdo, $uid, COMBINE_RECIPES[$type]);
    });
}

/** Seconds until the player may rest again (0 = now). */
function rest_wait(?string $lastRestAt): int
{
    if ($lastRestAt === null) {
        return 0;
    }
    $since = time() - (new DateTime($lastRestAt, new DateTimeZone('UTC')))->getTimestamp();
    return max(0, REST_COOLDOWN - $since);
}

/** Rest at the reef: every fish the player owns is restored to full health. */
function rest_fish(int $uid): int
{
    return tx(function (PDO $pdo) use ($uid) {
        // Claim the cooldown atomically, so two tabs can't both rest.
        $st = $pdo->prepare('UPDATE `user` SET lastRestAt = UTC_TIMESTAMP()
                             WHERE userID = ? AND (lastRestAt IS NULL
                               OR lastRestAt <= UTC_TIMESTAMP() - INTERVAL ' . REST_COOLDOWN . ' SECOND)');
        $st->execute([$uid]);
        if ($st->rowCount() === 0) {
            throw new GameError('Your fish are still resting. Try again in a few minutes.');
        }
        // M2 "Directly restore a fish's health" — for every fish the player owns
        $st = $pdo->prepare('UPDATE fish f JOIN owns o ON o.fishID = f.fishID
                             SET f.healthScore = f.maxHealth WHERE o.userID = ?');
        $st->execute([$uid]);
        return $st->rowCount();
    });
}

// ---------------------------------------------------------------------
// Schools
// ---------------------------------------------------------------------
function list_schools(int $uid): array
{
    // M2 "SELECT schoolID, schoolName FROM school WHERE userID = ? ORDER BY schoolID" + W/L from fights
    $st = db()->prepare(
        "SELECT s.schoolID, s.schoolName,
                (SELECT COUNT(*) FROM fights fi JOIN battle b ON b.battleID = fi.battleID
                  WHERE fi.schoolID = s.schoolID AND fi.userID = s.userID
                    AND b.winnerUser = s.userID AND b.winnerSchool = s.schoolID) AS wins,
                (SELECT COUNT(*) FROM fights fi JOIN battle b ON b.battleID = fi.battleID
                  WHERE fi.schoolID = s.schoolID AND fi.userID = s.userID
                    AND b.loserUser = s.userID AND b.loserSchool = s.schoolID) AS losses
         FROM school s WHERE s.userID = ? ORDER BY s.schoolID");
    $st->execute([$uid]);
    $schools = $st->fetchAll();

    // M2 "display fish in school in inventory and battle"
    $fishSt = db()->prepare('SELECT f.fishID, f.nickname, f.fishType, f.healthScore, f.maxHealth
                             FROM in_school ins JOIN fish f ON ins.fishID = f.fishID
                             WHERE ins.userID = ? AND ins.schoolID = ? ORDER BY f.fishID');
    foreach ($schools as &$s) {
        $fishSt->execute([$uid, $s['schoolID']]);
        $s['fish'] = $fishSt->fetchAll();
    }
    return $schools;
}

function unassigned_fish(int $uid): array
{
    $st = db()->prepare('SELECT f.fishID, f.nickname, f.fishType, f.healthScore, f.maxHealth
                         FROM owns o JOIN fish f ON f.fishID = o.fishID
                         LEFT JOIN in_school i ON i.fishID = f.fishID
                         WHERE o.userID = ? AND i.fishID IS NULL ORDER BY f.fishID');
    $st->execute([$uid]);
    return $st->fetchAll();
}

/** Create a school with 1–5 of the player's unassigned fish. Call inside tx(). */
function create_school(PDO $pdo, int $uid, string $name, array $fishIDs): int
{
    $name = clean_name($name, 'School name');
    $fishIDs = array_values(array_unique(array_map('intval', $fishIDs)));
    if (count($fishIDs) < 1 || count($fishIDs) > MAX_SCHOOL_FISH) {
        throw new GameError('Pick between 1 and ' . MAX_SCHOOL_FISH . ' fish for a school.');
    }
    // Lock the player row: serialises discriminator allocation per player.
    $pdo->prepare('SELECT userID FROM `user` WHERE userID = ? FOR UPDATE')->execute([$uid]);

    // M2's "COALESCE(MAX(schoolID), 0) + 1", but never reusing a number that
    // appears in battle history (so old battles don't point at a new school).
    $st = $pdo->prepare('SELECT GREATEST(
        COALESCE((SELECT MAX(schoolID)     FROM school WHERE userID = ?), 0),
        COALESCE((SELECT MAX(winnerSchool) FROM battle WHERE winnerUser = ?), 0),
        COALESCE((SELECT MAX(loserSchool)  FROM battle WHERE loserUser  = ?), 0)) + 1');
    $st->execute([$uid, $uid, $uid]);
    $schoolID = (int)$st->fetchColumn();

    // M2 "creating school"
    $pdo->prepare('INSERT INTO school (schoolID, userID, schoolName) VALUES (?, ?, ?)')
        ->execute([$schoolID, $uid, $name]);
    foreach ($fishIDs as $fid) {
        add_to_school($pdo, $uid, $schoolID, $fid);
    }
    return $schoolID;
}

function add_to_school(PDO $pdo, int $uid, int $schoolID, int $fishID): void
{
    $st = $pdo->prepare('SELECT schoolName FROM school WHERE schoolID = ? AND userID = ?');
    $st->execute([$schoolID, $uid]);
    if ($st->fetchColumn() === false) {
        throw new GameError('School not found.');
    }
    if (!owns_fish($uid, $fishID)) {
        throw new GameError('Fish not found.');
    }
    $st = $pdo->prepare('SELECT 1 FROM in_school WHERE fishID = ?');
    $st->execute([$fishID]);
    if ($st->fetchColumn()) {
        throw new GameError('That fish is already in a school. Remove it from that school first.');
    }
    // M2 "adding fish to school" (the trigger also checks ownership and the 5-fish limit)
    $pdo->prepare('INSERT INTO in_school (fishID, schoolID, userID) VALUES (?, ?, ?)')
        ->execute([$fishID, $schoolID, $uid]);
}

function remove_from_school(int $uid, int $schoolID, int $fishID): void
{
    tx(function (PDO $pdo) use ($uid, $schoolID, $fishID) {
        $st = $pdo->prepare('SELECT COUNT(*) FROM in_school WHERE schoolID = ? AND userID = ? FOR UPDATE');
        $st->execute([$schoolID, $uid]);
        if ((int)$st->fetchColumn() <= 1) {
            throw new GameError('A school needs at least one fish. Disband the school instead.');
        }
        // M2 "deleting fish from school"
        $st = $pdo->prepare('DELETE FROM in_school WHERE fishID = ? AND schoolID = ? AND userID = ?');
        $st->execute([$fishID, $schoolID, $uid]);
        if ($st->rowCount() === 0) {
            throw new GameError('That fish is not in this school.');
        }
    });
}

function rename_school(int $uid, int $schoolID, string $name): void
{
    $name = clean_name($name, 'School name');
    // M2 "UPDATE school SET schoolName = ? WHERE schoolID = ? AND userID = ?"
    db()->prepare('UPDATE school SET schoolName = ? WHERE schoolID = ? AND userID = ?')
        ->execute([$name, $schoolID, $uid]);
}

function delete_school(int $uid, int $schoolID): void
{
    tx(function (PDO $pdo) use ($uid, $schoolID) {
        // M2 "deleting school"
        $pdo->prepare('DELETE FROM in_school WHERE schoolID = ? AND userID = ?')->execute([$schoolID, $uid]);
        $st = $pdo->prepare('DELETE FROM school WHERE schoolID = ? AND userID = ?');  // cascades fights
        $st->execute([$schoolID, $uid]);
        if ($st->rowCount() === 0) {
            throw new GameError('School not found.');
        }
    });
}

function delete_school_if_empty(PDO $pdo, int $uid, int $schoolID): void
{
    $pdo->prepare('DELETE FROM school WHERE schoolID = ? AND userID = ?
                   AND NOT EXISTS (SELECT 1 FROM in_school WHERE schoolID = ? AND userID = ?)')
        ->execute([$schoolID, $uid, $schoolID, $uid]);
}

/** Load a school's fish and their moves for battle (any owner, read only). */
function load_school_for_battle(int $ownerID, int $schoolID): ?array
{
    $st = db()->prepare('SELECT s.schoolName, u.displayName FROM school s JOIN `user` u ON u.userID = s.userID
                         WHERE s.schoolID = ? AND s.userID = ?');
    $st->execute([$schoolID, $ownerID]);
    $school = $st->fetch();
    if (!$school) {
        return null;
    }
    // M2 fish-in-school query joined with M2 "SELECT m.moveName, m.attack, m.defense FROM acts a JOIN moves m ..."
    $st = db()->prepare('SELECT f.fishID, f.nickname, f.fishType, f.healthScore, f.maxHealth,
                                m.moveName, m.attack, m.defense
                         FROM in_school ins
                         JOIN fish f  ON ins.fishID = f.fishID
                         JOIN acts a  ON a.fishID = f.fishID
                         JOIN moves m ON m.moveName = a.moveName
                         WHERE ins.userID = ? AND ins.schoolID = ? AND f.healthScore > 0
                         ORDER BY f.fishID, m.attack, m.moveName');
    $st->execute([$ownerID, $schoolID]);
    $fish = [];
    foreach ($st->fetchAll() as $r) {
        $id = $r['fishID'];
        if (!isset($fish[$id])) {
            $fish[$id] = ['fishID' => $id, 'name' => $r['nickname'], 'type' => $r['fishType'],
                          'img' => fish_img($r['fishType']), 'maxHp' => $r['maxHealth'],
                          'hp' => $r['healthScore'], 'dbHp' => $r['healthScore'],
                          'shield' => 0, 'healUsed' => false, 'dead' => false, 'moves' => []];
        }
        $fish[$id]['moves'][] = ['name' => $r['moveName'], 'attack' => $r['attack'], 'defense' => $r['defense']];
    }
    if (!$fish) {
        return null;
    }
    return ['userID' => $ownerID, 'schoolID' => $schoolID, 'schoolName' => $school['schoolName'],
            'player' => $school['displayName'], 'fish' => array_values($fish), 'active' => 0];
}

/** Other players' schools to challenge, with optional name search. */
function rival_schools(int $uid, string $q = '', string $sort = 'power'): array
{
    $args = [$uid];
    $where = 's.userID <> ? AND u.isAdmin = 0';
    if ($q !== '') {
        $where .= ' AND (u.displayName LIKE ? OR s.schoolName LIKE ?)';
        $like = like_escape($q);
        array_push($args, $like, $like);
    }
    $order = ['power' => 'power ASC', 'name' => 'u.displayName ASC', 'size' => 'size DESC'][$sort] ?? 'power ASC';
    $st = db()->prepare("SELECT s.userID, s.schoolID, s.schoolName, u.displayName,
                                COUNT(f.fishID) AS size, SUM(f.healthScore) AS power,
                                GROUP_CONCAT(f.fishType ORDER BY f.fishID SEPARATOR '|') AS types
                         FROM school s
                         JOIN `user` u     ON u.userID = s.userID
                         JOIN in_school i  ON i.schoolID = s.schoolID AND i.userID = s.userID
                         JOIN fish f       ON f.fishID = i.fishID
                         WHERE $where
                         GROUP BY s.userID, s.schoolID, s.schoolName, u.displayName
                         ORDER BY $order, s.schoolName
                         LIMIT 50");
    $st->execute($args);
    return $st->fetchAll();
}

// ---------------------------------------------------------------------
// Battles. Turn state lives in the player's session. The challenger's
// fish take permanent damage (saved every turn) and die at 0 HP; the
// defending school fights at its current HP but isn't hurt, since its
// owner isn't there to play.
// ---------------------------------------------------------------------
function battle_public_state(array $b): array
{
    $side = fn(array $s) => [
        'player' => $s['player'], 'schoolName' => $s['schoolName'], 'active' => $s['active'],
        'fish' => array_map(fn($f) => [
            'name' => $f['name'], 'type' => $f['type'], 'img' => $f['img'], 'hp' => $f['hp'],
            'maxHp' => $f['maxHp'], 'shield' => $f['shield'], 'healUsed' => $f['healUsed'],
            'moves' => $f['moves'],
        ], $s['fish']),
    ];
    return ['turn' => $b['turn'], 'me' => $side($b['me']), 'foe' => $side($b['foe']),
            'over' => $b['over'], 'won' => $b['won'], 'log' => $b['log']];
}

function do_attack(array &$attacker, array &$defender, array $move, array &$log): void
{
    if ($move['attack'] > 0) {
        $raw = $move['attack'] + random_int(-1, 1);
        $blocked = min($defender['shield'], $raw);
        $dmg = max(1, $raw - $blocked);
        $defender['hp'] = max(0, $defender['hp'] - $dmg);
        $defender['shield'] = 0;
        $msg = "{$attacker['name']} used {$move['name']}! {$defender['name']} took {$dmg} damage";
        $log[] = $msg . ($blocked > 0 ? " ({$blocked} blocked)." : '.');
    }
    if ($move['defense'] > 0) {
        $attacker['shield'] = $move['defense'];
        $log[] = $move['attack'] > 0
            ? "{$attacker['name']} braces to block {$move['defense']}."
            : "{$attacker['name']} used {$move['name']} and will block {$move['defense']}.";
    }
}

function do_heal(array &$fish, array &$log): void
{
    $amount = max(2, (int)round($fish['maxHp'] * 0.4));
    $before = $fish['hp'];
    $fish['hp'] = min($fish['maxHp'], $fish['hp'] + $amount);
    $fish['healUsed'] = true;
    $log[] = "{$fish['name']} healed " . ($fish['hp'] - $before) . ' HP!';
}

/** The computer picks a move for the defending fish. */
function foe_choose(array $foe): array|string
{
    if (!$foe['healUsed'] && $foe['hp'] <= $foe['maxHp'] * 0.35 && random_int(1, 100) <= 70) {
        return 'heal';
    }
    $attacks = array_values(array_filter($foe['moves'], fn($m) => $m['attack'] > 0));
    $guards  = array_values(array_filter($foe['moves'], fn($m) => $m['attack'] === 0));
    if ($guards && $foe['shield'] === 0 && random_int(1, 100) <= 25) {
        return $guards[array_rand($guards)];
    }
    usort($attacks, fn($a, $b) => $b['attack'] <=> $a['attack']);
    return random_int(1, 100) <= 60 ? $attacks[0] : $attacks[array_rand($attacks)];
}

function next_alive(array $side): ?int
{
    foreach ($side['fish'] as $i => $f) {
        if ($f['hp'] > 0) {
            return $i;
        }
    }
    return null;
}

/** Resolve one turn. $action is a move name the active fish knows, or 'heal'. */
function battle_turn(array &$b, string $action): void
{
    if ($b['over']) {
        throw new GameError('This battle is already over.');
    }
    $log = [];
    $me  = &$b['me']['fish'][$b['me']['active']];
    $foe = &$b['foe']['fish'][$b['foe']['active']];

    if ($action === 'heal') {
        if ($me['healUsed']) {
            throw new GameError("{$me['name']} has already healed this battle.");
        }
        do_heal($me, $log);
    } else {
        $move = null;
        foreach ($me['moves'] as $m) {
            if ($m['name'] === $action) {
                $move = $m;
            }
        }
        if ($move === null) {
            throw new GameError("{$me['name']} doesn't know that move.");
        }
        do_attack($me, $foe, $move, $log);
    }

    if ($foe['hp'] <= 0) {
        $log[] = "{$foe['name']} fainted!";
    } else {
        $choice = foe_choose($foe);
        if ($choice === 'heal') {
            do_heal($foe, $log);
        } else {
            do_attack($foe, $me, $choice, $log);
        }
    }
    unset($me, $foe);
    $b['log'] = $log;
}

/** After a turn: switch in the next fish, and check whether the battle is over. */
function battle_advance(array &$b): void
{
    foreach (['me', 'foe'] as $side) {
        $next = next_alive($b[$side]);
        if ($next === null) {
            $b['over'] = true;
            $b['won'] = $side === 'foe';
        } elseif ($next !== $b[$side]['active']) {
            $b[$side]['active'] = $next;
            $who = $side === 'me' ? 'You send' : "{$b['foe']['player']} sends";
            $b['log'][] = "$who out {$b[$side]['fish'][$next]['name']}!";
        }
    }
    $b['turn']++;
    if ($b['over']) {
        $b['log'][] = $b['won'] ? 'You won the battle!' : 'You lost the battle...';
    }
}

/**
 * Save the challenger's HP changes from this turn (M2 "Fish takes damage" /
 * "Fish heals") and delete any fish that died (M2 "when a fish dies").
 */
function persist_battle_damage(array &$b, int $uid): void
{
    tx(function (PDO $pdo) use (&$b, $uid) {
        $damage = $pdo->prepare('UPDATE fish f JOIN owns o ON o.fishID = f.fishID
                                 SET f.healthScore = GREATEST(f.healthScore - ?, 0)
                                 WHERE f.fishID = ? AND o.userID = ?');
        $heal = $pdo->prepare('UPDATE fish f JOIN owns o ON o.fishID = f.fishID
                               SET f.healthScore = LEAST(f.healthScore + ?, f.maxHealth)
                               WHERE f.fishID = ? AND o.userID = ?');
        foreach ($b['me']['fish'] as &$f) {
            if ($f['dead'] || $f['hp'] === $f['dbHp']) {
                continue;
            }
            $delta = $f['hp'] - $f['dbHp'];
            ($delta < 0 ? $damage : $heal)->execute([abs($delta), $f['fishID'], $uid]);
            $f['dbHp'] = $f['hp'];
            if ($f['hp'] <= 0) {
                $f['dead'] = true;
                kill_fish($pdo, $uid, $f['fishID']);
                $b['log'][] = "{$f['name']} died and is gone forever...";
            }
        }
    });
}

/**
 * Save a finished battle: battle row + a fights row per school that still
 * exists (M2 "add to battle history log" / "record schools and users").
 * If the player wins, each surviving fish in their school gains +1 max HP.
 */
function record_battle(array $b): int
{
    return tx(function (PDO $pdo) use ($b) {
        $exists = $pdo->prepare('SELECT schoolName FROM school WHERE schoolID = ? AND userID = ?');
        $alive = [];
        foreach (['me', 'foe'] as $side) {
            $exists->execute([$b[$side]['schoolID'], $b[$side]['userID']]);
            $alive[$side] = $exists->fetchColumn() !== false;
        }
        [$w, $l] = $b['won'] ? ['me', 'foe'] : ['foe', 'me'];
        $pdo->prepare('INSERT INTO battle (winnerSchool, winnerUser, loserSchool, loserUser) VALUES (?, ?, ?, ?)')
            ->execute([$b[$w]['schoolID'], $b[$w]['userID'], $b[$l]['schoolID'], $b[$l]['userID']]);
        $battleID = (int)$pdo->lastInsertId();

        $fights = $pdo->prepare('INSERT INTO fights (schoolID, userID, battleID) VALUES (?, ?, ?)');
        foreach (['me', 'foe'] as $side) {
            if ($alive[$side]) {
                $fights->execute([$b[$side]['schoolID'], $b[$side]['userID'], $battleID]);
            }
        }
        if ($b['won'] && $alive['me']) {
            $pdo->prepare('UPDATE fish f
                           JOIN in_school i ON i.fishID = f.fishID
                           JOIN owns o      ON o.fishID = f.fishID AND o.userID = i.userID
                           SET f.maxHealth = LEAST(99, f.maxHealth + 1),
                               f.healthScore = LEAST(99, f.healthScore + 1)
                           WHERE i.schoolID = ? AND i.userID = ?')
                ->execute([$b['me']['schoolID'], $b['me']['userID']]);
        }
        return $battleID;
    });
}

/**
 * M2 "display all battle history log", changed to LEFT JOINs so battles
 * still show after a school is disbanded or a player deletes their account.
 */
function battle_history(int $uid, string $result = '', string $sort = 'desc'): array
{
    $where = '(b.winnerUser = ? OR b.loserUser = ?)';
    $args = [$uid, $uid];
    if ($result === 'win') {
        $where = 'b.winnerUser = ?';
        $args = [$uid];
    } elseif ($result === 'loss') {
        $where = 'b.loserUser = ?';
        $args = [$uid];
    }
    $dir = $sort === 'asc' ? 'ASC' : 'DESC';
    $st = db()->prepare("SELECT b.battleID, b.battledAt, b.winnerUser, b.loserUser,
                                winUser.displayName  AS winnerName, loseUser.displayName AS loserName,
                                winSchool.schoolName AS winnerSchoolName, loseSchool.schoolName AS loserSchoolName
                         FROM battle b
                         LEFT JOIN `user` winUser    ON b.winnerUser = winUser.userID
                         LEFT JOIN `user` loseUser   ON b.loserUser  = loseUser.userID
                         LEFT JOIN school winSchool  ON b.winnerSchool = winSchool.schoolID AND b.winnerUser = winSchool.userID
                         LEFT JOIN school loseSchool ON b.loserSchool  = loseSchool.schoolID AND b.loserUser = loseSchool.userID
                         WHERE $where
                         ORDER BY b.battledAt $dir, b.battleID $dir
                         LIMIT 200");
    $st->execute($args);
    return $st->fetchAll();
}

// ---------------------------------------------------------------------
// Account
// ---------------------------------------------------------------------
function validate_display_name(string $name): string
{
    $name = trim($name);
    if (!preg_match('/^[A-Za-z0-9_ ]{3,20}$/', $name)) {
        throw new GameError('Usernames are 3–20 letters, numbers, spaces or underscores.');
    }
    return $name;
}

/** Milestone 2's "password must be at least 8 characters" rule. */
function validate_password(string $pw): void
{
    if (strlen($pw) < 8 || strlen($pw) > 72) {
        throw new GameError('Passwords must be 8–72 characters.');
    }
}

function check_password(int $uid, string $pw): bool
{
    $st = db()->prepare('SELECT password FROM `user` WHERE userID = ?');
    $st->execute([$uid]);
    $hash = (string)$st->fetchColumn();
    return $hash !== '' && password_verify($pw, $hash);
}

/** Delete an account and every fish it owns. Battle rows keep the opponent's side. */
function delete_player(PDO $pdo, int $uid): void
{
    $pdo->prepare('SELECT userID FROM `user` WHERE userID = ? FOR UPDATE')->execute([$uid]);
    $st = $pdo->prepare('SELECT fishID FROM owns WHERE userID = ?');
    $st->execute([$uid]);
    $ids = $st->fetchAll(PDO::FETCH_COLUMN);
    if ($ids) {
        $in = implode(',', array_fill(0, count($ids), '?'));
        $pdo->prepare("DELETE FROM fish WHERE fishID IN ($in)")->execute($ids);  // cascades owns, acts, in_school
    }
    $st = $pdo->prepare('DELETE FROM `user` WHERE userID = ?');  // cascades school, fights
    $st->execute([$uid]);
    if ($st->rowCount() === 0) {
        throw new GameError('Player not found.');
    }
}

function delete_account(int $uid): void
{
    tx(fn(PDO $pdo) => delete_player($pdo, $uid));
}

// ---------------------------------------------------------------------
// Admin (moderation). These use the separate fishgame_admin database
// account, which can read everything except password hashes, reset names
// and delete players, but cannot create or change any game data.
// ---------------------------------------------------------------------
function admin_players(string $q = '', string $sort = 'name'): array
{
    $order = ['name' => 'u.displayName ASC', 'fish' => 'u.fishCount DESC', 'wins' => 'wins DESC',
              'newest' => 'u.userID DESC'][$sort] ?? 'u.displayName ASC';
    $args = [];
    $where = '1 = 1';
    if ($q !== '') {
        $where = 'u.displayName LIKE ?';
        $args[] = like_escape($q);
    }
    $st = db('admin')->prepare("SELECT u.userID, u.displayName, u.fishCount, u.isAdmin,
                                       COALESCE(l.wins, 0) AS wins, COALESCE(l.losses, 0) AS losses,
                                       (SELECT COUNT(*) FROM school s WHERE s.userID = u.userID) AS schools
                                FROM `user` u LEFT JOIN leaderboard l ON l.userID = u.userID
                                WHERE $where ORDER BY $order LIMIT 200");
    $st->execute($args);
    return $st->fetchAll();
}

function admin_player(int $uid): ?array
{
    $st = db('admin')->prepare('SELECT userID, displayName, fishCount, isAdmin FROM `user` WHERE userID = ?');
    $st->execute([$uid]);
    $player = $st->fetch();
    if (!$player) {
        return null;
    }
    $st = db('admin')->prepare('SELECT f.fishID, f.nickname, f.fishType, f.healthScore, f.maxHealth, s.schoolName
                                FROM owns o JOIN fish f ON f.fishID = o.fishID
                                LEFT JOIN in_school i ON i.fishID = f.fishID
                                LEFT JOIN school s ON s.schoolID = i.schoolID AND s.userID = i.userID
                                WHERE o.userID = ? ORDER BY f.fishID');
    $st->execute([$uid]);
    $player['fish'] = $st->fetchAll();
    return $player;
}

/** Replace an offensive username with "Player<id>". */
function admin_reset_name(int $uid): void
{
    $st = db('admin')->prepare("UPDATE `user` SET displayName = CONCAT('Player', userID)
                                WHERE userID = ? AND isAdmin = 0");
    $st->execute([$uid]);
    if ($st->rowCount() === 0) {
        throw new GameError('Player not found, or already reset. Admin names can only be changed by a developer.');
    }
}

function admin_delete_player(int $uid): void
{
    tx(fn(PDO $pdo) => delete_player($pdo, $uid), 'admin');
}

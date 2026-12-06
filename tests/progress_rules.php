<?php
// Catch-progression rules, no server or database needed:  php tests/progress_rules.php
declare(strict_types=1);
require __DIR__ . '/../src/bootstrap.php';
require __DIR__ . '/../src/game.php';
require __DIR__ . '/../src/recipes.php';

$fails = 0;
function check(bool $cond, string $msg): void
{
    global $fails;
    echo ($cond ? 'PASS ' : 'FAIL ') . $msg . "\n";
    $fails += $cond ? 0 : 1;
}

$special = ['Bigfin Squid', 'Mermaid', 'Giant Clam', 'Narwhal', 'Moby Dick'];
foreach (array_keys(TERRITORIES) as $t) {
    for ($p = 0; $p <= 6; $p++) {
        $pool = territory_pool($t, $p);
        check($pool === array_slice(CATCH_ORDER, 0, $p + 1), "$t, progress $p: only " . implode(', ', $pool));
    }
    $pool = territory_pool($t, 7);
    check(array_diff(CATCH_ORDER, $pool) === [] && in_array(TERRITORIES[$t]['special'], $pool, true)
          && in_array('Moby Dick', $pool, true) && count($pool) === 9,
          "$t, progress 7: all main fish + " . TERRITORIES[$t]['special'] . ' + Moby Dick');
}
foreach ($special as $s) {
    check(!can_catch(6, $s) && can_catch(7, $s), "$s needs all 7 main fish");
}
check(has_caught(1, 'Minnow') && !has_caught(1, 'Goldfish') && !has_caught(7, 'Mermaid'), 'has_caught');
check(next_catch(0) === 'Minnow' && next_catch(6) === 'Great White Shark' && next_catch(7) === null, 'next_catch');
// recipes must follow the catch order, so combining never skips ahead
foreach (COMBINE_RECIPES as $from => $to) {
    check(catch_rank($to) === catch_rank($from) + 1, "recipe $from -> $to follows the catch order");
}
$f = ['fishID' => 1, 'nickname' => 'Min', 'fishType' => 'Minnow', 'healthScore' => 9, 'maxHealth' => 9, 'schoolID' => null];
check(str_contains((string)combine_blocker($f, [], 1), 'Catch a Goldfish first'), 'combine into an uncaught fish is blocked');
check(combine_blocker($f, [], 2) === null, 'combine into a caught fish is allowed');

echo $fails ? "$fails FAILED\n" : "ALL DONE\n";
exit($fails ? 1 : 0);

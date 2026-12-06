<?php
/**
 * The chain of the 7 main fish, used for catch progression and combining.
 * Kept in PHP rather than a table so the schema / ER diagram stay unchanged.
 *
 * Catching: a player must catch the main fish in this order (a Goldfish only
 * after a Minnow, ...). user.catchProgress stores how many they've caught so
 * far (0–7). Special and Mythic fish can only be caught at 7.
 *
 * Combining: two fish of the same type become one fish of the next type,
 * but only into a type the player has already caught.
 *
 *   ingredient type => result type
 *
 * Special and Mythic fish are deliberately absent: they can't be made by
 * combining, and they can't be used as ingredients. A Great White Shark is
 * the top of the chain, so it has no recipe either.
 */
declare(strict_types=1);

const CATCH_ORDER = ['Minnow', 'Goldfish', 'Catfish', 'Barracuda', 'Tuna', 'Swordfish', 'Great White Shark'];

const COMBINE_COUNT = 2;   // fish of the same type used up per combine

const COMBINE_RECIPES = [
    'Minnow'    => 'Goldfish',
    'Goldfish'  => 'Catfish',
    'Catfish'   => 'Barracuda',
    'Barracuda' => 'Tuna',
    'Tuna'      => 'Swordfish',
    'Swordfish' => 'Great White Shark',
];

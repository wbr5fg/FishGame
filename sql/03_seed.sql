-- =====================================================================
-- 03_seed.sql : game data (moves) + three computer-controlled trainers
-- Run as the schema OWNER after 02_triggers.sql.
-- Trainers have password '!' so nobody can log in as them; they give new
-- players rival schools to battle on day one. Trainer fish only defend,
-- so they never take lasting damage.
-- =====================================================================
USE fishgame;

-- Each fish type has a strike move, a guard move and a special move.
--   attack  = damage dealt
--   defense = damage blocked from the next hit the fish takes
INSERT INTO moves (moveName, attack, defense, fishType) VALUES
  -- normal fish (found in every area)
  ('Nibble',            2, 0, 'Minnow'),
  ('Scatter',           0, 3, 'Minnow'),
  ('School Swarm',      4, 1, 'Minnow'),
  ('Fin Flick',         3, 0, 'Goldfish'),
  ('Bubble Shield',     0, 3, 'Goldfish'),
  ('Golden Gleam',      5, 1, 'Goldfish'),
  ('Whisker Whip',      4, 0, 'Catfish'),
  ('Mud Burrow',        0, 4, 'Catfish'),
  ('Bottom Feed',       6, 2, 'Catfish'),
  ('Razor Bite',        6, 0, 'Barracuda'),
  ('Quick Dodge',       0, 4, 'Barracuda'),
  ('Torpedo Dash',      8, 1, 'Barracuda'),
  ('Tail Slam',         6, 0, 'Tuna'),
  ('Current Ride',      0, 5, 'Tuna'),
  ('Bluefin Rush',      9, 2, 'Tuna'),
  ('Bill Slash',        7, 0, 'Swordfish'),
  ('Parry',             0, 5, 'Swordfish'),
  ('Skewer',           10, 1, 'Swordfish'),
  ('Chomp',             8, 0, 'Great White Shark'),
  ('Thick Hide',        0, 5, 'Great White Shark'),
  ('Feeding Frenzy',   12, 1, 'Great White Shark'),
  -- special fish (one per area) and Moby Dick (anywhere)
  ('Trident Strike',    8, 0, 'Mermaid'),
  ('Coral Ward',        0, 6, 'Mermaid'),
  ('Siren Song',       10, 3, 'Mermaid'),
  ('Tusk Thrust',       7, 0, 'Narwhal'),
  ('Ice Shell',         0, 7, 'Narwhal'),
  ('Arctic Lance',     11, 2, 'Narwhal'),
  ('Shell Snap',        6, 0, 'Giant Clam'),
  ('Clamp Shut',        0, 9, 'Giant Clam'),
  ('Pearl Cannon',     10, 3, 'Giant Clam'),
  ('Tentacle Lash',     8, 0, 'Bigfin Squid'),
  ('Ink Cloud',         0, 6, 'Bigfin Squid'),
  ('Abyssal Grip',     11, 2, 'Bigfin Squid'),
  ('Ram',              10, 0, 'Moby Dick'),
  ('Blubber Wall',      0, 8, 'Moby Dick'),
  ('Leviathan Breach', 15, 3, 'Moby Dick');

-- Computer-controlled trainers (cannot log in).
INSERT INTO `user` (userID, displayName, password) VALUES
  (1, 'Marina',       '!'),
  (2, 'Captain Gill', '!'),
  (3, 'Old Salt',     '!');

INSERT INTO fish (fishID, nickname, healthScore, maxHealth, fishType) VALUES
  (1,  'Bubbles',     11, 11, 'Goldfish'),
  (2,  'Tiny',         9,  9, 'Minnow'),
  (3,  'Whiskers',    16, 16, 'Catfish'),
  (4,  'Barry',       18, 18, 'Barracuda'),
  (5,  'Goldie',      12, 12, 'Goldfish'),
  (6,  'Mudpie',      15, 15, 'Catfish'),
  (7,  'Big Blue',    24, 24, 'Tuna'),
  (8,  'Stabby Boi',  25, 25, 'Swordfish'),
  (9,  'Mo',          10, 10, 'Minnow'),
  (10, 'Larry',       10, 10, 'Minnow'),
  (11, 'Curly',       11, 11, 'Minnow');

-- owns inserts fire the triggers that keep user.fishCount correct.
INSERT INTO owns (fishID, userID) VALUES
  (1, 1), (2, 1),
  (3, 2), (4, 2), (5, 2),
  (6, 3), (7, 3), (8, 3), (9, 3), (10, 3), (11, 3);

-- Trainer fish know every move of their type.
INSERT INTO acts (fishID, moveName, fishType)
SELECT f.fishID, m.moveName, m.fishType
FROM fish f JOIN moves m ON m.fishType = f.fishType
WHERE f.fishID BETWEEN 1 AND 11;

INSERT INTO school (schoolID, userID, schoolName) VALUES
  (1, 1, 'Tide Pool'),
  (1, 2, 'Reef Raiders'),
  (1, 3, 'Deep Divers'),
  (2, 3, 'Minnow Mob');

INSERT INTO in_school (fishID, schoolID, userID) VALUES
  (1, 1, 1), (2, 1, 1),
  (3, 1, 2), (4, 1, 2), (5, 1, 2),
  (6, 1, 3), (7, 1, 3), (8, 1, 3),
  (9, 2, 3), (10, 2, 3), (11, 2, 3);

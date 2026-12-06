-- =====================================================================
-- Fish Game — CS 4750 Database Systems
-- 01_schema.sql : the 9 tables from Milestones 1 & 2 (+ a view)
--
-- Run as the schema OWNER account (Cloud SQL "root" the first time).
--
-- Table and column names follow Milestone 2. Changes from Milestone 2
-- (all tables remain in 3NF — every new column depends only on the key):
--   user      + isAdmin     (user category: player or admin)
--             + lastRestAt  (cool-down for resting your fish)
--             + catchProgress (how many of the 7 main fish, in catch order, the
--                              player has caught: 0–7; the order lives in src/recipes.php)
--   fish      + nickname    (players can rename fish, per the proposal)
--             + maxHealth   (healthScore is now current HP, so heals need a cap)
--   battle    + battledAt   (history sorted by date)
--   IDs use AUTO_INCREMENT instead of being chosen by the app.
--   owns PK is fishID alone   (Milestone 1: a fish has at most one owner)
--   in_school PK is fishID    (Milestone 1: a fish is in at most one school)
--   acts references moves(moveName, fishType) — Milestone 2's FK to
--     fish(fishType) is not allowed because fishType isn't unique in fish.
-- =====================================================================

CREATE DATABASE IF NOT EXISTS fishgame
  CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci;
USE fishgame;

DROP VIEW  IF EXISTS leaderboard;
DROP TABLE IF EXISTS fights;
DROP TABLE IF EXISTS battle;
DROP TABLE IF EXISTS in_school;
DROP TABLE IF EXISTS acts;
DROP TABLE IF EXISTS owns;
DROP TABLE IF EXISTS school;
DROP TABLE IF EXISTS moves;
DROP TABLE IF EXISTS fish;
DROP TABLE IF EXISTS `user`;

-- ---------------------------------------------------------------------
-- user(userID, displayName, password, fishCount, isAdmin, lastRestAt, catchProgress)
-- password holds a password_hash() digest (always starts with '$'), or
-- '!' for a computer trainer that can never log in. The 8-character
-- minimum from Milestone 2's assertion is checked by the app before
-- hashing (MySQL has no CREATE ASSERTION, and the stored hash is always
-- 60 characters, so checking its length would prove nothing).
-- ---------------------------------------------------------------------
CREATE TABLE `user` (
  userID       INT UNSIGNED     NOT NULL AUTO_INCREMENT,
  displayName  VARCHAR(20)      NOT NULL,
  password     VARCHAR(255)     NOT NULL,
  fishCount    TINYINT UNSIGNED NOT NULL DEFAULT 0,
  isAdmin      TINYINT(1)       NOT NULL DEFAULT 0,
  lastRestAt   DATETIME         NULL,
  catchProgress TINYINT UNSIGNED NOT NULL DEFAULT 0,
  PRIMARY KEY (userID),
  UNIQUE KEY uq_user_displayName (displayName),           -- case-insensitive
  CONSTRAINT chk_user_name     CHECK (REGEXP_LIKE(displayName, '^[A-Za-z0-9_ ]{3,20}$')),
  CONSTRAINT chk_user_password CHECK (password LIKE '$%' OR password = '!'),
  CONSTRAINT chk_user_fishCnt  CHECK (fishCount <= 10),
  CONSTRAINT chk_user_isAdmin  CHECK (isAdmin IN (0, 1)),
  CONSTRAINT chk_user_progress CHECK (catchProgress <= 7)
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- fish(fishID, nickname, healthScore, maxHealth, fishType)
-- healthScore is current HP. Battle damage is permanent; at 0 the fish dies.
-- ---------------------------------------------------------------------
CREATE TABLE fish (
  fishID       INT UNSIGNED     NOT NULL AUTO_INCREMENT,
  nickname     VARCHAR(30)      NOT NULL,
  healthScore  TINYINT UNSIGNED NOT NULL,
  maxHealth    TINYINT UNSIGNED NOT NULL,
  fishType     VARCHAR(20)      NOT NULL,
  PRIMARY KEY (fishID),
  KEY idx_fish_type (fishType),
  CONSTRAINT chk_fish_nickname CHECK (CHAR_LENGTH(TRIM(nickname)) BETWEEN 1 AND 30),
  CONSTRAINT chk_fish_maxhp    CHECK (maxHealth BETWEEN 1 AND 99),
  CONSTRAINT chk_fish_health   CHECK (healthScore <= maxHealth),
  CONSTRAINT chk_fish_type     CHECK (fishType IN (
      'Minnow','Goldfish','Catfish','Barracuda','Tuna','Swordfish','Great White Shark',
      'Mermaid','Narwhal','Giant Clam','Bigfin Squid','Moby Dick'))
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- moves(moveName, attack, defense, fishType)
-- ---------------------------------------------------------------------
CREATE TABLE moves (
  moveName  VARCHAR(20)      NOT NULL,
  attack    TINYINT UNSIGNED NOT NULL,
  defense   TINYINT UNSIGNED NOT NULL,
  fishType  VARCHAR(20)      NOT NULL,
  PRIMARY KEY (moveName),
  UNIQUE KEY uq_moves_name_type (moveName, fishType),     -- target of acts' FK
  CONSTRAINT chk_moves_range CHECK (attack <= 20 AND defense <= 20 AND attack + defense > 0),
  CONSTRAINT chk_moves_type  CHECK (fishType IN (
      'Minnow','Goldfish','Catfish','Barracuda','Tuna','Swordfish','Great White Shark',
      'Mermaid','Narwhal','Giant Clam','Bigfin Squid','Moby Dick'))
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- school(schoolID, userID, schoolName) — weak entity; key (schoolID, userID)
-- ---------------------------------------------------------------------
CREATE TABLE school (
  schoolID    SMALLINT UNSIGNED NOT NULL,
  userID      INT UNSIGNED      NOT NULL,
  schoolName  VARCHAR(30)       NOT NULL,
  PRIMARY KEY (schoolID, userID),
  KEY idx_school_user (userID),
  UNIQUE KEY uq_school_name (userID, schoolName),
  CONSTRAINT chk_school_name CHECK (CHAR_LENGTH(TRIM(schoolName)) BETWEEN 1 AND 30),
  CONSTRAINT fk_school_user FOREIGN KEY (userID) REFERENCES `user`(userID) ON DELETE CASCADE
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- owns(fishID, userID)
-- ---------------------------------------------------------------------
CREATE TABLE owns (
  fishID  INT UNSIGNED NOT NULL,
  userID  INT UNSIGNED NOT NULL,
  PRIMARY KEY (fishID),
  KEY idx_owns_user (userID),
  CONSTRAINT fk_owns_fish FOREIGN KEY (fishID) REFERENCES fish(fishID)     ON DELETE CASCADE,
  CONSTRAINT fk_owns_user FOREIGN KEY (userID) REFERENCES `user`(userID)   ON DELETE CASCADE
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- acts(fishID, moveName, fishType)
-- ---------------------------------------------------------------------
CREATE TABLE acts (
  fishID    INT UNSIGNED NOT NULL,
  moveName  VARCHAR(20)  NOT NULL,
  fishType  VARCHAR(20)  NOT NULL,
  PRIMARY KEY (fishID, moveName),
  KEY idx_acts_move (moveName, fishType),
  CONSTRAINT fk_acts_fish FOREIGN KEY (fishID) REFERENCES fish(fishID) ON DELETE CASCADE,
  CONSTRAINT fk_acts_move FOREIGN KEY (moveName, fishType)
    REFERENCES moves(moveName, fishType) ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- in_school(fishID, schoolID, userID)
-- ---------------------------------------------------------------------
CREATE TABLE in_school (
  fishID    INT UNSIGNED      NOT NULL,
  schoolID  SMALLINT UNSIGNED NOT NULL,
  userID    INT UNSIGNED      NOT NULL,
  PRIMARY KEY (fishID),
  KEY idx_in_school (schoolID, userID),
  CONSTRAINT fk_in_fish   FOREIGN KEY (fishID) REFERENCES fish(fishID) ON DELETE CASCADE,
  CONSTRAINT fk_in_school FOREIGN KEY (schoolID, userID)
    REFERENCES school(schoolID, userID) ON DELETE CASCADE
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- battle(battleID, winnerSchool, winnerUser, loserSchool, loserUser, battledAt)
-- Permanent record. If a player deletes their account the user columns
-- become NULL so the opponent's history survives.
-- ---------------------------------------------------------------------
CREATE TABLE battle (
  battleID      INT UNSIGNED      NOT NULL AUTO_INCREMENT,
  winnerSchool  SMALLINT UNSIGNED NULL,
  winnerUser    INT UNSIGNED      NULL,
  loserSchool   SMALLINT UNSIGNED NULL,
  loserUser     INT UNSIGNED      NULL,
  battledAt     DATETIME          NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (battleID),
  KEY idx_battle_winner (winnerUser),
  KEY idx_battle_loser  (loserUser),
  CONSTRAINT fk_battle_winner FOREIGN KEY (winnerUser) REFERENCES `user`(userID) ON DELETE SET NULL,
  CONSTRAINT fk_battle_loser  FOREIGN KEY (loserUser)  REFERENCES `user`(userID) ON DELETE SET NULL
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- fights(schoolID, userID, battleID)
-- ---------------------------------------------------------------------
CREATE TABLE fights (
  schoolID  SMALLINT UNSIGNED NOT NULL,
  userID    INT UNSIGNED      NOT NULL,
  battleID  INT UNSIGNED      NOT NULL,
  PRIMARY KEY (schoolID, userID, battleID),
  KEY idx_fights_battle (battleID),
  CONSTRAINT fk_fights_school FOREIGN KEY (schoolID, userID)
    REFERENCES school(schoolID, userID) ON DELETE CASCADE,
  CONSTRAINT fk_fights_battle FOREIGN KEY (battleID) REFERENCES battle(battleID) ON DELETE CASCADE
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- leaderboard view: public stats, never the password or admin flag.
-- ---------------------------------------------------------------------
CREATE VIEW leaderboard AS
SELECT u.userID,
       u.displayName,
       u.fishCount,
       COALESCE(w.wins, 0)   AS wins,
       COALESCE(l.losses, 0) AS losses
FROM `user` u
LEFT JOIN (SELECT winnerUser AS uid, COUNT(*) AS wins   FROM battle WHERE winnerUser IS NOT NULL GROUP BY winnerUser) w ON w.uid = u.userID
LEFT JOIN (SELECT loserUser  AS uid, COUNT(*) AS losses FROM battle WHERE loserUser  IS NOT NULL GROUP BY loserUser)  l ON l.uid = u.userID
WHERE u.isAdmin = 0;

-- =====================================================================
-- 04_security.sql : database-level security with MySQL 8 roles
-- Run as Cloud SQL "root" after the other files.
-- Replace every CHANGE_ME password first. Never commit real passwords.
--
--  ROLE               WHO HAS IT                 WHAT IT CAN DO
--  fish_owner         dev_matthew                everything in fishgame, incl. schema
--                                                changes, triggers, promoting admins
--  fish_developer     dev_gordon, dev_yamato,    read/write game data for testing and
--                     dev_erika                  debugging; no schema changes; can't
--                                                read password hashes or change isAdmin
--  fish_app_player    fishgame_app               what the game needs for a logged-in
--                     (the PHP app, player pages)  player — nothing more (see below)
--  fish_app_admin     fishgame_admin             moderation pages only: read everything
--                     (the PHP app, admin pages)   except hashes, reset names, delete
--                                                players; can't create or change game data
--  fish_readonly      fishgame_readonly          graders/reports: read-only, no hashes
-- =====================================================================
USE fishgame;

DROP USER IF EXISTS 'dev_matthew'@'%', 'dev_gordon'@'%', 'dev_yamato'@'%', 'dev_erika'@'%',
                    'fishgame_app'@'%', 'fishgame_admin'@'%', 'fishgame_readonly'@'%';
DROP ROLE IF EXISTS 'fish_owner', 'fish_developer', 'fish_app_player', 'fish_app_admin', 'fish_readonly';

CREATE ROLE 'fish_owner', 'fish_developer', 'fish_app_player', 'fish_app_admin', 'fish_readonly';

-- ---------- developers ----------
GRANT ALL PRIVILEGES ON fishgame.* TO 'fish_owner';

GRANT SELECT (userID, displayName, fishCount, isAdmin, lastRestAt, catchProgress) ON fishgame.`user` TO 'fish_developer';
GRANT INSERT, DELETE                          ON fishgame.`user`    TO 'fish_developer';
GRANT UPDATE (displayName, lastRestAt, catchProgress) ON fishgame.`user` TO 'fish_developer';
GRANT SELECT, INSERT, UPDATE, DELETE          ON fishgame.fish      TO 'fish_developer';
GRANT SELECT, INSERT, UPDATE, DELETE          ON fishgame.moves     TO 'fish_developer';
GRANT SELECT, INSERT, UPDATE, DELETE          ON fishgame.school    TO 'fish_developer';
GRANT SELECT, INSERT, UPDATE, DELETE          ON fishgame.owns      TO 'fish_developer';
GRANT SELECT, INSERT, UPDATE, DELETE          ON fishgame.acts      TO 'fish_developer';
GRANT SELECT, INSERT, UPDATE, DELETE          ON fishgame.in_school TO 'fish_developer';
GRANT SELECT, INSERT, UPDATE, DELETE          ON fishgame.battle    TO 'fish_developer';
GRANT SELECT, INSERT, UPDATE, DELETE          ON fishgame.fights    TO 'fish_developer';
GRANT SELECT                                  ON fishgame.leaderboard TO 'fish_developer';

-- ---------- end users: players (fishgame_app) ----------
-- user: register, log in, change own name/password, rest cooldown, catch progress,
--       delete own account. fishCount (triggers only) and isAdmin are NOT updatable.
--       catchProgress can only step forward by one (trigger user_progress_forward).
GRANT SELECT, INSERT, DELETE                  ON fishgame.`user`    TO 'fish_app_player';
GRANT UPDATE (displayName, password, lastRestAt, catchProgress) ON fishgame.`user` TO 'fish_app_player';
-- fish: catch, release, rename, take damage / heal. fishType is not updatable.
GRANT SELECT, INSERT, DELETE                  ON fishgame.fish      TO 'fish_app_player';
GRANT UPDATE (nickname, healthScore, maxHealth) ON fishgame.fish    TO 'fish_app_player';
GRANT SELECT, INSERT, DELETE                  ON fishgame.owns      TO 'fish_app_player';
GRANT SELECT, INSERT, DELETE                  ON fishgame.acts      TO 'fish_app_player';
GRANT SELECT                                  ON fishgame.moves     TO 'fish_app_player';  -- reference data
GRANT SELECT, INSERT, DELETE                  ON fishgame.school    TO 'fish_app_player';
GRANT UPDATE (schoolName)                     ON fishgame.school    TO 'fish_app_player';
GRANT SELECT, INSERT, DELETE                  ON fishgame.in_school TO 'fish_app_player';
GRANT SELECT, INSERT                          ON fishgame.battle    TO 'fish_app_player';  -- append-only
GRANT SELECT, INSERT                          ON fishgame.fights    TO 'fish_app_player';
GRANT SELECT                                  ON fishgame.leaderboard TO 'fish_app_player';

-- ---------- end users: admins (fishgame_admin) ----------
-- Moderation only: no INSERT anywhere, can't touch fish stats, battles or moves.
GRANT SELECT (userID, displayName, fishCount, isAdmin, lastRestAt, catchProgress) ON fishgame.`user` TO 'fish_app_admin';
GRANT UPDATE (displayName)                    ON fishgame.`user`    TO 'fish_app_admin';
GRANT DELETE                                  ON fishgame.`user`    TO 'fish_app_admin';
GRANT SELECT, DELETE                          ON fishgame.fish      TO 'fish_app_admin';
GRANT SELECT, DELETE                          ON fishgame.owns      TO 'fish_app_admin';
GRANT SELECT ON fishgame.school    TO 'fish_app_admin';
GRANT SELECT ON fishgame.in_school TO 'fish_app_admin';
GRANT SELECT ON fishgame.acts      TO 'fish_app_admin';
GRANT SELECT ON fishgame.moves     TO 'fish_app_admin';
GRANT SELECT ON fishgame.battle    TO 'fish_app_admin';
GRANT SELECT ON fishgame.fights    TO 'fish_app_admin';
GRANT SELECT ON fishgame.leaderboard TO 'fish_app_admin';

-- ---------- graders / reports ----------
GRANT SELECT (userID, displayName, fishCount, isAdmin, catchProgress) ON fishgame.`user` TO 'fish_readonly';
GRANT SELECT ON fishgame.fish        TO 'fish_readonly';
GRANT SELECT ON fishgame.moves       TO 'fish_readonly';
GRANT SELECT ON fishgame.school      TO 'fish_readonly';
GRANT SELECT ON fishgame.owns        TO 'fish_readonly';
GRANT SELECT ON fishgame.acts        TO 'fish_readonly';
GRANT SELECT ON fishgame.in_school   TO 'fish_readonly';
GRANT SELECT ON fishgame.battle      TO 'fish_readonly';
GRANT SELECT ON fishgame.fights      TO 'fish_readonly';
GRANT SELECT ON fishgame.leaderboard TO 'fish_readonly';

-- ---------- accounts ----------
CREATE USER 'dev_matthew'@'%'       IDENTIFIED BY 'CHANGE_ME_matthew';
CREATE USER 'dev_gordon'@'%'        IDENTIFIED BY 'CHANGE_ME_gordon';
CREATE USER 'dev_yamato'@'%'        IDENTIFIED BY 'CHANGE_ME_yamato';
CREATE USER 'dev_erika'@'%'         IDENTIFIED BY 'CHANGE_ME_erika';
CREATE USER 'fishgame_app'@'%'      IDENTIFIED BY 'CHANGE_ME_app';
CREATE USER 'fishgame_admin'@'%'    IDENTIFIED BY 'CHANGE_ME_admin';
CREATE USER 'fishgame_readonly'@'%' IDENTIFIED BY 'CHANGE_ME_readonly';

GRANT 'fish_owner'      TO 'dev_matthew'@'%';
GRANT 'fish_developer'  TO 'dev_gordon'@'%', 'dev_yamato'@'%', 'dev_erika'@'%';
GRANT 'fish_app_player' TO 'fishgame_app'@'%';
GRANT 'fish_app_admin'  TO 'fishgame_admin'@'%';
GRANT 'fish_readonly'   TO 'fishgame_readonly'@'%';

SET DEFAULT ROLE ALL TO 'dev_matthew'@'%', 'dev_gordon'@'%', 'dev_yamato'@'%', 'dev_erika'@'%',
                        'fishgame_app'@'%', 'fishgame_admin'@'%', 'fishgame_readonly'@'%';

-- To make a player an admin (run as dev_matthew or root):
--   UPDATE `user` SET isAdmin = 1 WHERE displayName = 'their name';

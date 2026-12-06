-- =====================================================================
-- 05_catch_progress.sql : upgrade an EXISTING database for catch progression.
-- Run once as the schema OWNER (Cloud SQL "root").
-- A fresh install doesn't need this: 01, 02 and 04 already include it.
--
--   1. user.catchProgress  how many of the 7 main fish (Minnow → Great White
--                          Shark) the player has caught, in order: 0–7.
--   2. Backfill            existing players get credit for the best main fish
--                          they own now (they caught it under the old rules).
--   3. Trigger             the app can only move catchProgress forward by one.
--   4. Grants              the app may update the new column.
-- =====================================================================
USE fishgame;

-- 1
ALTER TABLE `user`
  ADD COLUMN catchProgress TINYINT UNSIGNED NOT NULL DEFAULT 0 AFTER lastRestAt,
  ADD CONSTRAINT chk_user_progress CHECK (catchProgress <= 7);

-- 2 (the catch order is in src/recipes.php; repeated here only for this one-time backfill)
UPDATE `user` u
JOIN (SELECT o.userID,
             MAX(CASE f.fishType
                   WHEN 'Minnow'            THEN 1
                   WHEN 'Goldfish'          THEN 2
                   WHEN 'Catfish'           THEN 3
                   WHEN 'Barracuda'         THEN 4
                   WHEN 'Tuna'              THEN 5
                   WHEN 'Swordfish'         THEN 6
                   WHEN 'Great White Shark' THEN 7
                   ELSE 0 END) AS best
      FROM owns o JOIN fish f ON f.fishID = o.fishID
      GROUP BY o.userID) b ON b.userID = u.userID
SET u.catchProgress = b.best;

-- 3 (same as rule 8 in 02_triggers.sql)
DROP TRIGGER IF EXISTS user_progress_forward;
DELIMITER $$
CREATE TRIGGER user_progress_forward
BEFORE UPDATE ON `user`
FOR EACH ROW
BEGIN
  IF NEW.catchProgress <> OLD.catchProgress
     AND NEW.catchProgress <> OLD.catchProgress + 1
     AND SUBSTRING_INDEX(USER(), '@', 1) IN ('fishgame_app', 'fishgame_admin') THEN
    SIGNAL SQLSTATE '45000'
      SET MESSAGE_TEXT = 'Catch progress can only go up one fish at a time.';
  END IF;
END$$
DELIMITER ;

-- 4 (column grants add to the ones from 04_security.sql)
GRANT SELECT (catchProgress), UPDATE (catchProgress) ON fishgame.`user` TO 'fish_developer';
GRANT UPDATE (catchProgress)                         ON fishgame.`user` TO 'fish_app_player';
GRANT SELECT (catchProgress)                         ON fishgame.`user` TO 'fish_app_admin';
GRANT SELECT (catchProgress)                         ON fishgame.`user` TO 'fish_readonly';

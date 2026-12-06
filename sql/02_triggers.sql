-- =====================================================================
-- 02_triggers.sql : business rules enforced inside the database
-- Run as the schema OWNER after 01_schema.sql.
--
-- On Cloud SQL (binary logging on) the instance needs the flag
--   log_bin_trust_function_creators = on
-- before triggers can be created (see README).
--
-- Rules enforced here, so they hold even if the app has a bug:
--   1. A player owns at most 10 fish.
--   2. user.fishCount always equals the player's number of owns rows
--      (Milestone 2's update_fishcount, fixed to fire on INSERT/DELETE —
--       owns rows are never UPDATEd).
--   3. A school holds at most 5 fish.
--   4. A fish can only join a school owned by the fish's owner.
--   5. A fish can only learn moves for its own type.
--   6. A fish's type never changes.
--   7. The app can never create an admin, and admins can't be deleted
--      through the app or by other admins (only by a developer).
--   8. Through the app, catchProgress only moves forward, one step at a
--      time (you can't skip a fish in the catch order or lose progress).
-- =====================================================================
USE fishgame;

DROP TRIGGER IF EXISTS owns_check_capacity;
DROP TRIGGER IF EXISTS update_fishcount_insert;
DROP TRIGGER IF EXISTS update_fishcount_delete;
DROP TRIGGER IF EXISTS in_school_check;
DROP TRIGGER IF EXISTS acts_check_type;
DROP TRIGGER IF EXISTS fish_type_locked;
DROP TRIGGER IF EXISTS user_no_app_admins;
DROP TRIGGER IF EXISTS user_protect_admins;
DROP TRIGGER IF EXISTS user_progress_forward;

DELIMITER $$

-- Rule 1
CREATE TRIGGER owns_check_capacity
BEFORE INSERT ON owns
FOR EACH ROW
BEGIN
  IF (SELECT fishCount FROM `user` WHERE userID = NEW.userID) >= 10 THEN
    SIGNAL SQLSTATE '45000'
      SET MESSAGE_TEXT = 'Your fishbowl is full (10/10). Release a fish first.';
  END IF;
END$$

-- Rule 2
CREATE TRIGGER update_fishcount_insert
AFTER INSERT ON owns
FOR EACH ROW
BEGIN
  UPDATE `user`
  SET fishCount = (SELECT COUNT(*) FROM owns WHERE userID = NEW.userID)
  WHERE userID = NEW.userID;
END$$

CREATE TRIGGER update_fishcount_delete
AFTER DELETE ON owns
FOR EACH ROW
BEGIN
  UPDATE `user`
  SET fishCount = (SELECT COUNT(*) FROM owns WHERE userID = OLD.userID)
  WHERE userID = OLD.userID;
END$$

-- Rules 3 and 4
CREATE TRIGGER in_school_check
BEFORE INSERT ON in_school
FOR EACH ROW
BEGIN
  IF NOT EXISTS (SELECT 1 FROM owns WHERE fishID = NEW.fishID AND userID = NEW.userID) THEN
    SIGNAL SQLSTATE '45000'
      SET MESSAGE_TEXT = 'That fish does not belong to you.';
  END IF;
  IF (SELECT COUNT(*) FROM in_school WHERE schoolID = NEW.schoolID AND userID = NEW.userID) >= 5 THEN
    SIGNAL SQLSTATE '45000'
      SET MESSAGE_TEXT = 'A school can hold at most 5 fish.';
  END IF;
END$$

-- Rule 5
CREATE TRIGGER acts_check_type
BEFORE INSERT ON acts
FOR EACH ROW
BEGIN
  IF NEW.fishType <> (SELECT fishType FROM fish WHERE fishID = NEW.fishID) THEN
    SIGNAL SQLSTATE '45000'
      SET MESSAGE_TEXT = 'A fish can only learn moves for its own type.';
  END IF;
END$$

-- Rule 6
CREATE TRIGGER fish_type_locked
BEFORE UPDATE ON fish
FOR EACH ROW
BEGIN
  IF NEW.fishType <> OLD.fishType THEN
    SIGNAL SQLSTATE '45000'
      SET MESSAGE_TEXT = 'A fish cannot change its type.';
  END IF;
END$$

-- Rule 7. USER() is the account that ran the statement (not the trigger's definer).
CREATE TRIGGER user_no_app_admins
BEFORE INSERT ON `user`
FOR EACH ROW
BEGIN
  IF NEW.isAdmin = 1 AND SUBSTRING_INDEX(USER(), '@', 1) IN ('fishgame_app', 'fishgame_admin') THEN
    SIGNAL SQLSTATE '45000'
      SET MESSAGE_TEXT = 'Admin accounts can only be created by a developer.';
  END IF;
END$$

CREATE TRIGGER user_protect_admins
BEFORE DELETE ON `user`
FOR EACH ROW
BEGIN
  IF OLD.isAdmin = 1 AND SUBSTRING_INDEX(USER(), '@', 1) IN ('fishgame_app', 'fishgame_admin') THEN
    SIGNAL SQLSTATE '45000'
      SET MESSAGE_TEXT = 'Admin accounts can only be removed by a developer.';
  END IF;
END$$

-- Rule 8. Developers (other accounts) may still fix progress by hand.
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

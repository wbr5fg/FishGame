# Fish Game — CS 4750 Final Project

Gordon Liu, Yamato Motai, Erika Schatz, Matthew Wang

Fish Game is a multiplayer web game built with PHP 8.3 and MySQL 8.0, running on Google App Engine with Cloud SQL. Players catch fish on a world map and keep up to 10 in their fishbowl. They group fish into schools of 1–5 and battle other players' schools, Pokémon-style. Battle wounds are permanent and a fish that reaches 0 HP dies. Winning battles unlocks new areas, and each area is home to one special fish.

```
index.php              front controller (all routes)
src/bootstrap.php      DB connections, sessions, CSRF, escaping, security headers
src/game.php           game rules + every SQL query (Milestone 2 queries marked "M2")
src/routes.php         one handler per page / action
src/views/             HTML templates (admin.php / admin_player.php = admin interface)
static/                CSS, JS, pixel-art fish sprites
sql/01_schema.sql      the 9 tables (+ leaderboard view)
sql/02_triggers.sql    business rules enforced by the database
sql/03_seed.sql        move catalogue + 3 computer trainers to battle
sql/04_security.sql    roles and accounts (developers, players, admins, graders)
tests/                 Playwright end-to-end tests used during development
app.yaml               App Engine config
```

---

## 1. Deploy to your Google Cloud project (instance `fish-game-sql-instance`)

Run these in **Cloud Shell**. Upload this folder first with Cloud Shell's **Upload** menu, or `git clone` your repo.

```bash
PROJECT_ID=your-project-id
gcloud config set project $PROJECT_ID
gcloud services enable sqladmin.googleapis.com appengine.googleapis.com

# 1) Allow triggers while binary logging is on.
#    This restarts the instance and REPLACES any flags already set — list them in the same command if you have others.
gcloud sql instances patch fish-game-sql-instance --database-flags=log_bin_trust_function_creators=on

# 2) Replace every CHANGE_ME password in sql/04_security.sql (one per account).

# 3) Load the database as root
gcloud sql connect fish-game-sql-instance --user=root
```
```sql
source sql/01_schema.sql
source sql/02_triggers.sql
source sql/03_seed.sql
source sql/04_security.sql
-- upgrading a database created before catch progression? also run:
-- source sql/05_catch_progress.sql
-- make yourselves admins after registering in the game:
-- UPDATE fishgame.user SET isAdmin = 1 WHERE displayName = 'matthew';
exit
```
```bash
# 4) Fill in app.yaml: the connection name, plus the fishgame_app and fishgame_admin passwords
gcloud sql instances describe fish-game-sql-instance --format='value(connectionName,region)'

# 5) Let App Engine reach Cloud SQL, create the app (once, in the instance's region), deploy
gcloud projects add-iam-policy-binding $PROJECT_ID \
  --member=serviceAccount:$PROJECT_ID@appspot.gserviceaccount.com --role=roles/cloudsql.client
gcloud app create --region=REGION_FROM_STEP_4
gcloud app deploy
gcloud app browse

# 6) Harden: only encrypted connections; remove the old shared account if nothing else uses it
gcloud sql instances patch fish-game-sql-instance --ssl-mode=ENCRYPTED_ONLY
gcloud sql users delete fish --instance=fish-game-sql-instance --host=%
```

> The Milestone 2 PDF contains the instance's root password and the `fish` user's password. If that PDF has been submitted or shared, change both: `gcloud sql users set-password root --host=% --instance=fish-game-sql-instance --prompt-for-password`.

## 2. Run it on your own machine
```bash
sudo mysql < sql/01_schema.sql   # then 02, 03, 04 (after setting the passwords)
DB_HOST=127.0.0.1 DB_USER=fishgame_app DB_PASS=... DB_ADMIN_USER=fishgame_admin DB_ADMIN_PASS=... \
  php -S localhost:8080 index.php
```

---

## 3. Rubric map

| Requirement | Where it happens |
|---|---|
| **Normalized tables** | All 9 tables from Milestone 1/2 (`user`, `fish`, `moves`, `battle`, `school`, `owns`, `acts`, `in_school`, `fights`; the professor approved 9). The columns added since are listed in `01_schema.sql`; every table is still in 3NF. |
| **Proposed features** | Login, fishing screen, fishbowl (view / search / rename / release), Pokémon-style battles, world map with territories. They follow the proposal mock-ups. |
| **Dynamic behaviour** | Fishing uses `fetch`: the server schedules the bite and checks your reaction time. Battles are live turn-based with animated HP bars. Searches update as you type. Clicking a fish opens its info card. The fishbowl counter updates live. |
| **Retrieve** | Fishbowl, Schools, Battle (rival list), History, Leaderboard (view), Map, Admin player list and player detail |
| **Add** | Register (`user`), catch fish (`fish`, `owns`, `acts`, and `user.catchProgress`), combine fish, create school (`school`, `in_school`), add fish to school, finish a battle (`battle`, `fights`) |
| **Update** | Rename fish or school. Battle damage and heals change `fish.healthScore`. Resting restores full health. Winning adds +1 to `maxHealth`. Change username or password. Admins can reset a username. `fishCount` is maintained by triggers. |
| **Delete** | Release a fish. A fish dies at 0 HP (M2 "fish dies" transaction). A school is deleted when its last fish dies. Remove a fish from a school. Disband a school. Delete your own account. Admins can delete a player. |
| **Sort / search / filter / export** | Fishbowl: search by name, type or school; filter by rarity; sort by catch order, name, type or HP; **export to CSV / JSON**. Rival search and sort. History filter and sort. Leaderboard sort. Admin search and sort. |
| **Multiple users** | Each player has their own session. Every query is scoped by the session's `userID`. Row locks (`SELECT … FOR UPDATE`) stop two tabs from catching into the last fishbowl slot, and the rest cooldown is claimed with an atomic update. Both were tested. |
| **Returning users** | Hashed-password login. Fish (with their current wounds), schools, record and unlocked areas are all saved. |
| **Security** | See section 4. |

---

## 4. Database security

The rubric asks for two levels of user privileges: developers, and end users split into categories. Your app does have two end-user categories (players and admins), so we set up both levels with MySQL 8 roles (`sql/04_security.sql`). The rules are enforced by the database itself, not only by the PHP code. Tested results for each account are below.

### Database level — who can do what

| Account → role | Who | Allowed | Denied (tested) |
|---|---|---|---|
| `dev_matthew` → **fish_owner** | schema owner | Everything in `fishgame`: create, alter and drop tables; triggers; promote admins | Other databases |
| `dev_gordon`, `dev_yamato`, `dev_erika` → **fish_developer** | other developers | Read and write game data for testing and debugging, including move balance | `DROP` / `ALTER`; reading `user.password`; changing `user.isAdmin` |
| `fishgame_app` → **fish_app_player** | the app, for **players** | Only what a player needs: register; change own name and password; catch, release, rename and damage fish; manage schools; add battles | Updating `fishCount`, `isAdmin` or `fishType`; changing `moves`; updating or deleting battle history; creating an admin (trigger); any DDL or `GRANT` |
| `fishgame_admin` → **fish_app_admin** | the app, for **admins** | Read all game data; reset usernames; delete players | Any `INSERT`; changing fish, battles or moves; reading password hashes; deleting another admin (trigger) |
| `fishgame_readonly` → **fish_readonly** | TA / grading | `SELECT` on everything | Reading password hashes; any write |

The database also enforces these rules:

- **Triggers** (work no matter which account runs the statement):
  - at most 10 fish per player
  - `fishCount` always matches the real count
  - at most 5 fish per school
  - fish only join their owner's school
  - a fish only learns its own type's moves
  - a fish's type never changes
  - admins can't be created or deleted through the app
- **Constraints:**
  - PKs and FKs, with deliberate CASCADE / SET NULL choices
  - `UNIQUE` usernames
  - `CHECK` rules: `password` must look like a hash, `healthScore ≤ maxHealth`, the fish type list, and the username pattern
- **`leaderboard` view:** exposes public stats only, with no hashes and no admins.

### Application level
| Rubric example | What the app does |
|---|---|
| **Authentication** | Every page except login and register requires a session. API calls return 401. |
| **Password hashing** | `password_hash` (bcrypt) and `password_verify`. Hashes are upgraded automatically. Passwords must be at least 8 characters (your M2 assertion, enforced in PHP because MySQL has no `CREATE ASSERTION`). A dummy hash is checked for unknown usernames, so response time doesn't reveal them. A failed-login brake applies. |
| **Control of execution flow** | Logged-out users are redirected to `/login`, and logged-in users are redirected away from it. Locked areas redirect back to the map. Non-admins get a 403 on `/admin`, and the admin flag is re-read from the database on every request. Starting a second battle redirects to the battle already running. You can't rest mid-battle. |
| **Different views per user category** | Admins see an **Admin** link with player list, search, player detail, reset-name and delete. Players never see it. Players see rivals' schools but can only change their own data. Admins are hidden from the leaderboard and the rival list. |
| **Other** | Every query is a prepared statement, and sort columns come from whitelists. CSRF tokens are required on every POST and `fetch`. All output is escaped. Session cookies are HttpOnly, SameSite and Secure, and the session ID is regenerated at login. A strict CSP is set and there are no inline scripts. App Engine forces HTTPS. CSV exports are protected against formula injection. The server decides fish rolls, timing, unlocks and battle results, so the browser can't cheat. |

---

## 5. Changes to the Milestone 2 queries

Most queries are used as written (marked `M2` in `src/game.php`). Some were fixed or adjusted:

| Milestone 2 | Problem | Now |
|---|---|---|
| `Fish heals: LEAST(healthScore + ?, 0)` | Always sets HP to 0 | `LEAST(healthScore + ?, maxHealth)` (new `maxHealth` column) |
| `INSERT INTO school ... SELECT COALESCE(MAX(schoolID, 0) + 1, ?, ? ...` | Syntax error (misplaced parenthesis) | Next ID computed in a locked transaction. IDs that appear in battle history are never reused. |
| `CREATE ASSERTION is_password_valid` | MySQL doesn't support assertions. The stored value is a 60-character hash anyway. | 8-character minimum checked in PHP before hashing. A `CHECK` makes sure only hashes are stored. |
| `update_fishcount` trigger `AFTER UPDATE ON owns` | `owns` rows are inserted and deleted, never updated, so it never fires | Two triggers, `AFTER INSERT` and `AFTER DELETE` (plus a 10-fish cap trigger) |
| `acts` FK to `fish(fishType)` | Not allowed: `fishType` isn't unique in `fish` | FK `(moveName, fishType)` → `moves(moveName, fishType)`, plus a trigger that checks the fish's type |
| `owns` PK `(fishID, userID)`, `in_school` PK `(fishID, schoolID, userID)` | Would let one fish have two owners or be in two schools, against Milestone 1's assumptions | PK `fishID` on both |
| Explicit IDs in `INSERT INTO user/fish/battle` | Two players picking the same ID at once would collide | `AUTO_INCREMENT` |
| Battle-history query with `INNER JOIN`s | A battle disappears once a school is disbanded or a player is deleted | `LEFT JOIN`s, and `battle.winnerUser/loserUser` become NULL when an account is deleted |
| `CREATE TABLE user (...)` etc. | No `ON DELETE` actions, no `CHECK`s, `INT` everywhere | Full constraints in `01_schema.sql` |

---

## 6. Game reference
- **Normal fish (found in every area):**
  - Minnow, Goldfish (Common)
  - Catfish, Barracuda (Uncommon)
  - Tuna, Swordfish, Great White Shark (Rare)
- **Special fish (one area each, about 1.2% per catch):**
  - Bigfin Squid: Big Squid Beach (open from the start)
  - Mermaid: Siren Sea (1 win)
  - Giant Clam: Giant Clam Cove (3 wins)
  - Narwhal: Narwhal Narrows (5 wins)
- **Moby Dick (Mythic):** can appear in any area, about 0.2% per catch.
- **Battles:**
  - Each fish has a strike move and a guard move. Special fish always know their type's special move; normal fish have a 50% chance.
  - **Heal** works once per fish per battle and restores 40% of max HP.
  - Your fish's wounds are saved every turn. At 0 HP the fish is deleted, and so is its school if that was the last fish.
  - The defending school fights back but takes no lasting damage, since its owner isn't online.
  - Winning gives each fish in your school +1 max HP.
  - Running away counts as a loss.
- **Rest at the reef** (Fishbowl page) restores every fish to full health, once every 5 minutes.
- **Catch progression:** new players start with no fish. The 7 normal fish must be caught in order (a Goldfish only after a Minnow, and so on); a cast only spawns fish you've caught plus the next one. Special fish and Moby Dick only bite once all 7 are caught. `user.catchProgress` (0–7) stores how far a player has got. It never goes down, so releasing or combining fish keeps it, and trigger `user_progress_forward` stops the app from moving it more than one step at a time. The order itself is `CATCH_ORDER` in `src/recipes.php`.
- **Combining** (Fishbowl page): 2 fish of the same type become 1 fish of the next type: Minnow → Goldfish → Catfish → Barracuda → Tuna → Swordfish → Great White Shark. Both fish must be at full health, not in a school, and not in a battle, and you must already have caught the fish they'd make. Special fish can't be made or used. The recipes are constants in `src/recipes.php`. The new fish is created like a caught fish: default name, random HP for its type, and its moves.
- Rarity and catch odds are game constants in `src/game.php`. They depend only on `fishType`, so storing them on `fish` would break 3NF.

## 7. Demo script (about 6 minutes)
1. Register two players, one in a normal window and one in incognito.
2. **Map → Big Squid Beach.** Catch a few fish. Point out that the legend shows the area's special fish and its odds.
3. **Fishbowl:**
   - open a fish's info card, rename it, then search, filter and sort
   - export as CSV and JSON
   - release a fish
4. **Schools:** create, rename, add and remove fish, then disband a school.
5. **Battle** a trainer. HP drops for good; show that **Rest at the reef** heals and then goes on cooldown. Win once and Siren Sea unlocks.
6. **Death:** battle with a badly hurt fish until it dies. It disappears from the fishbowl and its school is removed.
7. **Admin:** in Cloud SQL as `dev_matthew`, run `UPDATE user SET isAdmin=1 WHERE displayName='...'`. Reload: the Admin link appears. Reset the other player's name. The other player gets a 403 on `/admin`.
8. **Database roles:** log in as `dev_gordon` and run `DROP TABLE moves;` or `SELECT password FROM user;` (both denied). As `fishgame_app`, run `UPDATE user SET isAdmin=1;` (denied).

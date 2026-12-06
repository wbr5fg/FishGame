"""Tests for combining two fish into the next type (recipes in src/recipes.php).
Sets up fish directly with SQL, like e2e2.py. Override the server / mysql command with
FG_BASE and FG_MYSQL (e.g. FG_MYSQL="mysql -u root -N fishgame_test")."""
import os, re, shlex, subprocess
from playwright.sync_api import sync_playwright, expect

BASE = os.environ.get("FG_BASE", "http://127.0.0.1:8080")
MYSQL = shlex.split(os.environ.get("FG_MYSQL", "sudo mysql -N fishgame"))
ok = lambda m: print("PASS", m)

def sql(q):
    return subprocess.run(MYSQL + ["-e", q], capture_output=True, text=True, check=True).stdout.strip()

def give(uid, ftype, hp=12, max_hp=None):
    """Put a fish straight into a player's bowl; returns its fishID."""
    max_hp = max_hp or hp
    return int(sql(f"INSERT INTO fish (nickname, healthScore, maxHealth, fishType) VALUES ('{ftype}', {hp}, {max_hp}, '{ftype}');"
                   f"INSERT INTO owns (fishID, userID) VALUES (LAST_INSERT_ID(), {uid}); SELECT LAST_INSERT_ID();"))

def register(page, name, pw="password123"):
    page.goto(BASE + "/register")
    page.fill("input[name=displayName]", name)
    page.fill("input[name=password]", pw); page.fill("input[name=password2]", pw)
    page.click("button:has-text('Start fishing')")
    expect(page.locator(".flash-ok")).to_contain_text("catch your first fish")
    return int(sql(f"SELECT userID FROM user WHERE displayName = '{name}'"))

def post(page, url, **fields):
    """POST a form with the page's CSRF token; returns the HTML of the page it redirects to."""
    return page.evaluate("""async ([url, fields]) => {
        const body = new URLSearchParams({...fields, _csrf: FG.csrf});
        return (await fetch(url, {method: 'POST', body})).text();
    }""", [url, {k: str(v) for k, v in fields.items()}])

def combine_error(page, a, b):
    html = post(page, "/fishbowl/combine", fishID=a, partnerID=b)
    m = re.search(r'flash-error[^>]*>(.*?)<', html, re.S)
    return m.group(1).strip() if m else None

def exists(fid):
    return sql(f"SELECT COUNT(*) FROM fish WHERE fishID = {fid}") == "1"

with sync_playwright() as p:
    page = p.chromium.launch().new_context().new_page()
    page.on("pageerror", lambda e: print("JS ERROR:", e))
    page.on("dialog", lambda d: d.accept())
    uid = register(page, "combiner")
    # a fish in a school, for the "in a school" rule
    schooled, starter_type = give(uid, "Catfish", 14), "Catfish"
    sql(f"INSERT INTO school VALUES (1, {uid}, 'Reef'); INSERT INTO in_school VALUES ({schooled}, 1, {uid})")

    # --- you can only combine into a fish you've already caught ---
    m1, m2 = give(uid, "Minnow", 10), give(uid, "Minnow", 11)
    sql(f"UPDATE user SET catchProgress = 1 WHERE userID = {uid}")   # caught a Minnow, not a Goldfish yet
    assert "Catch a Goldfish first" in combine_error(page, m1, m2); assert exists(m1) and exists(m2)
    page.goto(BASE + "/fishbowl")
    page.locator(f"[data-pop=pop-{m1}]").click(force=True)
    expect(page.locator(f"#pop-{m1} .combine")).to_contain_text("Catch a Goldfish first")
    ok("can't combine into a fish you haven't caught yet")
    sql(f"UPDATE user SET catchProgress = 7 WHERE userID = {uid}")   # (root isn't limited by the progress trigger)

    # --- success through the UI: 2 Minnows -> Goldfish ---
    sql(f"INSERT INTO acts (fishID, moveName, fishType) VALUES ({m1}, 'Nibble', 'Minnow'), ({m2}, 'Nibble', 'Minnow')")
    page.goto(BASE + "/fishbowl")
    page.locator(f"[data-pop=pop-{m1}]").click(force=True)
    pop = page.locator(f"#pop-{m1}")
    expect(pop.locator(".combine")).to_contain_text("Combine 2 → Goldfish")
    pop.locator("select[name=partnerID]").select_option(str(m2))
    pop.locator("button:has-text('Combine')").click()
    expect(page.locator(".flash-ok")).to_contain_text("combined into a Goldfish")
    new_id = int(re.search(r"open=(\d+)", page.url).group(1))
    expect(page.locator(f"#pop-{new_id}")).to_be_visible()                  # new fish's card is open
    expect(page.locator(f"#pop-{new_id}")).to_contain_text("Goldfish")
    assert not exists(m1) and not exists(m2)
    assert sql(f"SELECT COUNT(*) FROM acts WHERE fishID IN ({m1},{m2})") == "0"
    assert sql(f"SELECT CONCAT(nickname, '|', fishType) FROM fish f JOIN owns o USING(fishID) WHERE fishID = {new_id} AND userID = {uid}") == "Goldfish|Goldfish"
    assert int(sql(f"SELECT COUNT(*) FROM acts WHERE fishID = {new_id}")) >= 2  # learned its moves
    assert sql(f"SELECT fishCount FROM user WHERE userID = {uid}") == "2"      # schooled Catfish + new fish
    ok("2 Minnows combine into a Goldfish with a default name, moves, and fishCount updated")
    page.locator(f"#pop-{new_id} input[name=nickname]").fill("Goldie")
    page.locator(f"#pop-{new_id} button:has-text('Rename')").click()
    expect(page.locator(".flash-ok")).to_contain_text("Renamed")
    ok("combined fish can be renamed")

    # --- the rules (checked by the server, not just hidden in the UI) ---
    g1, g2 = give(uid, "Goldfish", 5, 12), give(uid, "Goldfish", 12)
    assert "full health" in combine_error(page, g1, g2); assert exists(g1) and exists(g2)
    ok("hurt fish can't be combined")

    same = give(uid, starter_type, 14)
    assert "in a school" in combine_error(page, schooled, same); assert exists(schooled)
    sql(f"DELETE FROM owns WHERE fishID = {same}; DELETE FROM fish WHERE fishID = {same}")
    ok("fish in a school can't be combined")

    c1 = give(uid, "Barracuda", 18)
    assert "same type" in combine_error(page, c1, g2)
    ok("different types can't be combined")

    mer1, mer2 = give(uid, "Mermaid", 30), give(uid, "Mermaid", 30)
    assert "Special fish" in combine_error(page, mer1, mer2)
    sql(f"DELETE FROM owns WHERE fishID IN ({mer1},{mer2}); DELETE FROM fish WHERE fishID IN ({mer1},{mer2})")
    ok("special fish can't be combined")

    s1, s2 = give(uid, "Great White Shark", 32), give(uid, "Great White Shark", 32)
    assert "biggest fish" in combine_error(page, s1, s2)
    sql(f"DELETE FROM owns WHERE fishID IN ({s1},{s2}); DELETE FROM fish WHERE fishID IN ({s1},{s2})")
    ok("a Great White Shark is the top of the chain")

    assert "different fish" in combine_error(page, g2, g2)
    other = int(sql(f"SELECT fishID FROM owns WHERE userID <> {uid} LIMIT 1"))
    other_type = sql(f"SELECT fishType FROM fish WHERE fishID = {other}")
    mine = give(uid, other_type, 20)
    assert "not found" in combine_error(page, mine, other); assert exists(other)
    sql(f"DELETE FROM owns WHERE fishID = {mine}; DELETE FROM fish WHERE fishID = {mine}")
    ok("same fish twice / someone else's fish rejected")

    page.goto(BASE + "/fishbowl")
    page.locator(f"[data-pop=pop-{c1}]").click(force=True)
    expect(page.locator(f"#pop-{c1} .combine")).to_contain_text("Needs another Barracuda")
    page.locator(f"[data-pop=pop-{g1}]").click(force=True)
    expect(page.locator(f"#pop-{g1} .combine")).to_contain_text("full health")
    ok("card explains why a fish can't be combined")

    # --- a fish in the current battle can't be combined, even after leaving its school ---
    for fid in (c1, g1, g2):   # make room in the bowl
        sql(f"DELETE FROM owns WHERE fishID = {fid}; DELETE FROM fish WHERE fishID = {fid}")
    t1, t2, t3 = give(uid, "Tuna", 22), give(uid, "Tuna", 22), give(uid, "Tuna", 22)
    for t in (t1, t2):
        sql(f"INSERT INTO acts (fishID, moveName, fishType) VALUES ({t}, 'Current Ride', 'Tuna')")
    post(page, "/schools/create", schoolName="Tuna Duo", **{"fish[]": t1})
    school = int(sql(f"SELECT schoolID FROM school WHERE userID = {uid} AND schoolName = 'Tuna Duo'"))
    post(page, "/schools/add", schoolID=school, fishID=t2)
    page.goto(BASE + "/battle?q=Marina")
    rival = page.locator("input[name=rival]").first.get_attribute("value")
    post(page, "/battle/start", mySchool=school, rival=rival)
    post(page, "/schools/remove", schoolID=school, fishID=t1)
    assert sql(f"SELECT COUNT(*) FROM in_school WHERE fishID = {t1}") == "0"
    assert "in a battle" in combine_error(page, t1, t3); assert exists(t1)
    ok("fish in the current battle can't be combined")
    post(page, "/battle/forfeit")
    assert combine_error(page, t1, t3) is None and not exists(t1) and not exists(t3)
    ok("after the battle ends, the same fish combine into a Swordfish")

print("ALL DONE")

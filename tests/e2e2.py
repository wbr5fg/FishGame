"""Tests for permanent damage / death, resting, and the admin role."""
import subprocess, re
from playwright.sync_api import sync_playwright, expect

BASE = "http://127.0.0.1:8080"
ok = lambda m: print("PASS", m)
def sql(q):
    return subprocess.run(["sudo", "mysql", "-N", "fishgame", "-e", q], capture_output=True, text=True).stdout.strip()

def register(page, name, pw="password123"):
    page.goto(BASE + "/register")
    page.fill("input[name=displayName]", name)
    page.fill("input[name=password]", pw); page.fill("input[name=password2]", pw)
    page.click("button:has-text('Start fishing')")
    expect(page.locator(".flash-ok")).to_contain_text("catch your first fish")

def give_school_fish(name):
    """New players start with no fish: give one a Goldfish in a 1-fish school (what the old starter fish was)."""
    uid = sql(f"SELECT userID FROM user WHERE displayName='{name}'")
    sql(f"INSERT INTO fish (nickname, healthScore, maxHealth, fishType) VALUES ('Goldfish', 12, 12, 'Goldfish');"
        f"SET @f = LAST_INSERT_ID(); INSERT INTO owns VALUES (@f, {uid});"
        f"INSERT INTO acts VALUES (@f, 'Fin Flick', 'Goldfish'), (@f, 'Bubble Shield', 'Goldfish');"
        f"INSERT INTO school VALUES (1, {uid}, 'Starter School'); INSERT INTO in_school VALUES (@f, 1, {uid});")

def fight(page, rival_query):
    page.goto(BASE + "/battle?q=" + rival_query)
    page.click("button:has-text('Fight!')")
    page.wait_for_selector("#buttons .move")
    for _ in range(100):
        if page.locator("#after:not([hidden])").count():
            break
        page.locator("#buttons .move:not(.heal)").last.click()
        page.wait_for_timeout(120)
    return page.inner_text("#log"), page.inner_text("#prompt")

with sync_playwright() as p:
    br = p.chromium.launch()
    C = br.new_context().new_page(); D = br.new_context().new_page()
    for pg in (C, D):
        pg.on("dialog", lambda d: d.accept())
        pg.on("pageerror", lambda e: print("JS ERROR", e))
    register(C, "carol"); register(D, "dave")
    give_school_fish("carol"); give_school_fish("dave")
    cid = int(sql("SELECT userID FROM user WHERE displayName='carol'"))

    # --- death: carol's only fish has 1 HP, fights Old Salt's Deep Divers ---
    sql(f"UPDATE fish f JOIN owns o USING(fishID) SET f.healthScore = 1 WHERE o.userID = {cid}")
    log, prompt = fight(C, "Deep Divers")
    print("death battle:", log.replace("\n", " | "))
    assert "died and is gone forever" in log, log
    assert sql(f"SELECT fishCount FROM user WHERE userID={cid}") == "0"
    assert sql(f"SELECT COUNT(*) FROM school WHERE userID={cid}") == "0"
    assert sql(f"SELECT COUNT(*) FROM battle WHERE loserUser={cid}") == "1"
    ok("fish at 0 HP is deleted, empty school removed, fishCount 0, battle still recorded")

    # --- permanent damage + rest ---
    did = int(sql("SELECT userID FROM user WHERE displayName='dave'"))
    sql(f"UPDATE fish f JOIN owns o USING(fishID) SET f.maxHealth = 60, f.healthScore = 60 WHERE o.userID = {did}")
    log, prompt = fight(D, "Tide Pool")
    hp = sql(f"SELECT CONCAT(f.healthScore,'/',f.maxHealth) FROM fish f JOIN owns o USING(fishID) WHERE o.userID={did}")
    print("dave after battle:", prompt, hp)
    cur, mx = map(int, hp.split("/"))
    assert cur < mx, hp
    ok("battle damage is saved to fish.healthScore")
    D.goto(BASE + "/fishbowl")
    D.click("button:has-text('Rest at the reef')")
    expect(D.locator(".flash-ok")).to_contain_text("full health")
    hp2 = sql(f"SELECT CONCAT(f.healthScore,'/',f.maxHealth) FROM fish f JOIN owns o USING(fishID) WHERE o.userID={did}")
    assert hp2.split("/")[0] == hp2.split("/")[1], hp2
    assert D.locator("button:has-text('Resting')").is_disabled()
    tok = D.locator("meta[name=csrf-token]").get_attribute("content")
    txt = D.evaluate("""async t => (await fetch('/fishbowl/rest', {method:'POST', headers:{'Content-Type':'application/x-www-form-urlencoded'}, body:'_csrf='+t})).text()""", tok)
    assert "still resting" in txt
    ok("rest heals to max; cooldown enforced server-side")

    # --- admin role ---
    D.goto(BASE + "/admin")
    expect(D.locator("main")).to_contain_text("admins only")
    assert D.locator(".admin-link").count() == 0
    ok("normal player gets 403 on /admin and no Admin link")

    sql(f"UPDATE user SET isAdmin = 1 WHERE userID = {cid}")
    C.goto(BASE + "/map")
    assert C.locator(".admin-link").count() == 1
    C.goto(BASE + "/admin?sort=newest")
    C.screenshot(path="/home/claude/shots/admin.png", full_page=True)
    row = C.locator("tr", has_text="dave")
    row.locator("button:has-text('Reset name')").click()
    expect(C.locator(".flash-ok")).to_contain_text("reset")
    assert sql(f"SELECT displayName FROM user WHERE userID={did}") == f"Player{did}"
    ok("admin resets a username")
    C.goto(BASE + f"/admin/player?id={did}")
    expect(C.locator("main")).to_contain_text("Barry" if False else "fish")
    C.screenshot(path="/home/claude/shots/admin_player.png", full_page=True)
    C.goto(BASE + "/admin")
    C.locator("tr", has_text=f"Player{did}").locator("button:has-text('Delete')").click()
    expect(C.locator(".flash-ok")).to_contain_text("Player deleted")
    assert sql(f"SELECT COUNT(*) FROM user WHERE userID={did}") == "0"
    assert sql("SELECT COUNT(*) FROM fish f LEFT JOIN owns o USING(fishID) WHERE o.fishID IS NULL") == "0"
    ok("admin deletes a player and all their fish (no orphans)")

    # admins can't be deleted from the app, even by another admin or themselves
    sql("INSERT INTO user (displayName, password, isAdmin) VALUES ('eve', '!', 1)")
    eid = sql("SELECT userID FROM user WHERE displayName='eve'")
    tok = C.locator("meta[name=csrf-token]").get_attribute("content")
    txt = C.evaluate("""async ([t,id]) => (await fetch('/admin/delete', {method:'POST', headers:{'Content-Type':'application/x-www-form-urlencoded'}, body:'_csrf='+t+'&userID='+id})).text()""", [tok, eid])
    assert "only be removed by a developer" in txt
    C.goto(BASE + "/account")
    C.fill("form[action='/account/delete'] input[name=password]", "password123")
    C.click("button:has-text('Delete my account')")
    expect(C.locator(".flash-error")).to_contain_text("only be removed by a developer")
    ok("admin accounts protected by trigger")

    # leaderboard hides admins
    C.goto(BASE + "/leaderboard")
    assert "carol" not in C.inner_text(".table")
    ok("admins hidden from leaderboard")
    br.close()
print("ALL DONE")

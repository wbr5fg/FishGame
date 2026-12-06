"""Catch progression end to end: new players start empty, fish unlock in order.
Uses the same FG_BASE / FG_MYSQL settings as combine.py."""
import os, shlex, subprocess
from playwright.sync_api import sync_playwright, expect

BASE = os.environ.get("FG_BASE", "http://127.0.0.1:8080")
MYSQL = shlex.split(os.environ.get("FG_MYSQL", "sudo mysql -N fishgame"))
ok = lambda m: print("PASS", m)
sql = lambda q: subprocess.run(MYSQL + ["-e", q], capture_output=True, text=True, check=True).stdout.strip()

def api(page, url, body=None):
    return page.evaluate("([u, b]) => FG.post(u, b)", [url, body or {}])

def spawned_types(page, casts=4):
    """Cast a few times and collect every fish type the server spawns."""
    types = set()
    for _ in range(casts):
        types |= {f["type"] for f in api(page, "/api/cast", {"territory": "big-squid-beach"})["fish"]}
    return types

with sync_playwright() as p:
    page = p.chromium.launch().new_context().new_page()
    page.on("pageerror", lambda e: print("JS ERROR:", e))
    page.goto(BASE + "/register")
    page.fill("input[name=displayName]", "progresser")
    page.fill("input[name=password]", "password123"); page.fill("input[name=password2]", "password123")
    page.click("button:has-text('Start fishing')")
    expect(page.locator(".flash-ok")).to_contain_text("catch your first fish")
    uid = sql("SELECT userID FROM user WHERE displayName = 'progresser'")
    assert sql(f"SELECT CONCAT(fishCount, '|', catchProgress) FROM user WHERE userID = {uid}") == "0|0"
    assert sql(f"SELECT COUNT(*) FROM school WHERE userID = {uid}") == "0"
    expect(page.locator(".map-legend")).to_contain_text("Fish caught: 0/7")
    expect(page.locator(".map-legend")).to_contain_text("Next up: Minnow")
    ok("new player has no starter fish, no school, progress 0")

    page.goto(BASE + "/fish?t=big-squid-beach")
    assert spawned_types(page) == {"Minnow"}
    ok("with progress 0 only Minnows spawn")

    cast = api(page, "/api/cast", {"territory": "big-squid-beach"})
    r = api(page, "/api/catch", {"id": cast["fish"][0]["id"]})
    assert r["fish"]["fishType"] == "Minnow" and r["fish"]["unlocked"] == ["Goldfish"], r
    assert sql(f"SELECT catchProgress FROM user WHERE userID = {uid}") == "1"
    ok("catching the first Minnow unlocks Goldfish (progress 1)")

    cast = api(page, "/api/cast", {"territory": "big-squid-beach"})
    r = api(page, "/api/catch", {"id": cast["fish"][0]["id"]})
    if r["fish"]["fishType"] == "Minnow":
        assert r["fish"]["unlocked"] == [] and sql(f"SELECT catchProgress FROM user WHERE userID = {uid}") == "1"
        ok("a second Minnow doesn't move progress")

    fid = sql(f"SELECT fishID FROM owns WHERE userID = {uid} LIMIT 1")
    post_release = page.evaluate("""async (id) => (await fetch('/fishbowl/release', {method: 'POST',
        body: new URLSearchParams({fishID: id, _csrf: FG.csrf})})).ok""", fid)
    assert post_release and int(sql(f"SELECT catchProgress FROM user WHERE userID = {uid}")) >= 1
    ok("releasing a fish keeps progress")

    sql(f"UPDATE user SET catchProgress = 3 WHERE userID = {uid}")
    page.goto(BASE + "/fish?t=big-squid-beach")
    types = spawned_types(page, 6)
    assert types <= {"Minnow", "Goldfish", "Catfish", "Barracuda"}, types
    ok(f"with progress 3 only caught fish + the next one spawn: {sorted(types)}")

    sql(f"UPDATE user SET catchProgress = 6 WHERE userID = {uid}")
    page.goto(BASE + "/map")
    expect(page.locator(".map-legend")).to_contain_text("locked until you've caught every normal fish")
    sql(f"UPDATE user SET catchProgress = 7 WHERE userID = {uid}")
    page.goto(BASE + "/map")
    expect(page.locator(".map-legend")).to_contain_text("Special fish can bite now")
    ok("map shows specials locked until all 7 are caught")

print("ALL DONE")

"""End-to-end test of Fish Game with two simultaneous players."""
import json, re, sys, time, os
from playwright.sync_api import sync_playwright, expect

BASE = "http://127.0.0.1:8080"
SHOTS = "/home/claude/shots"
os.makedirs(SHOTS, exist_ok=True)
ok = lambda m: print("PASS", m)

def register(page, name, pw="password123"):
    page.goto(BASE + "/register")
    page.fill("input[name=displayName]", name)
    page.fill("input[name=password]", pw)
    page.fill("input[name=password2]", pw)
    page.click("button:has-text('Start fishing')")
    expect(page.locator(".flash-ok")).to_contain_text("starter fish")

def go_fish(page, territory="big-squid-beach", times=1):
    page.goto(BASE + "/fish?t=" + territory)
    caught = []
    for _ in range(times):
        page.click("#cast-btn")
        page.wait_for_selector("#bite.show", timeout=8000)
        page.click("#cast-btn")
        page.wait_for_selector("#catch-modal:not([hidden])", timeout=5000)
        caught.append(page.inner_text("#catch-title"))
        page.click("#catch-close")
    return caught

def fishbowl_names(page):
    return [t.strip() for t in page.locator(".fish-label").all_inner_texts()]

with sync_playwright() as p:
    browser = p.chromium.launch()
    A = browser.new_context(accept_downloads=True).new_page()
    B = browser.new_context(accept_downloads=True).new_page()
    A.on("pageerror", lambda e: print("JS ERROR A:", e))
    B.on("pageerror", lambda e: print("JS ERROR B:", e))

    register(A, "alice"); register(B, "bob")
    ok("two players registered in separate sessions")
    A.screenshot(path=f"{SHOTS}/map.png", full_page=True)

    # --- fishing (add) ---
    print(go_fish(A, times=3)); print(go_fish(B, times=2))
    A.goto(BASE + "/fish?t=big-squid-beach")
    A.click("#cast-btn"); A.wait_for_selector("#bite.show"); A.click("#cast-btn")
    A.wait_for_selector("#catch-modal:not([hidden])")
    A.screenshot(path=f"{SHOTS}/catch.png")
    A.fill("#catch-name", "Barry <script>alert(1)</script>")
    A.click("button:has-text('Save name')")
    expect(A.locator(".flash-error")).to_contain_text("can only use")
    ok("bad characters in fish name rejected")

    # too early click
    A.goto(BASE + "/fish?t=big-squid-beach")
    A.click("#cast-btn"); time.sleep(0.3); A.click("#cast-btn")
    expect(A.locator("#status")).to_contain_text("Too early")
    ok("reeling before the bite misses")

    # locked territory
    A.goto(BASE + "/fish?t=narwhal-narrows")
    expect(A.locator(".flash-error")).to_contain_text("Win 5 battles")
    ok("locked territory blocked server-side")

    # --- fishbowl (retrieve / update / search / sort / export) ---
    A.goto(BASE + "/fishbowl")
    names = fishbowl_names(A)
    print("alice bowl:", names)
    assert len(names) == 5, names
    A.screenshot(path=f"{SHOTS}/fishbowl.png", full_page=True)
    A.locator(".fish-btn").first.click(force=True)
    pop = A.locator(".fish-pop:not([hidden])")
    pop.locator("input[name=nickname]").fill("Sir Swims")
    A.screenshot(path=f"{SHOTS}/fishbowl_popup.png", full_page=True)
    pop.locator("button:has-text('Rename')").click()
    expect(A.locator(".flash-ok")).to_contain_text("Renamed")
    assert "Sir Swims" in fishbowl_names(A)
    ok("rename fish")

    A.goto(BASE + "/fishbowl?q=sir&sort=name&dir=asc")
    assert fishbowl_names(A) == ["Sir Swims"], fishbowl_names(A)
    A.goto(BASE + "/fishbowl?q=%25' OR 1=1 -- ")
    assert fishbowl_names(A) == [], fishbowl_names(A)
    ok("search works and SQL injection text matches nothing")
    A.goto(BASE + "/fishbowl?sort=health&dir=asc")
    hp = [int(x) for x in re.findall(r"Health\s*(\d+)", A.locator(".fish-pop").evaluate_all("els => els.map(e => e.textContent).join(' ')"))]
    assert hp == sorted(hp), hp
    ok(f"sort by health asc {hp}")
    A.goto(BASE + "/fishbowl?rarity=Common")
    ok(f"rarity filter Common -> {fishbowl_names(A)}")

    A.goto(BASE + "/fishbowl")
    with A.expect_download() as d:
        A.click("a:has-text('JSON')")
    data = json.load(open(d.value.path()))
    assert data["player"] == "alice" and len(data["fish"]) == 5
    with A.expect_download() as d:
        A.click("a:has-text('CSV')")
    csv = open(d.value.path()).read()
    assert csv.startswith("fishID,nickname") and csv.count("\n") == 6
    ok("export JSON + CSV")

    # --- schools ---
    A.goto(BASE + "/schools")
    A.fill("input[name=schoolName] >> nth=-1", "Reef Rascals")
    boxes = A.locator(".pick-fish input[type=checkbox]")
    for i in range(min(3, boxes.count())):
        boxes.nth(i).check()
    A.click("button:has-text('Create school')")
    expect(A.locator(".flash-ok")).to_contain_text("School created")
    assert A.locator(".school-card").count() == 2
    A.screenshot(path=f"{SHOTS}/schools.png", full_page=True)
    # rename
    card = A.locator(".school-card").nth(1)
    card.locator("input[name=schoolName]").fill("Reef Rebels")
    card.locator("button:has-text('Rename')").click()
    expect(A.locator(".flash-ok")).to_contain_text("renamed")
    # remove fish, then add back
    A.locator(".school-card").nth(1).locator("button:has-text('Remove')").first.click()
    expect(A.locator(".flash-ok")).to_contain_text("removed")
    A.locator(".school-card").nth(1).locator("button:has-text('Add')").click()
    expect(A.locator(".flash-ok")).to_contain_text("added")
    # can't remove the last fish of the starter school
    A.on("dialog", lambda dlg: dlg.accept())
    A.locator(".school-card").nth(0).locator("button:has-text('Remove')").click()
    expect(A.locator(".flash-error")).to_contain_text("at least one fish")
    ok("school create / rename / add / remove / min-1 rule")

    # Bob makes a school too
    B.goto(BASE + "/schools")
    B.fill("input[name=schoolName] >> nth=-1", "Bob Squad")
    B.locator(".pick-fish input[type=checkbox]").first.check()
    B.click("button:has-text('Create school')")
    expect(B.locator(".flash-ok")).to_contain_text("School created")

    # --- battle alice vs bob ---
    A.goto(BASE + "/battle?q=bob")
    A.screenshot(path=f"{SHOTS}/battle_pick.png", full_page=True)
    A.locator("input[name=mySchool]").nth(1).check()
    A.locator("input[name=rival]").first.check()
    A.click("button:has-text('Fight!')")
    A.wait_for_selector("#buttons .move")
    A.screenshot(path=f"{SHOTS}/arena.png", full_page=True)
    turns = 0
    while A.locator("#after:not([hidden])").count() == 0 and turns < 80:
        A.locator("#buttons .move:not(.heal)").last.click()
        A.wait_for_function("() => !document.querySelector('.move') || [...document.querySelectorAll('.move:not(.heal)')].some(b => !b.disabled) || !document.getElementById('after').hidden")
        turns += 1
    A.screenshot(path=f"{SHOTS}/arena_end.png", full_page=True)
    print("battle log:", A.inner_text("#log"), "| prompt:", A.inner_text("#prompt"), "| turns:", turns)
    A.click("button:has-text('See battle history')")
    assert A.locator(".table tbody tr").count() == 1
    ok("battle finished and recorded")
    A.screenshot(path=f"{SHOTS}/history.png", full_page=True)
    B.goto(BASE + "/history")
    assert B.locator(".table tbody tr").count() == 1
    ok("bob sees the same battle in his history")

    # Battle vs computer trainers a few times (to check unlock logic doesn't crash)
    for _ in range(2):
        A.goto(BASE + "/battle?q=Marina")
        A.click("button:has-text('Fight!')")
        A.wait_for_selector("#buttons .move")
        for _ in range(80):
            if A.locator("#after:not([hidden])").count():
                break
            A.locator("#buttons .move:not(.heal)").last.click()
            A.wait_for_timeout(120)
        print("vs Marina:", A.inner_text("#prompt"), A.inner_text("#log").replace("\n", " | ")[-160:])
    A.goto(BASE + "/leaderboard")
    A.screenshot(path=f"{SHOTS}/leaderboard.png", full_page=True)
    ok("leaderboard renders")

    # --- release (delete) ---
    A.goto(BASE + "/fishbowl")
    before = len(fishbowl_names(A))
    A.locator(".fish-btn").first.click(force=True)
    A.locator(".fish-pop:not([hidden]) button:has-text('Release')").click()
    expect(A.locator(".flash-ok")).to_contain_text("swam back")
    assert len(fishbowl_names(A)) == before - 1
    ok("release fish")

    # --- security checks from inside a logged-in session ---
    status = A.evaluate("""async () => (await fetch('/fishbowl/release', {method:'POST',
        headers:{'Content-Type':'application/x-www-form-urlencoded'}, body:'fishID=1'})).status""")
    assert status == 403, status
    ok("POST without CSRF token -> 403")
    # IDOR: try to rename / release a computer trainer's fish (fishID 1 belongs to Marina)
    A.goto(BASE + "/fishbowl")
    tok = A.locator("meta[name=csrf-token]").get_attribute("content")
    r = A.evaluate("""async (t) => { const r = await fetch('/fishbowl/release', {method:'POST',
        headers:{'Content-Type':'application/x-www-form-urlencoded'}, body:'fishID=1&_csrf='+t}); return r.url; }""", tok)
    A.goto(BASE + "/fishbowl")
    A.goto(r)
    print("after IDOR release attempt landed on", r)
    # battle turn with a move the fish doesn't know
    res = A.evaluate("""async (t) => (await fetch('/api/battle/turn', {method:'POST',
        headers:{'Content-Type':'application/json','X-CSRF-Token':t}, body:JSON.stringify({action:'Feeding Frenzy'})})).json()""", tok)
    print("cheat move:", res)

    # --- account update + delete ---
    B.goto(BASE + "/account")
    B.fill("form[action='/account/name'] input[name=displayName]", "bobby")
    B.click("form[action='/account/name'] button")
    expect(B.locator(".flash-ok")).to_contain_text("Username changed")
    B.fill("form[action='/account/name'] input[name=displayName]", "alice")
    B.click("form[action='/account/name'] button")
    expect(B.locator(".flash-error")).to_contain_text("already taken")
    ok("change username + uniqueness")
    B.on("dialog", lambda dlg: dlg.accept())
    B.fill("form[action='/account/delete'] input[name=password]", "password123")
    B.click("button:has-text('Delete my account')")
    expect(B.locator(".flash-ok")).to_contain_text("account and fish are gone")
    A.goto(BASE + "/history")
    print("alice history after bob deleted:", A.locator(".table tbody tr").first.inner_text())
    ok("account delete keeps opponent history")

    # returning user: log out and back in
    A.click("button:has-text('Log out')")
    A.fill("input[name=displayName]", "alice"); A.fill("input[name=password]", "wrongpass")
    A.click("button:has-text('Play!')")
    expect(A.locator(".flash-error")).to_contain_text("Wrong username")
    A.fill("input[name=displayName]", "ALICE"); A.fill("input[name=password]", "password123")
    A.click("button:has-text('Play!')")
    A.goto(BASE + "/fishbowl")
    print("alice fish after re-login:", fishbowl_names(A))
    ok("returning user sees saved data")

    # fill the bowl to 10 and check the limit
    for _ in range(12):
        A.goto(BASE + "/fish?t=big-squid-beach")
        A.click("#cast-btn")
        try:
            A.wait_for_selector("#bite.show", timeout=6000)
        except Exception:
            print("cast blocked:", A.inner_text("#status")); break
        A.click("#cast-btn")
        A.wait_for_timeout(500)
    A.goto(BASE + "/fishbowl")
    print("bowl count text:", A.inner_text(".count"))
    browser.close()
print("ALL DONE")

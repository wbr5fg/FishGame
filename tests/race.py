# Two sessions of the same player catch at the same moment when the bowl has 1 slot left.
import http.cookiejar, urllib.request, urllib.parse, re, json, time, threading
BASE="http://127.0.0.1:8080"
def session():
    cj=http.cookiejar.CookieJar(); op=urllib.request.build_opener(urllib.request.HTTPCookieProcessor(cj))
    html=op.open(BASE+"/login").read().decode(); tok=re.search(r'name="_csrf" value="([0-9a-f]+)"',html).group(1)
    op.open(BASE+"/login", urllib.parse.urlencode({"_csrf":tok,"displayName":"alice","password":"password123"}).encode())
    html=op.open(BASE+"/fishbowl").read().decode()
    tok=re.search(r'csrf-token" content="([0-9a-f]+)"',html).group(1)
    return op,tok,html
def post(op,tok,url,body):
    r=urllib.request.Request(BASE+url,data=json.dumps(body).encode(),headers={"Content-Type":"application/json","X-CSRF-Token":tok})
    try: return json.loads(op.open(r).read())
    except urllib.error.HTTPError as e: return json.loads(e.read())
op1,t1,html=session(); op2,t2,_=session()
# release one fish so exactly one slot is free
fid=re.search(r'name="fishID" value="(\d+)"',html).group(1)
op1.open(BASE+"/fishbowl/release", urllib.parse.urlencode({"_csrf":t1,"fishID":fid}).encode())
c1=post(op1,t1,"/api/cast",{"territory":"big-squid-beach"}); c2=post(op2,t2,"/api/cast",{"territory":"big-squid-beach"})
print(c1, c2)
ids={"s1":c1["fish"][0]["id"],"s2":c2["fish"][0]["id"]}
res={}
th=[threading.Thread(target=lambda k,o,t: res.__setitem__(k,post(o,t,"/api/catch",{"id":ids[k]})),args=(k,o,t)) for k,o,t in [("s1",op1,t1),("s2",op2,t2)]]
[x.start() for x in th]; [x.join() for x in th]
print(res)

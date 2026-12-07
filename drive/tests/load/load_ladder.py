#!/usr/bin/env python3
"""Bounded loopback-only HTTP smoke/load ladder. No credentials or external traffic."""
import argparse
import concurrent.futures
import http.client
import json
import math
import statistics
import sys
import threading
import time

LEVELS = (5, 10, 25, 50, 100)
PATH = "/__arcadecloud_load_fixture"
MAX_BODY = 65536

def percentile(values, q):
    return sorted(values)[max(0, math.ceil(len(values)*q)-1)] if values else None

def request(port):
    start = time.monotonic()
    conn = http.client.HTTPConnection("127.0.0.1", port, timeout=2)
    try:
        conn.request("GET", PATH, headers={"Connection":"close"})
        response = conn.getresponse()
        body = response.read(MAX_BODY+1)
        ok = response.status == 200 and response.getheader("X-ArcadeCloud-Load-Fixture") == "isolated-v1" and len(body)<=MAX_BODY
        return ok, (time.monotonic()-start)*1000
    except (OSError, http.client.HTTPException):
        return False, (time.monotonic()-start)*1000
    finally:
        conn.close()

def run(port, levels=LEVELS, seconds=10):
    # No URLs, redirects, authentication, production endpoints or public addresses.
    if not 1024 <= port <= 65535 or not 2 <= seconds <= 30 or not levels or any(v not in LEVELS for v in levels):
        raise ValueError("Invalid bounded fixture parameters")
    ok,_ = request(port)
    if not ok:
        raise RuntimeError("Isolated fixture not verified; stopped before ladder")
    reports=[]
    for level in levels:
        stop=threading.Event()
        deadline=time.monotonic()+seconds
        def worker():
            results=[]
            while not stop.is_set() and time.monotonic()<deadline:
                ok, ms=request(port)
                results.append((ok,ms))
                if not ok:
                    stop.set()
                # At most one request per virtual user per second, with one in flight.
                stop.wait(max(0.0,1-ms/1000))
            return results
        start=time.monotonic()
        with concurrent.futures.ThreadPoolExecutor(max_workers=level) as pool:
            rows=[row for result in pool.map(lambda _:worker(),range(level)) for row in result]
        elapsed=time.monotonic()-start
        count=len(rows)
        errors=sum(not ok for ok,_ in rows)
        latencies=[ms for ok,ms in rows if ok]
        p95=percentile(latencies,.95)
        accepted=count>=level and errors==0 and p95 is not None and p95<=500
        reports.append({"virtual_users":level,"requests":count,"errors":errors,
                        "elapsed_s":round(elapsed,3),"requests_per_s":round(count/elapsed,3),
                        "p50_ms":round(statistics.median(latencies),2) if latencies else None,
                        "p95_ms":round(p95,2) if p95 is not None else None,
                        "accepted":accepted})
        if not accepted:
            break
        time.sleep(1)
    return {"scope":"isolated_loopback_fixture_only","capacity_certified":False,
            "stages":reports,"passed":len(reports)==len(levels) and all(r["accepted"] for r in reports)}

def main():
    p=argparse.ArgumentParser(description=__doc__)
    p.add_argument("--port",type=int,required=True)
    p.add_argument("--seconds",type=int,default=10,choices=range(2,31))
    args=p.parse_args()
    try:
        report=run(args.port,seconds=args.seconds)
    except (RuntimeError,ValueError) as exc:
        print(str(exc),file=sys.stderr)
        return 2
    print(json.dumps(report,indent=2))
    return 0 if report["passed"] else 1

if __name__=="__main__":
    sys.exit(main())

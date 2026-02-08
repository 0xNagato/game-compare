#!/usr/bin/env python3
"""
AI Employee automations (local-first, no external actions):
1) Cross-market NFT arb scan (ME + Shyft + Tensor + Sniper)
2) OTG OpenSea floor snapshot (env-based)
3) Daily report aggregation
"""
import json
import os
import subprocess
import time
from datetime import datetime

REPORT_DIR = "/Users/lowkey/Desktop/game-compare/hustle/knowledge"


def run_cross_market_scan(mint_limit=500, min_spread=0.001, me_collections=200, batch_size=200):
    cmd = [
        "python3", "-m", "hustle.engine.cross_market_pipeline",
        "--me-collections", str(me_collections),
        "--mint-limit", str(mint_limit),
        "--batch-size", str(batch_size),
        "--min-spread", str(min_spread)
    ]
    env = os.environ.copy()
    start = time.time()
    result = subprocess.run(cmd, capture_output=True, text=True, env=env)
    duration = round(time.time() - start, 2)
    if result.returncode != 0:
        return {"status": "error", "error": result.stderr.strip(), "duration_s": duration, "results": []}
    try:
        data = json.loads(result.stdout or "[]")
    except Exception:
        data = []
    return {"status": "ok", "duration_s": duration, "results": data}


def run_otg_floor_snapshot():
    floor = os.getenv("OTG_OPENSEA_FLOOR_GUN")
    if not floor:
        return {"status": "missing", "floor_gun": None}
    try:
        return {"status": "ok", "floor_gun": float(floor)}
    except Exception:
        return {"status": "error", "floor_gun": None}


def main():
    os.makedirs(REPORT_DIR, exist_ok=True)
    report = {
        "timestamp": datetime.utcnow().isoformat() + "Z",
        "cross_market_scan": run_cross_market_scan(),
        "otg_floor": run_otg_floor_snapshot(),
    }
    out_path = f"{REPORT_DIR}/ai_employee_report_{datetime.utcnow().strftime('%Y%m%d_%H%M%S')}.json"
    with open(out_path, "w") as f:
        json.dump(report, f, indent=2)
    print(out_path)


if __name__ == "__main__":
    main()

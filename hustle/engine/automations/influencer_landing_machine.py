#!/usr/bin/env python3
"""
Influencer Landing Machine (Automation #2)
Local-first: generates outreach message templates + CSV for creators.
Does NOT send messages externally without explicit approval.
"""
import csv, os
from datetime import datetime

OUT_DIR = "/Users/lowkey/Desktop/game-compare/hustle/knowledge/outreach"

TEMPLATE = """
Hi {name},
I love your {niche} content. We’re building a UGC campaign and paying ${rate}/video.
If interested, reply with your rates and portfolio link.
Thanks!
"""


def run(leads):
    os.makedirs(OUT_DIR, exist_ok=True)
    ts = datetime.utcnow().strftime('%Y%m%d_%H%M%S')
    csv_path = f"{OUT_DIR}/influencer_leads_{ts}.csv"
    with open(csv_path, "w", newline="") as f:
        writer = csv.DictWriter(f, fieldnames=["name","handle","niche","rate","message"])
        writer.writeheader()
        for lead in leads:
            msg = TEMPLATE.format(**lead)
            writer.writerow({**lead, "message": msg})
    print(csv_path)


if __name__ == "__main__":
    # placeholder leads; replace with real list
    run([
        {"name":"Creator1","handle":"@creator1","niche":"gaming","rate":"150"},
        {"name":"Creator2","handle":"@creator2","niche":"fashion","rate":"200"}
    ])

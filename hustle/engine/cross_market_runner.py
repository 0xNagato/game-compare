#!/usr/bin/env python3
"""
Cross-market floor arbitrage scanner.
Provide a JSON file with collection mappings, then compare Magic Eden vs Tensor floors.
"""

import argparse
import json
import sys
from hustle.engine.market_data import cross_market_floor_arb


def parse_args():
    p = argparse.ArgumentParser(description="Cross-market floor arbitrage scanner")
    p.add_argument("--collections", required=True, help="Path to collections JSON")
    p.add_argument("--min-diff", type=float, default=0.0, help="Minimum floor diff in SOL")
    p.add_argument("--use-shyft", action="store_true", help="Use Shyft+Helius mint discovery when available")
    return p.parse_args()


def main():
    args = parse_args()
    with open(args.collections, "r") as f:
        collections = json.load(f)
    results = cross_market_floor_arb(collections, min_diff_sol=args.min_diff, use_shyft=args.use_shyft)
    print(json.dumps(results))


if __name__ == "__main__":
    main()

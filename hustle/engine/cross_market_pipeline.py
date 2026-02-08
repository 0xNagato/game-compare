#!/usr/bin/env python3
"""
Cross-market Solana NFT arbitrage pipeline (low-budget).
- Seeds mint list from ME listings or Helius DAS (if collection_address provided).
- Queries Shyft GraphQL in chunks for ME/Tensor/Sniper listings.
- Computes cross-market spreads and validates results.

Requires env:
- SHYFT_API_KEY
- SHYFT_GRAPHQL_ENDPOINT
Optional:
- HELIUS_API_KEY (for collection_address mint discovery)
"""

import argparse
import json
import os
import time
import urllib.request
from collections import defaultdict

from hustle.engine.market_data import helius_collection_mints

LAMPORTS = 1_000_000_000


def http_get_json(url, timeout=20):
    req = urllib.request.Request(url, headers={"User-Agent": "Mozilla/5.0", "Accept": "application/json"})
    with urllib.request.urlopen(req, timeout=timeout) as r:
        return json.load(r)


def me_collections(limit=200, offset_start=0):
    # ME requires limit multiple of 20, offset multiple of limit
    limit = max(20, (limit // 20) * 20)
    offset_start = max(0, (offset_start // 20) * 20)
    collections = []
    for offset in range(offset_start, offset_start + limit, 20):
        collections.extend(http_get_json(f"https://api-mainnet.magiceden.dev/v2/collections?offset={offset}&limit=20"))
        time.sleep(0.02)
    return collections


def seed_mints_from_me(symbol, per_collection=50):
    try:
        listings = http_get_json(
            f"https://api-mainnet.magiceden.dev/v2/collections/{symbol}/listings?offset=0&limit={per_collection}"
        )
    except Exception:
        return []

    mints = []
    for l in listings:
        token = l.get("token") or {}
        mint = token.get("mintAddress") or l.get("tokenMint")
        if mint:
            mints.append(mint)
    return mints


def shyft_batch_query(mints, api_key, endpoint, timeout=60):
    query = """
    query Market($mints: [String!]) {
      MAGIC_EDEN_V2_SellerTradeStateV2(where: {tokenMint: {_in: $mints}}) { tokenMint buyerPrice }
      Tensor_SingleListing(where: {nftMint: {_in: $mints}}) { nftMint price }
      SNIPER_MARKET_SOLNFTOrderV1(where: {nftMint: {_in: $mints}}) { nftMint price }
    }
    """
    payload = {"query": query, "variables": {"mints": mints}}
    headers = {
        "content-type": "application/json",
        "x-api-key": api_key or "",
        "User-Agent": "Mozilla/5.0",
    }
    req = urllib.request.Request(endpoint, data=json.dumps(payload).encode("utf-8"), headers=headers)
    with urllib.request.urlopen(req, timeout=timeout) as r:
        return json.load(r)


def compute_spreads(prices, mint_to_name, min_spread):
    results = []
    for mint, p in prices.items():
        mins = {k: (min(v) / LAMPORTS if v else None) for k, v in p.items()}
        avail = {k: v for k, v in mins.items() if v is not None}
        if len(avail) < 2:
            continue
        min_mkt = min(avail, key=lambda k: avail[k])
        max_mkt = max(avail, key=lambda k: avail[k])
        diff = avail[max_mkt] - avail[min_mkt]
        if diff < min_spread:
            continue
        results.append({
            "name": mint_to_name.get(mint, mint),
            "mint": mint,
            "buy_market": min_mkt,
            "sell_market": max_mkt,
            "buy_price_sol": round(avail[min_mkt], 6),
            "sell_price_sol": round(avail[max_mkt], 6),
            "spread_sol": round(diff, 6),
        })
    return results


def validate_results(results, min_spread):
    for r in results:
        assert r["buy_price_sol"] <= r["sell_price_sol"], "buy > sell"
        assert r["spread_sol"] + 1e-9 >= min_spread, "spread below threshold"
    return True


def parse_args():
    p = argparse.ArgumentParser(description="Cross-market NFT arbitrage pipeline")
    p.add_argument("--collections", help="JSON file with collection entries")
    p.add_argument("--me-collections", type=int, default=200, help="Count of ME collections to seed from if no file")
    p.add_argument("--me-offset", type=int, default=0, help="Offset into ME collections list (multiple of 20)")
    p.add_argument("--per-collection", type=int, default=50, help="Listings per ME collection for mint seeding")
    p.add_argument("--mint-limit", type=int, default=500, help="Total mint cap")
    p.add_argument("--batch-size", type=int, default=200, help="Shyft mint batch size")
    p.add_argument("--min-spread", type=float, default=0.01, help="Minimum spread in SOL")
    return p.parse_args()


def main():
    args = parse_args()
    api_key = os.getenv("SHYFT_API_KEY")
    endpoint = os.getenv("SHYFT_GRAPHQL_ENDPOINT")
    if not api_key or not endpoint:
        raise SystemExit("Missing SHYFT_API_KEY or SHYFT_GRAPHQL_ENDPOINT")

    mint_to_name = {}
    mints = []

    # Load collections or seed from ME
    collections = []
    if args.collections:
        with open(args.collections, "r") as f:
            collections = json.load(f)
    else:
        collections = [{"magiceden_symbol": c.get("symbol"), "name": c.get("name")} for c in me_collections(args.me_collections, args.me_offset)]

    for c in collections:
        if len(mints) >= args.mint_limit:
            break
        name = c.get("name") or c.get("magiceden_symbol") or c.get("collection_address")
        col_addr = c.get("collection_address")
        me_sym = c.get("magiceden_symbol")

        # Prefer Helius collection discovery
        if col_addr and os.getenv("HELIUS_API_KEY"):
            try:
                col_mints = helius_collection_mints(col_addr, max_pages=2, limit=1000)
                for m in col_mints:
                    if m not in mint_to_name:
                        mint_to_name[m] = name
                        mints.append(m)
                        if len(mints) >= args.mint_limit:
                            break
            except Exception:
                pass

        if len(mints) >= args.mint_limit:
            break

        if me_sym:
            for m in seed_mints_from_me(me_sym, per_collection=args.per_collection):
                if m not in mint_to_name:
                    mint_to_name[m] = name
                    mints.append(m)
                    if len(mints) >= args.mint_limit:
                        break

        time.sleep(0.05)

    # Shyft batching
    prices = defaultdict(lambda: {"me": [], "tensor": [], "sniper": []})
    for i in range(0, len(mints), args.batch_size):
        chunk = mints[i : i + args.batch_size]
        data = shyft_batch_query(chunk, api_key, endpoint)
        me = data.get("data", {}).get("MAGIC_EDEN_V2_SellerTradeStateV2", [])
        te = data.get("data", {}).get("Tensor_SingleListing", [])
        sn = data.get("data", {}).get("SNIPER_MARKET_SOLNFTOrderV1", [])

        for x in me:
            if x.get("buyerPrice") is not None:
                prices[x["tokenMint"]]["me"].append(float(x["buyerPrice"]))
        for x in te:
            if x.get("price") is not None:
                prices[x["nftMint"]]["tensor"].append(float(x["price"]))
        for x in sn:
            if x.get("price") is not None:
                prices[x["nftMint"]]["sniper"].append(float(x["price"]))

        time.sleep(0.05)

    results = compute_spreads(prices, mint_to_name, args.min_spread)
    validate_results(results, args.min_spread)

    print(json.dumps(results))


if __name__ == "__main__":
    main()

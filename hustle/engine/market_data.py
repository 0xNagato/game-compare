#!/usr/bin/env python3
"""
Live marketplace data adapters (Solana).
Currently supported:
- Magic Eden (public v2 API)
- Tensor (public REST API)
Optional:
- Shyft GraphQL aggregator (requires SHYFT_GRAPHQL_ENDPOINT + SHYFT_API_KEY)
- Helius DAS (requires HELIUS_API_KEY) for collection mint discovery
"""

import json
import os
import urllib.request
from urllib.error import HTTPError, URLError

LAMPORTS_PER_SOL = 1_000_000_000

DEFAULT_HEADERS = {
    "User-Agent": "Mozilla/5.0 (compatible; HustleEngine/1.0; +https://openclaw.ai)",
    "Accept": "application/json",
}


def http_get_json(url, headers=None, timeout=20, method=None, body=None):
    headers = {**DEFAULT_HEADERS, **(headers or {})}
    data = None
    if body is not None:
        data = json.dumps(body).encode("utf-8")
        headers.setdefault("content-type", "application/json")
    req = urllib.request.Request(url, headers=headers, data=data, method=method)
    with urllib.request.urlopen(req, timeout=timeout) as r:
        return json.load(r)


# ------------------ Magic Eden ------------------

def magiceden_stats(symbol):
    url = f"https://api-mainnet.magiceden.dev/v2/collections/{symbol}/stats"
    return http_get_json(url)


def magiceden_listings(symbol, limit=100, offset=0):
    url = f"https://api-mainnet.magiceden.dev/v2/collections/{symbol}/listings?offset={offset}&limit={limit}"
    return http_get_json(url)


def magiceden_floor_sol(symbol):
    stats = magiceden_stats(symbol)
    floor_lamports = stats.get("floorPrice") or 0
    if floor_lamports > 0:
        return floor_lamports / LAMPORTS_PER_SOL
    # fallback to listings if stats floor is missing
    listings = magiceden_listings(symbol, limit=100)
    prices = [l.get("price") for l in listings if l.get("price") is not None]
    return min(prices) if prices else None


# ------------------ Tensor ------------------

TENSOR_API = "https://api.tensor.so/sol"


def tensor_floor_sol(collection_id):
    """
    Tensor REST API:
    GET https://api.tensor.so/sol/collections/<collection_id>/floor
    Response includes `price` in lamports.
    """
    url = f"{TENSOR_API}/collections/{collection_id}/floor"
    data = http_get_json(url)
    # common fields: price, priceUnit
    price = data.get("price")
    if price is None:
        return None
    return float(price) / LAMPORTS_PER_SOL


# ------------------ Helius DAS (optional) ------------------

def helius_rpc_url():
    api_key = os.getenv("HELIUS_API_KEY")
    if not api_key:
        raise RuntimeError("HELIUS_API_KEY not set")
    return f"https://mainnet.helius-rpc.com/?api-key={api_key}"


def helius_get_assets_by_group(collection_address, page=1, limit=1000):
    url = helius_rpc_url()
    body = {
        "jsonrpc": "2.0",
        "id": "1",
        "method": "getAssetsByGroup",
        "params": {
            "groupKey": "collection",
            "groupValue": collection_address,
            "page": page,
            "limit": limit,
        },
    }
    return http_get_json(url, method="POST", body=body, timeout=30)


def helius_collection_mints(collection_address, max_pages=5, limit=1000):
    mints = []
    for page in range(1, max_pages + 1):
        data = helius_get_assets_by_group(collection_address, page=page, limit=limit)
        items = data.get("result", {}).get("items", [])
        if not items:
            break
        for item in items:
            mint = item.get("id")
            if mint:
                mints.append(mint)
        if len(items) < limit:
            break
    return mints


# ------------------ Shyft (optional) ------------------

def shyft_graphql_query(query, variables=None):
    endpoint = os.getenv("SHYFT_GRAPHQL_ENDPOINT")
    api_key = os.getenv("SHYFT_API_KEY")
    if not endpoint or not api_key:
        raise RuntimeError("SHYFT_GRAPHQL_ENDPOINT/SHYFT_API_KEY not set")
    headers = {
        "x-api-key": api_key,
        "content-type": "application/json",
    }
    payload = {"query": query, "variables": variables or {}}
    return http_get_json(endpoint, headers=headers, method="POST", body=payload, timeout=30)


def shyft_market_floors_for_mints(mints):
    query = """
    query MarketFloors($mints: [String!]) {
      MAGIC_EDEN_V2_SellerTradeStateV2(where: {tokenMint: {_in: $mints}}) {
        tokenMint
        buyerPrice
      }
      Tensor_SingleListing(where: {nftMint: {_in: $mints}}) {
        nftMint
        price
      }
      SNIPER_MARKET_SOLNFTOrderV1(where: {nftMint: {_in: $mints}}) {
        nftMint
        price
      }
    }
    """
    data = shyft_graphql_query(query, {"mints": mints})
    me = data.get("data", {}).get("MAGIC_EDEN_V2_SellerTradeStateV2", [])
    te = data.get("data", {}).get("Tensor_SingleListing", [])
    sn = data.get("data", {}).get("SNIPER_MARKET_SOLNFTOrderV1", [])

    def min_price(arr, key):
        vals = []
        for x in arr:
            v = x.get(key)
            if v is not None:
                try:
                    vals.append(float(v))
                except Exception:
                    pass
        return min(vals) / LAMPORTS_PER_SOL if vals else None

    return {
        "magiceden": min_price(me, "buyerPrice"),
        "tensor": min_price(te, "price"),
        "sniper": min_price(sn, "price"),
    }


# ------------------ Cross-market helpers ------------------

def cross_market_floor_arb(collections, min_diff_sol=0.0, use_shyft=False):
    """
    collections: list of dicts with keys:
      - name
      - magiceden_symbol (optional)
      - tensor_collection (optional)
      - collection_address (optional, for Shyft+Helius mint discovery)

    Returns list of opportunities where abs(ME_floor - Tensor_floor) >= min_diff_sol.
    """
    results = []
    for c in collections:
        name = c.get("name") or c.get("magiceden_symbol") or c.get("tensor_collection")
        me_sym = c.get("magiceden_symbol")
        te_col = c.get("tensor_collection")
        col_addr = c.get("collection_address")

        me_floor = None
        te_floor = None

        if use_shyft and col_addr:
            try:
                mints = helius_collection_mints(col_addr)
                floors = shyft_market_floors_for_mints(mints)
                me_floor = floors.get("magiceden")
                te_floor = floors.get("tensor")
            except Exception:
                me_floor = None
                te_floor = None

        if me_floor is None and me_sym:
            try:
                me_floor = magiceden_floor_sol(me_sym)
            except Exception:
                me_floor = None

        if te_floor is None and te_col:
            try:
                te_floor = tensor_floor_sol(te_col)
            except Exception:
                te_floor = None

        if me_floor is None or te_floor is None:
            continue

        diff = abs(me_floor - te_floor)
        if diff >= min_diff_sol:
            results.append({
                "name": name,
                "magiceden_floor_sol": round(me_floor, 9),
                "tensor_floor_sol": round(te_floor, 9),
                "abs_diff_sol": round(diff, 9),
            })

    return results

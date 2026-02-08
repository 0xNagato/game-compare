import json
import os
import time
import re
import sys
import subprocess
import urllib.request
from hustle.engine.base import BaseSolver
from hustle.engine.market_data import helius_collection_mints, shyft_market_floors_for_mints

class OTGSolver(BaseSolver):
    """
    CHROME-DEVTOOLS POWERED: Cross-Chain Solana <-> Gunz Arbitrage Solver.
    Uses chrome-devtools-mcp to scrape live marketplace prices from the active browser tab.
    """
    def __init__(self):
        super().__init__("Off the Grid")
        self.tavily_key = os.getenv("TAVILY_API_KEY")
        self.native_floor_price = 18.0
        self.marketplace_url = "https://opensea.io/collection/off-the-grid"
        self.solana_marketplace_url = "https://www.tensor.trade/trade/off_the_grid"
        self.opensea_contract = "0x9ed98e159be43a8d42b64053831fcae5e4d7d271"  # GUNZ chain

    def fetch_data(self):
        print(f"📡 DEVTOOLS SCAN: Fetching Native GUNZ and Solana data...", file=sys.stderr)
        
        # 1. Try Chrome DevTools First (Primary)
        solana_data = self._get_solana_data_devtools()

        # 2. Fallback to OpenSea floor from env (Secondary)
        if not solana_data:
            solana_data = self._get_solana_data_env()

        # 3. Fallback to Shyft (Tertiary)
        if not solana_data:
            solana_data = self._get_solana_data_shyft()

        # 4. Fallback to Tavily (Quaternary)
        if not solana_data and self.tavily_key:
            print("⚠️ DEVTOOLS BLIND: Falling back to Tavily Scraper...", file=sys.stderr)
            solana_data = self._get_solana_data_tavily()

        if not solana_data:
            print("❌ ERROR: All market scans failed.", file=sys.stderr)
            return {"native": [], "solana": [], "exchange_rate": 0}
        
        return {
            "native": [], 
            "solana": solana_data,
            "exchange_rate": 500.0
        }

    def _get_solana_data_devtools(self):
        """Scrape market data via Chrome DevTools MCP from the active tab."""
        if os.getenv("HUSTLE_NO_BROWSER") == "1":
            return []
        try:
            cmd = ["mcporter", "call", "chrome-devtools.take_snapshot", "verbose=true"]
            res = subprocess.check_output(cmd, text=True, timeout=20)
            text = res

            # Prefer GUN prices if present on OpenSea/GUNZ listings
            gun_matches = re.findall(r'(\d+\.\d+)\s*GUN', text, re.IGNORECASE)
            if gun_matches:
                prices = [float(p) for p in gun_matches]
                min_price = min(prices)
                print(f"✅ DEVTOOLS: Detected floor from active tab: {min_price} GUN", file=sys.stderr)
                return [{"name": "OTG_LIVE_ASSET", "price_sol": min_price, "currency": "GUN"}]

            # Fallback to SOL
            sol_matches = re.findall(r'(\d+\.\d+)\s*SOL', text, re.IGNORECASE)
            if sol_matches:
                prices = [float(p) for p in sol_matches]
                min_price = min(prices)
                print(f"✅ DEVTOOLS: Detected floor from active tab: {min_price} SOL", file=sys.stderr)
                return [{"name": "OTG_LIVE_ASSET", "price_sol": min_price, "currency": "SOL"}]
        except Exception as e:
            print(f"⚠️ DevTools Error: {e}", file=sys.stderr)
        return []

    def _get_solana_data_env(self):
        """Use pre-fetched OpenSea floor from environment (GUN)."""
        try:
            floor = os.getenv("OTG_OPENSEA_FLOOR_GUN")
            if not floor:
                return []
            price = float(floor)
            print(f"✅ ENV: Using OpenSea floor from env: {price} GUN", file=sys.stderr)
            return [{"name": "OTG_OPENSEA_FLOOR", "price_sol": price, "currency": "GUN"}]
        except Exception:
            return []

    def _get_solana_data_shyft(self):
        """Fetch market data via Shyft GraphQL (no browser required)."""
        try:
            # Require Shyft configuration
            if not os.getenv("SHYFT_API_KEY") or not os.getenv("SHYFT_GRAPHQL_ENDPOINT"):
                return []

            # Try Helius collection discovery if address is provided
            collection_address = os.getenv("OTG_COLLECTION_ADDRESS")
            mints = []
            if collection_address and os.getenv("HELIUS_API_KEY"):
                mints = helius_collection_mints(collection_address, max_pages=3, limit=1000)

            # Fallback: pull some mints from Magic Eden listings (if present)
            if not mints:
                try:
                    req = urllib.request.Request(
                        "https://api-mainnet.magiceden.dev/v2/collections/off_the_grid/listings?offset=0&limit=50",
                        headers={'User-Agent': 'Mozilla/5.0', 'Accept': 'application/json'}
                    )
                    with urllib.request.urlopen(req, timeout=20) as r:
                        listings = json.load(r)
                    for l in listings:
                        token = l.get('token') or {}
                        mint = token.get('mintAddress') or l.get('tokenMint')
                        if mint:
                            mints.append(mint)
                except Exception:
                    mints = []

            if not mints:
                return []

            # Limit mint batch to avoid timeouts
            mints = mints[:200]

            floors = shyft_market_floors_for_mints(mints)
            # Prefer Tensor floor; else take min available
            price = floors.get("tensor")
            if price is None:
                vals = [v for v in floors.values() if v is not None]
                price = min(vals) if vals else None
            if not price:
                return []

            print(f"✅ SHYFT: Detected OTG floor: {price} SOL", file=sys.stderr)
            return [{"name": "OTG_SHYFT_FLOOR", "price_sol": price, "currency": "SOL"}]

        except Exception as e:
            print(f"⚠️ Shyft Error: {e}", file=sys.stderr)
            return []

    def _get_solana_data_tavily(self):
        """Scrape market data via Tavily's search API."""
        try:
            query = f"tensor.trade Off The Grid collection floor price"
            url = "https://api.tavily.com/search"
            data = json.dumps({
                "api_key": self.tavily_key,
                "query": query,
                "search_depth": "advanced",
                "include_raw_content": True
            }).encode('utf-8')
            
            req = urllib.request.Request(url, data=data, headers={'Content-Type': 'application/json'})
            with urllib.request.urlopen(req) as response:
                res = json.loads(response.read().decode('utf-8'))
                
                results_list = res.get('results', [])
                raw_contents = [r.get('raw_content') for r in results_list if r.get('raw_content') is not None]
                content = " ".join(raw_contents)
                
                matches = re.findall(r'(?:floor|price).*?(\d+\.\d+)\s*SOL', content, re.IGNORECASE)
                if matches:
                    price = float(matches[0])
                    print(f"✅ TAVILY: Detected floor via web search: {price} SOL", file=sys.stderr)
                    if price > 0.05:
                         print(f"⚠️ TAVILY: Price {price} SOL is too high for <$5 hustle. Skipping.", file=sys.stderr)
                         return []
                    return [{"name": "OTG_FLOOR_ASSET", "price_sol": price, "currency": "SOL"}]
        except Exception as e:
            print(f"❌ Tavily Error: {e}", file=sys.stderr)
        return []

    def solve(self, raw_data):
        results = []
        exchange_rate = raw_data.get("exchange_rate", 500.0)
        solana_items = raw_data.get("solana", [])

        for s_item in solana_items:
            # If we already have GUN pricing from OpenSea/GUNZ, skip SOL conversion
            if s_item.get('currency') == 'GUN':
                price_gun_equiv = s_item['price_sol']
            else:
                price_gun_equiv = s_item['price_sol'] * exchange_rate

            target_floor = self.native_floor_price
            profit = target_floor - price_gun_equiv
            roi = (profit / price_gun_equiv) * 100 if price_gun_equiv > 0 else 0

            if profit > 2.0:
                results.append({
                    "item": s_item['name'],
                    "source": "CHROME_LIVE" if s_item.get('currency') == 'GUN' else "CHROME_LIVE_SOL",
                    "target": "NATIVE_GUNZ",
                    "buy_price": s_item['price_sol'],
                    "buy_currency": s_item.get('currency', 'SOL'),
                    "sell_price": target_floor,
                    "sell_currency": "GUN",
                    "profit_gun": round(profit, 2),
                    "roi": round(roi, 2),
                    "action": "BUY_BRIDGE_SELL_GUNZ"
                })

        return results

if __name__ == "__main__":
    solver = OTGSolver()
    solver.run()

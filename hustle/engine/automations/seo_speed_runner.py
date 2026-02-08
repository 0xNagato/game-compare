#!/usr/bin/env python3
"""
SEO Speed Runner (Automation #1)
Local-first: drafts SEO articles from a keyword list into a markdown queue.
Does NOT publish externally without explicit approval.
"""
import os, json
from datetime import datetime

OUT_DIR = "/Users/lowkey/Desktop/game-compare/hustle/knowledge/seo_queue"

PROMPT = """
Write a concise, SEO-optimized article draft for the keyword: "{kw}".
- 800-1200 words
- Include H1, H2s, meta title, meta description
- Add 5 FAQs
- Provide internal link ideas
Return Markdown.
"""


def run(keywords):
    os.makedirs(OUT_DIR, exist_ok=True)
    for kw in keywords:
        content = PROMPT.format(kw=kw.strip())
        slug = kw.strip().lower().replace(" ", "-")[:60]
        path = f"{OUT_DIR}/{slug}_{datetime.utcnow().strftime('%Y%m%d_%H%M%S')}.md"
        with open(path, "w") as f:
            f.write(f"# DRAFT PROMPT\n\n{content}\n")
        print(path)


if __name__ == "__main__":
    # placeholder keywords; replace with real list or load from file
    run(["example keyword 1", "example keyword 2"])

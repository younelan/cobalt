#!/usr/bin/env python3
"""Render the small Markdown handbook into dependency-free HTML pages."""

from __future__ import annotations

import html
import re
from pathlib import Path

ROOT = Path(__file__).parent

LOGO_SVG = """<svg viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.35" stroke-linecap="round" aria-hidden="true">
  <ellipse cx="8" cy="3.6" rx="4.6" ry="1.9"/>
  <path d="M3.4 3.6v4.2c0 1.05 2.06 1.9 4.6 1.9s4.6-.85 4.6-1.9V3.6"/>
  <path d="M3.4 7.8v4.2c0 1.05 2.06 1.9 4.6 1.9s4.6-.85 4.6-1.9V7.8"/>
</svg>"""

PAGES = [
    ("index.html", "README.md", "Home"),
    ("getting-started.html", "getting-started.md", "Getting started"),
    ("browsing-and-editing.html", "browsing-and-editing.md", "Browsing and editing"),
    ("compare-and-harmonize.html", "compare-and-harmonize.md", "Compare and harmonize"),
    ("query-builder.html", "query-builder.md", "Query builder"),
    ("sql-console.html", "sql-console.md", "SQL console"),
    ("import-and-export.html", "import-and-export.md", "Import and export"),
    ("users-and-permissions.html", "users-and-permissions.md", "Users and permissions"),
    ("troubleshooting.html", "troubleshooting.md", "Troubleshooting"),
]

CSS = r"""
:root {
  --bg: #f6f8fc;
  --surface: #ffffff;
  --surface-2: #f2f5fb;
  --surface-3: #e8eef9;
  --text: #162033;
  --muted: #5f6b80;
  --faint: #8994a8;
  --line: #dfe5ef;
  --accent: #2457d6;
  --accent-soft: #eaf0ff;
  --accent-line: #c7d6f3;
  --warn-bg: #fff8e7;
  --warn-line: #e8c56b;
  --code-bg: #f1f4f9;
  --radius: 12px;
  --shadow: 0 18px 50px rgb(24 44 86 / 8%);
}
* { box-sizing: border-box; }
html { scroll-behavior: smooth; }
body {
  margin: 0;
  background: var(--bg);
  color: var(--text);
  font: 16px/1.75 -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif;
  -webkit-font-smoothing: antialiased;
}
a { color: var(--accent); text-underline-offset: 3px; }
a:hover { text-decoration-thickness: 2px; }
code, pre { font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace; }
code { padding: 1px 5px; border-radius: 4px; background: var(--code-bg); font-size: .9em; }
pre { overflow: auto; padding: 14px; border: 1px solid var(--line); border-radius: 9px; background: var(--code-bg); }
pre code { padding: 0; background: none; }

.site-header {
  position: sticky;
  top: 0;
  z-index: 10;
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 18px;
  padding: 12px clamp(16px, 4vw, 44px);
  border-bottom: 1px solid var(--line);
  background: rgb(255 255 255 / 92%);
  backdrop-filter: blur(10px);
}
.brand { display: inline-flex; align-items: center; gap: 10px; color: var(--text); text-decoration: none; }
.brand-mark {
  display: grid;
  place-items: center;
  width: 28px;
  height: 28px;
  border-radius: 8px;
  background: var(--accent);
  color: #fff;
  font-weight: 800;
  font-size: 13px;
}
.brand-name { font-weight: 800; letter-spacing: .03em; }
.brand-sub { color: var(--muted); font-size: 12px; }
.header-actions { display: flex; align-items: center; gap: 14px; font-size: 12px; }
.header-actions a { font-weight: 700; text-decoration: none; }
.version { color: var(--faint); font-family: ui-monospace, monospace; font-size: 10px; }

.docs-layout {
  display: grid;
  grid-template-columns: 270px minmax(0, 1fr);
  gap: clamp(26px, 4vw, 48px);
  width: min(1280px, calc(100% - 40px));
  margin: 0 auto;
  padding: 30px 0 70px;
}
.docs-sidebar { position: sticky; top: 82px; align-self: start; }
.docs-nav { display: grid; gap: 3px; }
.docs-nav a {
  padding: 8px 11px;
  border-radius: 7px;
  color: var(--muted);
  font-size: 13px;
  text-decoration: none;
}
.docs-nav a:hover { background: var(--accent-soft); color: var(--accent); }
.docs-nav a.is-active { background: var(--accent-soft); color: var(--accent); font-weight: 700; }
.side-title {
  margin: 0 0 10px;
  color: var(--faint);
  font-size: 9px;
  font-weight: 800;
  letter-spacing: .12em;
  text-transform: uppercase;
}
.source-link {
  display: inline-block;
  margin-top: 18px;
  color: var(--faint);
  font-size: 10px;
}
.page-toc { display: grid; gap: 2px; margin-top: 22px; }
.page-toc a {
  display: block;
  padding: 4px 10px;
  color: var(--muted);
  font-size: 11px;
  line-height: 1.4;
  text-decoration: none;
}
.page-toc a:hover { color: var(--accent); }

.docs-main { min-width: 0; }
.breadcrumbs { margin-bottom: 12px; color: var(--faint); font-size: 11px; }
.breadcrumbs a { color: var(--muted); text-decoration: none; }
.docs-main article {
  padding: clamp(26px, 4vw, 48px);
  border: 1px solid var(--line);
  border-radius: var(--radius);
  background: var(--surface);
  box-shadow: var(--shadow);
}
.docs-main h1 { margin: 0 0 12px; font-size: clamp(32px, 4.5vw, 43px); line-height: 1.15; letter-spacing: -.02em; }
.docs-main h2 { margin: 38px 0 12px; padding-top: 18px; border-top: 1px solid var(--line); font-size: 22px; line-height: 1.3; }
.docs-main h3 { margin: 28px 0 9px; font-size: 17px; }
.docs-main p { margin: 0 0 13px; }
.docs-main ul, .docs-main ol { margin: 0 0 15px; padding-left: 23px; }
.docs-main li { margin: 4px 0; }
.docs-main li > p { margin: 0; }
.docs-main img { display: block; max-width: 100%; height: auto; margin: 16px 0 6px; border: 1px solid var(--line); border-radius: 9px; }
.docs-main figure { margin: 20px 0; }
.docs-main figcaption { color: var(--faint); font-size: 10px; }
.docs-main blockquote {
  margin: 16px 0;
  padding: 12px 15px;
  border-left: 3px solid var(--warn-line);
  border-radius: 0 7px 7px 0;
  background: var(--warn-bg);
  color: #4f421f;
}
.docs-main blockquote p:last-child { margin-bottom: 0; }
.docs-main hr { border: 0; border-top: 1px solid var(--line); margin: 24px 0; }
.table-wrap { margin: 16px 0; overflow-x: auto; border: 1px solid var(--line); border-radius: 8px; }
table { width: 100%; border-collapse: collapse; font-size: 13px; }
th, td { padding: 9px 11px; border-bottom: 1px solid var(--line); text-align: left; vertical-align: top; }
th { background: #f2f5fb; color: var(--muted); font-size: 10px; letter-spacing: .04em; text-transform: uppercase; }
tr:last-child td { border-bottom: 0; }
.pager { display: flex; justify-content: space-between; gap: 12px; margin-top: 18px; }
.pager a {
  display: inline-block;
  padding: 8px 12px;
  border: 1px solid var(--line);
  border-radius: 7px;
  background: var(--surface);
  color: var(--muted);
  font-size: 11px;
  text-decoration: none;
}
.pager a:hover { border-color: var(--accent); color: var(--accent); }
.footer-note { margin-top: 22px; color: var(--faint); font-size: 10px; }

/* Editorial layer */
body {
  background:
    radial-gradient(circle at 12% -5%, #dce8ff 0, transparent 34%),
    radial-gradient(circle at 88% 3%, #e7efff 0, transparent 30%),
    var(--bg);
}
.site-header {
  border-bottom: 0;
  background: linear-gradient(115deg, #08152f 0%, #0e2a5c 58%, #123b82 100%);
  color: #fff;
  box-shadow: 0 10px 32px rgb(8 21 47 / 18%);
}
.brand, .brand:hover { color: #fff; }
.brand-mark { width: 36px; height: 36px; padding: 8px; border-radius: 10px; background: linear-gradient(135deg, #2457d6, #16b9d4); color: #fff; box-shadow: 0 10px 22px -10px #123b82, inset 0 1px 0 rgb(255 255 255 / 35%); }
.brand-mark svg { width: 20px; height: 20px; }
.brand-name { font-size: 14px; letter-spacing: .12em; }
.brand-sub { font-size: 12px; }
.brand-sub { color: #aebfe4; }
.header-actions { color: #c5d3ef; }
.header-actions a { color: #fff; }
.version { color: #8fa5d2; }

.docs-sidebar {
  padding: 17px 13px;
  border: 1px solid var(--line);
  border-radius: 13px;
  background: rgb(255 255 255 / 82%);
  box-shadow: 0 10px 32px rgb(24 44 86 / 5%);
  backdrop-filter: blur(8px);
}
.docs-nav { counter-reset: docsnav; }
.docs-nav a { display: flex; align-items: center; gap: 8px; }
.docs-nav a::before {
  counter-increment: docsnav;
  content: counter(docsnav, decimal-leading-zero);
  color: var(--faint);
  font-family: ui-monospace, monospace;
  font-size: 8px;
  letter-spacing: .04em;
}
.docs-nav a.is-active::before { color: var(--accent); }
.docs-nav a.is-active { box-shadow: inset 2px 0 0 var(--accent); }
.page-toc { border-top: 1px solid var(--line); padding-top: 14px; }

.docs-main article {
  border-radius: 16px;
  box-shadow: 0 24px 70px rgb(17 39 82 / 10%);
}
.docs-main article { counter-reset: docs-section; }
.docs-main h2 { display: flex; align-items: center; gap: 9px; }
.docs-main h2::before {
  counter-increment: docs-section;
  content: counter(docs-section, decimal-leading-zero);
  color: var(--accent);
  font-family: ui-monospace, monospace;
  font-size: 10px;
  letter-spacing: .04em;
}
.docs-main h1 + p { font-size: 18px; line-height: 1.7; color: var(--muted); }
.docs-main h1 { letter-spacing: -.035em; }
.docs-main a { font-weight: 550; }
.docs-main blockquote {
  position: relative;
  padding-left: 42px;
  background: linear-gradient(90deg, #fff7df, #fffdf6);
}
.docs-main blockquote::before {
  content: "!";
  position: absolute;
  left: 14px;
  top: 12px;
  display: grid;
  place-items: center;
  width: 17px;
  height: 17px;
  border-radius: 50%;
  background: #e7bb4d;
  color: #fff;
  font-size: 11px;
  font-weight: 900;
}
.docs-main figure { margin: 24px 0; }
.docs-main figure img {
  margin: 0;
  border-color: #cbd6e7;
  box-shadow: 0 16px 38px rgb(25 48 92 / 14%);
}
.docs-main figcaption {
  margin-top: 7px;
  padding-left: 2px;
  letter-spacing: .02em;
}
.docs-main table { background: #fff; }
.docs-main th { background: #eef3fb; }

.docs-hero {
  position: relative;
  overflow: hidden;
  margin-bottom: 18px;
  padding: clamp(28px, 5vw, 50px);
  border-radius: 18px;
  background:
    radial-gradient(circle at 92% 8%, rgb(34 211 238 / 38%), transparent 25%),
    radial-gradient(circle at 70% -12%, rgb(124 58 237 / 28%), transparent 32%),
    radial-gradient(circle at 88% 18%, rgb(89 141 255 / 42%), transparent 27%),
    linear-gradient(125deg, #081b42 0%, #123b82 58%, #245ed1 100%);
  color: #fff;
  box-shadow: 0 26px 70px rgb(9 30 70 / 24%);
}
.docs-hero::after {
  content: "";
  position: absolute;
  right: -55px;
  bottom: -80px;
  width: 230px;
  height: 230px;
  border: 1px solid rgb(255 255 255 / 18%);
  border-radius: 50%;
  box-shadow: 0 0 0 28px rgb(255 255 255 / 4%), 0 0 0 56px rgb(255 255 255 / 3%);
}
.hero-logo {
  position: absolute;
  top: 34px;
  right: 54px;
  width: 180px;
  height: 180px;
  color: #fff;
  opacity: .13;
  transform: rotate(-7deg);
}
.hero-kicker {
  display: inline-block;
  margin-bottom: 11px;
  color: #b7ccff;
  font-family: ui-monospace, monospace;
  font-size: 9px;
  font-weight: 700;
  letter-spacing: .15em;
  text-transform: uppercase;
}
.docs-hero h1 {
  position: relative;
  z-index: 1;
  max-width: 680px;
  margin: 0;
  color: #fff;
  font-size: clamp(36px, 5.2vw, 56px);
  line-height: 1.03;
}
.docs-hero p {
  position: relative;
  z-index: 1;
  max-width: 600px;
  margin: 16px 0 24px;
  color: #d4e0f8;
  font-size: 17px;
  line-height: 1.7;
}
.docs-main .docs-hero h1 + p { color: #d4e0f8; font-size: 17px; line-height: 1.7; }
.hero-actions { position: relative; z-index: 1; display: flex; gap: 9px; flex-wrap: wrap; }
.hero-actions a {
  display: inline-block;
  padding: 8px 13px;
  border: 1px solid rgb(255 255 255 / 35%);
  border-radius: 7px;
  color: #fff;
  font-size: 11px;
  font-weight: 750;
  text-decoration: none;
}
.hero-actions a.is-primary { border-color: #fff; background: #fff; color: #143a80; }
.hero-actions a:hover { transform: translateY(-1px); }
.hero-stats { position: relative; z-index: 1; display: flex; gap: 7px; flex-wrap: wrap; margin-top: 18px; }
.hero-stats span {
  padding: 4px 8px;
  border: 1px solid rgb(255 255 255 / 22%);
  border-radius: 999px;
  background: rgb(255 255 255 / 8%);
  color: #d9e7ff;
  font-family: ui-monospace, monospace;
  font-size: 9px;
  letter-spacing: .04em;
}

.guide-grid { border: 0; overflow: visible; }
.guide-grid table, .guide-grid tbody { display: block; }
.guide-grid thead { display: none; }
.guide-grid tbody { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 11px; }
.guide-grid tr {
  --card-accent: #2457d6;
  --card-tint: #eef5ff;
  position: relative;
  display: block;
  padding: 18px 19px;
  border: 1px solid var(--line);
  border-top: 3px solid var(--card-accent);
  border-radius: 11px;
  background: linear-gradient(150deg, #fff 18%, var(--card-tint) 100%);
  transition: border-color .15s ease, transform .15s ease, box-shadow .15s ease;
}
.guide-grid tr:nth-child(1) { --card-accent: #2457d6; --card-tint: #edf4ff; }
.guide-grid tr:nth-child(2) { --card-accent: #0891b2; --card-tint: #e9f9fc; }
.guide-grid tr:nth-child(3) { --card-accent: #7c3aed; --card-tint: #f3efff; }
.guide-grid tr:nth-child(4) { --card-accent: #d97706; --card-tint: #fff7e8; }
.guide-grid tr:nth-child(5) { --card-accent: #059669; --card-tint: #eafaf3; }
.guide-grid tr:nth-child(6) { --card-accent: #db2777; --card-tint: #fdf0f7; }
.guide-grid tr:nth-child(7) { --card-accent: #4f46e5; --card-tint: #eff0ff; }
.guide-grid tr:nth-child(8) { --card-accent: #0d9488; --card-tint: #e8fbf7; }
.guide-grid tr:hover {
  transform: translateY(-2px);
  border-color: var(--card-accent);
  box-shadow: 0 13px 30px rgb(33 68 140 / 10%);
}
.guide-grid td { display: block; padding: 0; border: 0; }
.guide-grid td:first-child a {
  padding-right: 22px;
  color: var(--text);
  font-size: 15px;
  font-weight: 750;
  text-decoration: none;
}
.guide-grid td:first-child a::after {
  content: "↗";
  position: absolute;
  top: 15px;
  right: 16px;
  color: var(--card-accent);
  font-size: 14px;
}
.guide-grid td:last-child { margin-top: 8px; color: var(--muted); font-size: 12px; line-height: 1.65; }
.guide-grid tbody { counter-reset: guidecard; }
.guide-grid tr { counter-increment: guidecard; }
.guide-grid td:first-child a::before {
  content: counter(guidecard, decimal-leading-zero);
  display: block;
  margin-bottom: 7px;
  color: var(--card-accent);
  font-family: ui-monospace, monospace;
  font-size: 9px;
  font-weight: 600;
  letter-spacing: .06em;
}

.pager a { border-radius: 8px; font-weight: 700; }
.pager a:hover { box-shadow: 0 7px 18px rgb(36 87 214 / 12%); }

@media (max-width: 820px) {
  .docs-layout { grid-template-columns: 1fr; width: min(100% - 24px, 760px); padding-top: 18px; }
  .docs-sidebar { position: static; }
  .docs-nav { display: flex; flex-wrap: wrap; }
  .docs-nav a { border: 1px solid var(--line); background: var(--surface); }
  .side-title, .source-link, .page-toc { display: none; }
  .docs-main article { padding: 20px; }
  .site-header { padding: 10px 14px; }
  .brand-sub, .version { display: none; }
  .docs-sidebar { padding: 12px; }
  .guide-grid tbody { grid-template-columns: 1fr; }
  .docs-hero { padding: 26px 22px; }
  .hero-logo { display: none; }
  .docs-main h2 { align-items: flex-start; }
}
@media print {
  .site-header, .docs-sidebar, .pager, .source-link { display: none; }
  .docs-layout { display: block; width: 100%; padding: 0; }
  .docs-main article { border: 0; box-shadow: none; padding: 0; }
}
"""


def esc(text: str) -> str:
    return html.escape(text, quote=False)


def link_target(url: str) -> str:
    url = url.strip()

    if url in ("README.md", "./README.md"):
        return "index.html"

    if url == "../README.md":
        return "../index.php"

    if url.endswith(".md"):
        return url[:-3] + ".html"

    return url


def inline(text: str) -> str:
    text = esc(text)
    text = re.sub(
        r"!\[([^\]]*)\]\(([^)]+)\)",
        lambda m: f'<img src="{link_target(m.group(2))}" alt="{m.group(1)}">',
        text,
    )
    text = re.sub(
        r"\[([^\]]+)\]\(([^)]+)\)",
        lambda m: f'<a href="{link_target(m.group(2))}">{m.group(1)}</a>',
        text,
    )
    text = re.sub(r"\*\*(.+?)\*\*", r"<strong>\1</strong>", text)
    text = re.sub(r"`(.+?)`", r"<code>\1</code>", text)
    return text


def slug(text: str) -> str:
    value = re.sub(r"[^a-z0-9]+", "-", text.lower()).strip("-")
    return value or "section"


def render_table(lines: list[str]) -> str:
    rows = []

    for line in lines:
        cells = [cell.strip() for cell in line.strip().strip("|").split("|")]
        rows.append(cells)

    if len(rows) < 2:
        return ""

    head = rows[0]
    body = rows[2:]
    table_class = "table-wrap guide-grid" if head[0].strip().lower() == "guide" else "table-wrap"
    out = [f'<div class="{table_class}"><table><thead><tr>']

    for cell in head:
        out.append(f"<th>{inline(cell)}</th>")

    out.append("</tr></thead><tbody>")

    for row in body:
        out.append("<tr>")
        for cell in row:
            out.append(f"<td>{inline(cell)}</td>")
        out.append("</tr>")

    out.append("</tbody></table></div>")
    return "".join(out)


def is_block_start(lines: list[str], index: int) -> bool:
    line = lines[index]
    return bool(
        re.match(r"^#{1,3}\s", line)
        or line.startswith(">")
        or line.startswith("![")
        or line.startswith("|")
        or re.match(r"^[-*]\s", line)
        or re.match(r"^\d+\.\s", line)
        or line.strip() == "---"
    )


def render_blocks(lines: list[str]) -> str:
    out: list[str] = []
    i = 0

    while i < len(lines):
        line = lines[i]
        stripped = line.strip()

        if stripped == "":
            i += 1
            continue

        if stripped == "---":
            out.append("<hr>")
            i += 1
            continue

        heading = re.match(r"^(#{1,3})\s+(.*)$", stripped)
        if heading:
            level = len(heading.group(1))
            title = heading.group(2)
            out.append(f'<h{level} id="{slug(title)}">{inline(title)}</h{level}>')
            i += 1
            continue

        if stripped.startswith(">"):
            quote = []
            while i < len(lines) and lines[i].strip().startswith(">"):
                quote.append(re.sub(r"^\s*>\s?", "", lines[i]))
                i += 1
            out.append(f"<blockquote><p>{inline(' '.join(quote).strip())}</p></blockquote>")
            continue

        image = re.match(r"^!\[([^\]]*)\]\(([^)]+)\)$", stripped)
        if image:
            src = link_target(image.group(2))
            caption = image.group(1)
            out.append(
                f'<figure><img src="{src}" alt="{esc(caption)}" loading="lazy">'
                f"<figcaption>{esc(caption)}</figcaption></figure>"
            )
            i += 1
            continue

        if stripped.startswith("|"):
            table = []
            while i < len(lines) and lines[i].strip().startswith("|"):
                table.append(lines[i])
                i += 1
            out.append(render_table(table))
            continue

        unordered = re.match(r"^[-*]\s+(.*)$", stripped)
        ordered = re.match(r"^\d+\.\s+(.*)$", stripped)
        if unordered or ordered:
            tag = "ul" if unordered else "ol"
            items = []
            while i < len(lines):
                candidate = lines[i].strip()
                match = re.match(r"^[-*]\s+(.*)$", candidate) if unordered else re.match(r"^\d+\.\s+(.*)$", candidate)
                if not match:
                    break
                item_text = match.group(1)
                i += 1
                while i < len(lines):
                    continuation = lines[i]
                    if continuation.strip() == "" or is_block_start(lines, i):
                        break
                    item_text += " " + continuation.strip()
                    i += 1
                items.append(f"<li>{inline(item_text)}</li>")
            out.append(f"<{tag}>{''.join(items)}</{tag}>")
            continue

        paragraph = [stripped]
        i += 1
        while i < len(lines) and lines[i].strip() != "" and not is_block_start(lines, i):
            paragraph.append(lines[i].strip())
            i += 1
        out.append(f"<p>{inline(' '.join(paragraph))}</p>")

    return "\n".join(out)


def page_html(filename: str, title: str, body: str, toc: list[tuple[str, str]]) -> str:
    hero = ""
    body_class = ""

    if filename == "index.html":
        body_class = ' class="is-home"'
        match = re.search(r"<h1[^>]*>(.*?)</h1>\s*<p>(.*?)</p>", body, re.S)
        if match:
            hero = (
                '<section class="docs-hero">'
                f'<span class="hero-logo" aria-hidden="true">{LOGO_SVG}</span>'
                '<span class="hero-kicker">Cobalt 0.5 · beginner handbook</span>'
                f"<h1>{match.group(1)}</h1>"
                f"<p>{match.group(2)}</p>"
                '<div class="hero-actions">'
                '<a class="is-primary" href="getting-started.html">Start here</a>'
                '<a href="#guides">Browse the guides</a>'
                "</div>"
                f'<div class="hero-stats"><span>{len(PAGES) - 1} guides</span><span>Beginner friendly</span><span>HTML</span></div>'
                "</section>"
            )
            body = body[:match.start()] + body[match.end():]

    nav = []
    for page_file, _, page_title in PAGES:
        active = ' class="is-active"' if page_file == filename else ""
        nav.append(f'<a href="{page_file}"{active}>{esc(page_title)}</a>')

    page_index = next(i for i, page in enumerate(PAGES) if page[0] == filename)
    pager = []
    if page_index > 0:
        previous = PAGES[page_index - 1]
        pager.append(f'<a href="{previous[0]}">← {esc(previous[2])}</a>')
    else:
        pager.append("<span></span>")
    if page_index < len(PAGES) - 1:
        following = PAGES[page_index + 1]
        pager.append(f'<a href="{following[0]}">{esc(following[2])} →</a>')
    else:
        pager.append("<span></span>")

    toc_html = ""
    if toc:
        toc_html = (
            '<nav class="page-toc" aria-label="On this page"><h2 class="side-title">On this page</h2>'
            + "".join(f'<a href="#{anchor}">{esc(label)}</a>' for anchor, label in toc)
            + "</nav>"
        )

    return f"""<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="color-scheme" content="light">
  <title>{esc(title)} · Cobalt documentation</title>
  <link rel="icon" href="favicon.svg" type="image/svg+xml">
  <link rel="stylesheet" href="docs.css">
</head>
<body{body_class}>
  <header class="site-header">
    <a class="brand" href="index.html">
      <span class="brand-mark">{LOGO_SVG}</span>
      <span><span class="brand-name">COBALT</span> <span class="brand-sub">documentation</span></span>
    </a>
    <div class="header-actions">
      <span class="version">v0.5</span>
      <a href="../index.php">Open Cobalt →</a>
    </div>
  </header>
  <div class="docs-layout">
    <aside class="docs-sidebar">
      <h2 class="side-title">Guides</h2>
      <nav class="docs-nav">{''.join(nav)}</nav>
      {toc_html}
    </aside>
    <main class="docs-main">
      <div class="breadcrumbs"><a href="index.html">Documentation</a> / {esc(title)}</div>
      {hero}
      <article>
        {body}
      </article>
      <nav class="pager">{''.join(pager)}</nav>
      <p class="footer-note">Cobalt 0.5 · <a href="../index.php">Open Cobalt</a></p>
    </main>
  </div>
</body>
</html>
"""


def main() -> None:
    for filename, source_name, title in PAGES:
        source = ROOT / source_name
        lines = source.read_text(encoding="utf-8").splitlines()
        body = render_blocks(lines)
        toc = []
        for line in lines:
            match = re.match(r"^##\s+(.*)$", line.strip())
            if match:
                toc.append((slug(match.group(1)), match.group(1)))
        (ROOT / filename).write_text(page_html(filename, title, body, toc), encoding="utf-8")
        print(f"{source_name} -> {filename}")

    (ROOT / "docs.css").write_text(CSS.strip() + "\n", encoding="utf-8")
    print("docs.css")


if __name__ == "__main__":
    main()

#!/usr/bin/env python3
"""Merge Nov/Dec 2026 released rows from PRIVATE PURCHASE PRICES into the units snapshot.

The Car Sales report reads storage/app/excel_units_snapshot.json, not the purchase-prices
workbook. Those released tabs use a wider column layout than the units workbook, so this
merge reads plate, dates, and financials by header and appends only the November and
December 2026 released sections.
"""

from __future__ import annotations

import json
import re
from datetime import date, datetime
from pathlib import Path

import openpyxl

ROOT = Path(__file__).resolve().parents[1]
SNAPSHOT = ROOT / "storage" / "app" / "excel_units_snapshot.json"
WORKBOOK_CANDIDATES = [
    ROOT / "PRIVATE PURCHASE PRICES December Updated.xlsx",
]

SHEETS = {
    "FLAGSHIP RELEASED": {
        "key": "flagship_released",
        "status": "Released",
        "branch": "Flagship",
        "label": "Flagship Released",
    },
    "ANNEX - RELEASED": {
        "key": "annex_released",
        "status": "Released",
        "branch": "Annex",
        "label": "Annex Released",
    },
}

TARGET_MONTHS = {"NOVEMBER", "DECEMBER"}
PLATE_RE = re.compile(r"^[A-Z0-9]{4,10}$")


def norm_header(value) -> str:
    return re.sub(r"\s+", " ", str(value or "")).strip().upper()


def norm_plate(value) -> str:
    return re.sub(r"[^A-Z0-9]", "", str(value or "").upper())


def parse_year(value):
    if isinstance(value, bool):
        return None
    if isinstance(value, (int, float)):
        year = int(value)
        return year if 1980 <= year <= 2035 else None
    if isinstance(value, str):
        match = re.search(r"(19|20)\d{2}", value)
        return int(match.group(0)) if match else None
    return None


def to_date(value) -> str | None:
    if isinstance(value, datetime):
        return value.date().isoformat()
    if isinstance(value, date):
        return value.isoformat()
    return None


def to_number(value):
    if value is None or value == "":
        return None
    if isinstance(value, bool):
        return None
    if isinstance(value, (int, float)):
        return float(value)
    text = str(value).upper().replace(",", "").replace("₱", "").replace("PHP", "").replace(" ", "")
    try:
        return float(text)
    except ValueError:
        return None


def month_from_heading(text: str) -> str | None:
    upper = text.upper()
    if "RELEASED" not in upper or "UNIT" not in upper:
        return None
    if "REMAINING" in upper:
        return None
    if "2026" not in upper:
        return "OTHER"
    if "NOVEMBER" in upper:
        return "NOVEMBER"
    if "DECEMBER" in upper:
        return "DECEMBER"
    return "OTHER"


def is_target_section(section: str | None) -> bool:
    month = month_from_heading(section or "")
    return month in TARGET_MONTHS


def header_map(ws) -> dict[str, int]:
    headers: dict[str, int] = {}
    row = next(ws.iter_rows(min_row=1, max_row=1, max_col=120, values_only=True))
    for index, cell in enumerate(row, start=1):
        header = norm_header(cell)
        if header and header not in headers:
            headers[header] = index
    return headers


def find_col(headers: dict[str, int], *needles: str) -> int | None:
    for needle in needles:
        for header, col in headers.items():
            if needle in header:
                return col
    return None


def cell(row, col: int | None):
    if not col or col < 1 or col > len(row):
        return None
    return row[col - 1]


def extract_rows(ws, meta: dict) -> list[dict]:
    headers = header_map(ws)
    plate_col = find_col(headers, "PLATE NUMBER", "PLATE") or 16
    release_col = find_col(headers, "FORMATTED RELEASE DATE", "RELEASE DATE")
    sale_col = find_col(headers, "FORMATTED SALE DATE", "SALE DATE")
    year_col = find_col(headers, "YEAR") or 9
    make_col = find_col(headers, "MAKE") or 10
    model_col = find_col(headers, "MODEL") or 11
    variant_col = find_col(headers, "VARIANT") or 12
    transmission_col = find_col(headers, "TRANSMISSION") or 13
    fuel_col = find_col(headers, "FUEL") or 14
    colour_col = find_col(headers, "COLOR", "COLOUR")
    purchase_col = find_col(headers, "PURCHASE PRICE")
    sales_price_col = find_col(headers, "SALES PRICE", "SALE PRICE")
    costs_col = find_col(headers, "TOTAL COSTS", "TOTAL COST")
    revenue_col = find_col(headers, "TOTAL REVENUE")
    profit_col = find_col(headers, "TOTAL PROFIT")
    person_col = find_col(headers, "SALES PERSON (RESERVED)", "SALES PERSON")

    section = None
    section_month = None
    rows = []
    for excel_row, row in enumerate(ws.iter_rows(min_row=2, max_col=120, values_only=True), start=2):
        heading = None
        heading_month = None
        for value in row[:12]:
            if not isinstance(value, str):
                continue
            month = month_from_heading(value)
            if month:
                heading = value.strip()
                heading_month = month
                break
        if heading:
            section = heading
            section_month = heading_month
            continue
        if section_month not in TARGET_MONTHS:
            continue

        plate = norm_plate(cell(row, plate_col))
        if not PLATE_RE.match(plate):
            continue

        release_date = to_date(cell(row, release_col))
        sale_date = to_date(cell(row, sale_col))
        if release_date is None and sale_date and sale_date.startswith(
            "2026-11" if section_month == "NOVEMBER" else "2026-12"
        ):
            release_date = sale_date
        if release_date is None:
            release_date = "2026-11-01" if section_month == "NOVEMBER" else "2026-12-01"

        year_raw = cell(row, year_col)
        make = cell(row, make_col)
        model = cell(row, model_col)
        variant = cell(row, variant_col)
        transmission = cell(row, transmission_col)
        fuel = cell(row, fuel_col)
        colour = cell(row, colour_col)
        person = cell(row, person_col)
        purchase = to_number(row[0] if row else None)
        if purchase is None:
            purchase = to_number(cell(row, purchase_col))

        rows.append(
            {
                "excel_row": excel_row,
                "plate": plate,
                "plate_raw": str(cell(row, plate_col) or plate).strip(),
                "missing_plate": False,
                "release_date": release_date,
                "sale_date": sale_date,
                "year": parse_year(year_raw),
                "year_raw": None if isinstance(year_raw, (int, float)) or year_raw is None else str(year_raw).strip(),
                "make": str(make).strip() if make else None,
                "model": str(model).strip() if model else None,
                "variant": str(variant).strip() if variant else None,
                "colour": str(colour).strip() if colour else None,
                "transmission": str(transmission).strip() if transmission else None,
                "fuel_type": str(fuel).strip() if fuel else None,
                "section": section,
                "purchase_price": purchase,
                "sales_price": to_number(cell(row, sales_price_col)),
                "total_revenue": to_number(cell(row, revenue_col)),
                "total_costs": to_number(cell(row, costs_col)),
                "total_profit": to_number(cell(row, profit_col)),
                "sales_person_reserved": str(person).strip() if person else None,
                "branch": meta["branch"],
            }
        )
    return rows


def rebuild_duplicates(rows: list[dict]) -> list[dict]:
    by_plate: dict[str, list] = {}
    for row in rows:
        by_plate.setdefault(row["plate"], []).append(row)
    duplicates = []
    for plate, items in by_plate.items():
        if len(items) < 2:
            continue
        releases = [item["release_date"] for item in items if item.get("release_date")]
        duplicates.append(
            {
                "plate": plate,
                "occurrences": [
                    {
                        "excel_row": item["excel_row"],
                        "release_date": item["release_date"],
                        "sale_date": item["sale_date"],
                        "section": item["section"],
                    }
                    for item in items
                ],
                "oldest_release": min(releases) if releases else None,
                "newest_release": max(releases) if releases else None,
            }
        )
    return duplicates


def find_workbook() -> Path | None:
    for path in WORKBOOK_CANDIDATES:
        if path.is_file():
            return path
    return None


def merge_into_snapshot(snapshot_path: Path | None = None, workbook_path: Path | None = None) -> int:
    snapshot_path = Path(snapshot_path or SNAPSHOT)
    workbook_path = Path(workbook_path) if workbook_path else find_workbook()
    if workbook_path is None or not workbook_path.is_file():
        print("Purchase-prices workbook not found; snapshot left unchanged.")
        return 0
    if not snapshot_path.is_file():
        raise SystemExit(f"Snapshot not found: {snapshot_path}")

    snapshot = json.loads(snapshot_path.read_text(encoding="utf-8"))
    wb = openpyxl.load_workbook(workbook_path, read_only=True, data_only=True)
    added_by_branch: dict[str, list[dict]] = {}
    for sheet_name, meta in SHEETS.items():
        if sheet_name not in wb.sheetnames:
            print(f"SKIP missing sheet: {sheet_name}")
            continue
        rows = extract_rows(wb[sheet_name], meta)
        added_by_branch[meta["branch"]] = rows
        print(f"{sheet_name}: {len(rows)} Nov/Dec released rows")
    wb.close()

    for designation in snapshot.get("designations", []):
        if designation.get("status") != "Released":
            continue
        branch = designation.get("branch")
        incoming = added_by_branch.get(branch)
        if incoming is None:
            continue
        kept = [row for row in designation.get("rows", []) if not is_target_section(row.get("section"))]
        removed = len(designation.get("rows", [])) - len(kept)
        merged = kept + incoming
        duplicates = rebuild_duplicates(merged)
        plates = {row["plate"] for row in merged}
        designation["rows"] = merged
        designation["duplicates"] = duplicates
        designation["excel_row_count"] = len(merged)
        designation["excel_unique_plates"] = len(plates)
        designation["duplicate_plate_count"] = len(duplicates)
        print(f"{branch}: removed {removed} old Nov/Dec rows, now {len(merged)} released rows")

    source_name = str(snapshot.get("source_name") or "")
    if workbook_path.name not in source_name:
        snapshot["source_name"] = (source_name + " + " if source_name else "") + workbook_path.name
    snapshot["generated_at"] = datetime.now().isoformat(timespec="seconds")
    snapshot_path.write_text(json.dumps(snapshot), encoding="utf-8")
    print(f"Updated {snapshot_path}")
    return 0


if __name__ == "__main__":
    raise SystemExit(merge_into_snapshot())

#!/usr/bin/env python3
"""Read-only ZIP inventory. Does not extract, execute code or connect to a database."""
import argparse
import json
from pathlib import Path
from zipfile import ZipFile, BadZipFile

SENSITIVE = (".env", "id_rsa", "secret", "credentials", "private.key")
MAX_FILES = 20000
MAX_TOTAL_UNCOMPRESSED = 2 * 1024 ** 3

def inspect(path: Path):
    with ZipFile(path) as archive:
        items = archive.infolist()
        total = sum(x.file_size for x in items)
        risks = []
        if len(items) > MAX_FILES or total > MAX_TOTAL_UNCOMPRESSED:
            risks.append("Archive exceeds safe inventory limits")
        flagged = []
        for item in items:
            p = Path(item.filename)
            if item.filename.startswith("/") or ".." in p.parts or "\\" in item.filename:
                risks.append("Potential unsafe archive entry path")
            if any(k in item.filename.lower() for k in SENSITIVE):
                flagged.append(item.filename)
        root_names = sorted(set(x.filename.split("/", 1)[0] for x in items))
        file_types = {}
        for item in items:
            if item.is_dir():
                continue
            ext = Path(item.filename).suffix.lower() or "[none]"
            file_types[ext] = file_types.get(ext, 0) + 1
        return {"archive_name": path.name, "entries": len(items),
                "total_uncompressed_bytes": total, "root_entries": root_names[:100],
                "file_types": file_types, "sensitive_paths_review_required": flagged[:100],
                "warnings": sorted(set(risks)), "note": "Inventory only; no code executed"}

def main():
    p = argparse.ArgumentParser()
    p.add_argument("zip_path", type=Path)
    args = p.parse_args()
    try:
        print(json.dumps(inspect(args.zip_path), ensure_ascii=False, indent=2))
    except (BadZipFile, OSError, ValueError) as exc:
        raise SystemExit(f"Unable to inspect archive: {type(exc).__name__}")

if __name__ == "__main__":
    main()

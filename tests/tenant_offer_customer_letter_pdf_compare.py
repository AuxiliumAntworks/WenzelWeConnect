#!/usr/bin/env python3
"""Compare PDFs emitted by the synthetic letter test (Poppler and Pillow required)."""
import hashlib
import json
from pathlib import Path
import subprocess
import sys
from PIL import Image, ImageChops

root = Path(sys.argv[1]).resolve(strict=True)
report = {"pages": [], "embedded_files": {}, "embedded_bytes_equal": False}
for name in ["letter", "attachments"]:
    for kind in ["legacy", "tenant"]:
        path = root / f"{name}-{kind}.pdf"
        subprocess.run(["pdftoppm", "-r", "110", "-png", str(path), str(path.with_suffix(""))], check=True, capture_output=True)
    reference = sorted(root.glob(f"{name}-legacy-*.png"))
    candidate = sorted(root.glob(f"{name}-tenant-*.png"))
    assert len(reference) == len(candidate) == (2 if name == "attachments" else 1), "Unexpected PDF page count"
    for left, right in zip(reference, candidate):
        with Image.open(left) as source, Image.open(right) as target:
            a, b = source.convert("RGB"), target.convert("RGB")
            assert a.size == b.size and ImageChops.difference(a, b).getbbox() is None, f"Changed page: {right.name}"
        report["pages"].append({"reference": left.name, "candidate": right.name, "pixel_equal": True})
    for kind in ["legacy", "tenant"]:
        info = subprocess.check_output(["pdfinfo", str(root / f"{name}-{kind}.pdf")], text=True)
        assert any(line.startswith("Encrypted:") and "yes" in line for line in info.splitlines()), "PDF protection missing"

for kind in ["legacy", "tenant"]:
    directory = root / f"extracted-{kind}"
    directory.mkdir(exist_ok=True)
    subprocess.run(["pdfdetach", "-saveall", "-o", str(directory), str(root / f"attachments-{kind}.pdf")], check=True, capture_output=True)
    report["embedded_files"][kind] = {file.name: hashlib.sha256(file.read_bytes()).hexdigest() for file in directory.iterdir() if file.is_file()}
assert report["embedded_files"]["legacy"] == report["embedded_files"]["tenant"]
assert set(report["embedded_files"]["tenant"]) == {"Anlage.pdf", "Historie.txt"}
report["embedded_bytes_equal"] = True
(root / "visual-comparison.json").write_text(json.dumps(report, indent=2) + "\n")
print("PASS: three pixel-identical PDF pages, existing PDF protection, two byte-identical embedded attachments.")

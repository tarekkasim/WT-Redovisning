"""Verify extracted content of actual PDFs made by the application."""

import hashlib
import html
import json
import re
import subprocess
from pathlib import Path

root = Path("wt-documents-preview")
manifest = json.loads((root / "manifest.json").read_text())


def normalize(value):
    return " ".join(value.replace("−", "-").split())


def require(value, required, label):
    for token in required:
        if normalize(str(token)) not in value:
            raise AssertionError(f"{label}: missing {token!r}")
    if "NONOX" in value.upper():
        raise AssertionError(f"{label}: unexpected upstream product name")


def pdf(name, required, long=False):
    path = root / (name + ".pdf")
    extracted = subprocess.check_output(["pdftotext", "-layout", str(path), "-"], text=True)
    pages = [normalize(page) for page in extracted.split("\f") if page.strip()]
    info = subprocess.check_output(["pdfinfo", str(path)], text=True)
    count = int(re.search(r"^Pages:\s+(\d+)", info, re.M).group(1))
    assert len(pages) == count, f"{name}: empty page"
    assert count > 1 if long else count == 1, f"{name}: unexpected page count {count}"
    value = normalize(extracted)
    require(value, ["Demo AB", "WT Testkund AB", *required], name)
    print(f"{name}: {count} page(s), required content present")
    return value


pdf("faktura", ["Fakturanummer", "WT-KORT-001", "WT-KORT-002", "Att betala 1 224,00", f'OCR-nummer {manifest["ocr"]}', f'Förfallodag {manifest["due_date"]}', "Exempelgatan 1"])
pdf("kreditfaktura", ["Kreditfaktura", f'Krediterar faktura {manifest["invoice_number"]}', "WT-KREDIT-001", "Att kreditera -500,00"])
pdf("offert", ["Offertnummer", "WT-KORT-001", "WT-KORT-002", "1 224,00"])
pdf("orderbekraftelse", ["Orderbekräftelse", "WT-KORT-001", "WT-KORT-002", "1 224,00"])
value = pdf("lang-faktura", ["Att betala", "1 250,00"], long=True)
for number in range(1, 51):
    marker = f"WT-LANG-{number:03}"
    assert value.count(marker) == 1, f"{marker}: absent or duplicated"
pdf("egen-profil", ["Tillfällig testadress 9", "1 224,00"])

for name, tokens in {
    "faktura": ["Demo AB", "1 224,00", manifest["ocr"], manifest["due_date"]],
    "paminnelse": ["Demo AB", "Att betala 724,00", f'OCR-nummer {manifest["ocr"]}', manifest["reminder_pay_by"]],
    "offert": ["Demo AB", "offert", "1 224,00"],
    "orderbekraftelse": ["Demo AB", "orderbekräftelse"],
}.items():
    body = (root / f"{name}.html").read_text()
    assert "border-top: 4px solid #163B68" in body, f"{name}: default accent missing"
    value = normalize(html.unescape(re.sub(r"<[^>]*>", " ", body)))
    require(value, tokens, name + " (mail)")
    print(f"{name}: rendered mail content present")

assert manifest["invoice_unchanged"]
assert hashlib.sha256((root / "faktura.pdf").read_bytes()).hexdigest() == manifest["invoice_sha256"]
print("Verified 50 unique invoice lines, issued PDF integrity and all four mail previews.")

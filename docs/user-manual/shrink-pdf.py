"""Makes the pictures in EcoSync-User-Manual.pdf small; the text is not touched. build-pdf.mjs runs this.

Chromium stores a screenshot as raw pixels. Here each one becomes a 256-colour picture of the same size, packed as in a
PNG file. Needs: pip install pymupdf pillow numpy
"""
import io
import os
import sys

import numpy as np
import pymupdf
from PIL import Image


def png_data(picture):
    """The compressed pixels of a picture, as a PNG file holds them (a PDF can read these as they are)."""
    file = io.BytesIO()
    picture.save(file, "PNG", optimize=True, bits=8)
    png, at, data = file.getvalue(), 8, b""
    while at < len(png):
        size = int.from_bytes(png[at:at + 4], "big")
        if png[at + 4:at + 8] == b"IDAT":
            data += png[at + 8:at + 8 + size]
        at += size + 12
    return data


path = sys.argv[1]
doc = pymupdf.open(path)
images = {img[0] for page in doc for img in page.get_images()}
for xref in images:
    pix = pymupdf.Pixmap(doc, xref)
    picture = Image.frombytes("RGB", (pix.width, pix.height), pix.samples)
    colours = np.array(picture.quantize(256, method=Image.Quantize.MAXCOVERAGE, kmeans=4).getpalette("RGB")).reshape(-1, 3)
    exact = {}  # the 64 most used colours stay exactly as they are, so white is white
    for _, common in sorted(picture.getcolors(1 << 24), reverse=True)[:64]:
        distance = ((colours - common) ** 2).sum(1)
        distance[list(exact)] = 1 << 20
        exact[int(distance.argmin())] = common
        colours[distance.argmin()] = common
    palette = Image.new("P", (1, 1))
    palette.putpalette(colours.ravel().tolist())
    pixels = np.asarray(picture).astype(int) @ (65536, 256, 1)
    indexes = np.array(picture.quantize(palette=palette, dither=Image.Dither.FLOYDSTEINBERG))
    for index, (r, g, b) in exact.items():
        indexes[pixels == r * 65536 + g * 256 + b] = index
    picture = Image.fromarray(indexes)
    picture.putpalette(colours.ravel().tolist())
    colours = bytes(colours.ravel().tolist())
    space = doc.xref_get_key(xref, "ColorSpace")[1]
    doc.update_stream(xref, png_data(picture), compress=False)
    doc.xref_set_key(xref, "ColorSpace", f"[/Indexed {space} {len(colours) // 3 - 1} <{colours.hex()}>]")
    doc.xref_set_key(xref, "Filter", "/FlateDecode")
    doc.xref_set_key(xref, "DecodeParms", f"<</Predictor 15 /Colors 1 /BitsPerComponent 8 /Columns {pix.width}>>")
doc.set_metadata(doc.metadata | {"author": "EcoSync team"})
doc.save(path + ".tmp", garbage=3, deflate=True, use_objstms=1)
doc.close()
os.replace(path + ".tmp", path)
print(f"{len(images)} pictures, {os.path.getsize(path) / 1e6:.1f} MB")

# User manual

- **Read:** [`EcoSync-User-Manual.pdf`](EcoSync-User-Manual.pdf), the current manual (54 pages).
- **Edit:** `pictures-v2/manual.html`, the source, with its pictures beside it (WebP, lossless). Never edit the PDF.
- **Build:** `node docs/user-manual/build-pdf.mjs` (about two minutes). It fills in the page numbers of the contents, the headers and the bookmarks.
- **Needs:** Playwright with Chromium installed globally, and Python with `pip install pymupdf pillow numpy` for `shrink-pdf.py`. Without Python the PDF is right, only larger.
- **Older text manual** (19 December 2026): [`docs/archive/user-manual-2026-12-19/user-manual.md`](../archive/user-manual-2026-12-19/user-manual.md).

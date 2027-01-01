# User manual

- **Read:** [`EcoSync-User-Manual.pdf`](EcoSync-User-Manual.pdf), the current manual (68 pages).
- **Edit:** `pictures-v2/manual.html`, the source, with its pictures beside it (WebP, lossless). Never edit the PDF.
- **Build:** `node docs/user-manual/build-pdf.mjs` (about four minutes). It fills in the page numbers of the contents, the headers and the bookmarks.
- **Website copy:** `node docs/user-manual/build-pdf.mjs --public` writes `public/user-manual.pdf`, the same manual without the appendices for the UIU operator and the managers. Run both after a change, and raise the `?v=` in the pages that link it.
- **Needs:** Playwright with Chromium installed globally, and Python with `pip install pymupdf pillow numpy` for `shrink-pdf.py`. Without Python the PDF is right, only larger.
- **Older text manual** (19 December 2026): [`docs/archive/user-manual-2026-12-19/user-manual.md`](../archive/user-manual-2026-12-19/user-manual.md).

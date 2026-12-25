# Diagrams (SCRUM-14)

The use case, class, ER and device state diagrams live in `docs/diagrams/`. The Mermaid sources are the editable files, and the PNGs are rendered from them.

- Use case diagram: [`use-case.mmd`](use-case.mmd), image [`use-case.png`](use-case.png)
- Class diagram: [`class-diagram.mmd`](class-diagram.mmd), image [`class-diagram.png`](class-diagram.png)
- ER diagram: [`er-diagram.mmd`](er-diagram.mmd), image [`er-diagram.png`](er-diagram.png)
- Device states: [`device-state.mmd`](device-state.mmd), image [`device-state.png`](device-state.png)

Render each from the repo root with the pinned mermaid-cli (needs Node.js; the first run downloads a headless Chrome). `docs/diagrams/puppeteer-config.json` sets a wide viewport, so the class diagram is not scaled down to 800 px:

```
npx -y @mermaid-js/mermaid-cli@12.2.0 -p docs/diagrams/puppeteer-config.json -b white -s 2 -i docs/diagrams/use-case.mmd -o docs/diagrams/use-case.png
npx -y @mermaid-js/mermaid-cli@12.2.0 -p docs/diagrams/puppeteer-config.json -b white -s 2 -i docs/diagrams/class-diagram.mmd -o docs/diagrams/class-diagram.png
npx -y @mermaid-js/mermaid-cli@12.2.0 -p docs/diagrams/puppeteer-config.json -b white -s 2 -i docs/diagrams/er-diagram.mmd -o docs/diagrams/er-diagram.png
npx -y @mermaid-js/mermaid-cli@12.2.0 -p docs/diagrams/puppeteer-config.json -b white -s 2 -i docs/diagrams/device-state.mmd -o docs/diagrams/device-state.png
```

On Linux without a Chrome download, add `"executablePath"` (your Chrome) and `"args": ["--no-sandbox"]` to that config.

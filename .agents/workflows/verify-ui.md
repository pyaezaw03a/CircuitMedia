---
description: Browser-verify Circuit Media UI after layout, CSS, JS, or routing changes
---

# Verify UI

Local base: `http://localhost/Circut_Media_Review_Website_php/`

1. Confirm Apache is serving the front controller (pretty URLs, not 404 on `/phones`).
2. Home: popular + latest cards, theme toggle, region select, header nav.
3. Open one phone, one tablet or watch: hero, color chips, scores, reviewer take, spec table, related cards.
4. Search a known model (e.g. iPhone, Galaxy). Results must show human titles, not slugs.
5. Compare: from a card/compare CTA, URL should use names (`?devices=...`). Switch region and confirm prices update.
6. Recommend: pick a scenario, ensure ranked catalog devices render.
7. News list + one article. Dark theme on home and device.
8. Mobile viewport (~390px): menu toggle, no horizontal scroll.

If something fails, fix it in the PHP/CSS/JS that owns that surface, then re-check that flow before stopping.

---
description: Refresh GSMArena catalog overlay or a single device slug
---

# Sync catalog

New devices land in `data/catalog-overlay.json` (and MySQL when available).

```bash
/Applications/XAMPP/xamppfiles/bin/php bin/refresh_gsm_catalog.php
/Applications/XAMPP/xamppfiles/bin/php bin/refresh_gsm_catalog.php --limit=20
/Applications/XAMPP/xamppfiles/bin/php bin/refresh_gsm_catalog.php --slug=xiaomi_redmi_k100_pro_5g-14715
```

Apple prices:

```bash
/Applications/XAMPP/xamppfiles/bin/php bin/refresh_apple_prices.php
```

Do not scrape GSMArena HTML from the agent. Use `GsmArena` + `CatalogSync`. After ingest, open `/search` or the device URL and confirm title, photo, and specs - not a raw slug.

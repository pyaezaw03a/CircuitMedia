---
description: Add a new Circuit Media PHP page the existing way
---

# Add a page

1. Add a GET route in `index.php` pointing at `PageController`.
2. Add a static method on `src/Controllers/PageController.php`. Load data from a service, then `view('pages/{name}', [...])`.
3. Create `views/pages/{name}.php`. Use `e()`, `url()`, `partial()`. Do not include the layout - `view()` wraps `main.php`.
4. If it belongs in nav, add an item in `config/config.php` → `site.navigation`.
5. If it should be indexed, add a row in `PageController::sitemap()`.
6. If JSON is needed, add `/api/...` on `ApiController` with `RateLimiter` + `JsonResponse`.
7. Open the local URL and click through the new page plus header/footer links.

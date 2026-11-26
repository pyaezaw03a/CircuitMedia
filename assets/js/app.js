(() => {
  const base = window.CM_BASE || "";
  const api = (path, options = {}) =>
    fetch(base + path, {
      headers: { Accept: "application/json", "Content-Type": "application/json", ...(options.headers || {}) },
      ...options,
    }).then(async (res) => {
      const data = await res.json().catch(() => ({}));
      if (!res.ok) throw new Error(data.error || res.statusText || "Request failed");
      return data;
    });

  const esc = (value) =>
    String(value ?? "")
      .replace(/&/g, "&amp;")
      .replace(/</g, "&lt;")
      .replace(/>/g, "&gt;")
      .replace(/"/g, "&quot;");

  /* Mascot API - PHP equivalent of <Mascot state="…" message="…" /> */
  const mascotFiles = {
    welcome: "welcome",
    loading: "loading",
    "please-wait": "please-wait",
    thinking: "thinking",
    searching: "searching",
    success: "success",
    error: "error",
    warning: "warning",
    empty: "empty",
    offline: "offline",
    "not-found": "not-found",
    404: "not-found",
    "server-error": "server-error",
    500: "server-error",
    uploading: "uploading",
    downloading: "downloading",
    "processing-ai": "processing-ai",
    ai: "processing-ai",
    "setting-up": "setting-up",
    tutorial: "tutorial",
    assistant: "assistant",
  };
  const mascotMessages = {
    welcome: "Welcome to Circuit Media!",
    loading: "Loading, please wait…",
    "please-wait": "Loading, please wait…",
    thinking: "Processing your request…",
    searching: "Finding the best results…",
    success: "Your action was completed successfully!",
    error: "Something went wrong. Please try again.",
    warning: "Please check and try again.",
    empty: "We couldn't find anything. Try another search!",
    offline: "You're offline. Please check your internet.",
    "not-found": "The page you're looking for can't be found.",
    404: "The page you're looking for can't be found.",
    "server-error": "Our server is having an issue. Please try again later.",
    500: "Our server is having an issue. Please try again later.",
    uploading: "Uploading your file…",
    downloading: "Downloading…",
    "processing-ai": "Analyzing with AI…",
    ai: "Analyzing with AI…",
    "setting-up": "Preparing everything…",
    tutorial: "Learn how to use Circuit Media.",
    assistant: "Hi! How can I help you?",
  };
  const renderMascot = (state, message, opts = {}) => {
    const key = String(state || "assistant").toLowerCase();
    const file = mascotFiles[key] || "assistant";
    const size = ["sm", "md", "lg"].includes(opts.size) ? opts.size : "md";
    const silent = opts.silent === true || message === false;
    const text = silent
      ? ""
      : message != null && String(message).trim() !== ""
        ? String(message).trim()
        : mascotMessages[key] || "Circuit Media";
    const cls = ["cm-mascot", `cm-mascot--${size}`, opts.class || ""].filter(Boolean).join(" ");
    const src = `${base}/assets/img/mascots/${file}.png?v=20261126m4`;
    const caption = text
      ? `<figcaption class="cm-mascot-message">${esc(text)}</figcaption>`
      : "";
    return `<figure class="${esc(cls)}" data-mascot data-mascot-state="${esc(key)}">
      <img class="cm-mascot-art" src="${esc(src)}" alt="" width="180" height="216" decoding="async" aria-hidden="true" />
      ${caption}
    </figure>`;
  };
  window.CM = Object.assign(window.CM || {}, {
    mascot: renderMascot,
    mascotAsset: (state) => {
      const key = String(state || "assistant").toLowerCase();
      const file = mascotFiles[key] || "assistant";
      return `${base}/assets/img/mascots/${file}.png?v=20261126m4`;
    },
  });

  /* Broken news photos → interactive mascot (never leave a cropped PNG fallback). */
  const swapNewsMediaToMascot = (media) => {
    if (!media || media.classList.contains("news-card-media--mascot") || media.classList.contains("news-detail-media--mascot")) {
      return;
    }
    const state = media.querySelector("[data-mascot-fallback]")?.getAttribute("data-mascot-fallback") || "empty";
    const isDetail = media.classList.contains("news-detail-media");
    media.classList.add(isDetail ? "news-detail-media--mascot" : "news-card-media--mascot");
    media.innerHTML = renderMascot(
      state,
      isDetail ? "Story image unavailable - open the full article below." : false,
      {
        size: isDetail ? "md" : "sm",
        class: isDetail ? "" : "news-card-mascot",
        silent: !isDetail,
      }
    );
  };
  document.querySelectorAll("[data-news-media] img[data-mascot-fallback]").forEach((img) => {
    const media = img.closest("[data-news-media]");
    const fail = () => swapNewsMediaToMascot(media);
    img.addEventListener("error", fail, { once: true });
    if (img.complete && img.naturalWidth === 0) fail();
  });

  const categoryPath = (category) =>
    category === "tablet" ? "tablets" : category === "watch" ? "watches" : "phones";

  const deviceHref = (device) =>
    `${base}/${categoryPath(device.category || "phone")}/${encodeURIComponent(device.slug || device.id || "")}`;

  const money = (value, opts = {}) => {
    const priced = formatPrice(value, opts.mode || "card");
    return priced.text;
  };

  const pricingState = () => {
    const boot = window.CM_PRICING || {};
    const mode = boot.mode || "auto";
    const detected = boot.detected || "US";
    // Auto must always follow detected country - boot.region can lag behind.
    const region = mode === "auto" ? detected || boot.region || "US" : boot.region || "US";
    return {
      mode,
      region,
      detected,
      rates: boot.rates && typeof boot.rates === "object" ? boot.rates : { USD: 1 },
      regions: boot.regions && typeof boot.regions === "object" ? boot.regions : {},
      ceir: boot.ceir || { taxFactor: 1.12, url: "https://ceir.gov.mm" },
      disclaimer:
        boot.disclaimer ||
        "Prices may not be accurate. Regional taxes, import duties, retailer margins, promotions, shipping, and other local conditions can change the final amount you pay. Treat all figures as estimates only.",
      noAppleStore: boot.noAppleStore || ["MM", "BD"],
    };
  };

  const applyPricingBoot = (boot) => {
    if (!boot || typeof boot !== "object") return;
    const next = { ...(window.CM_PRICING || {}), ...boot };
    if ((next.mode || "auto") === "auto") {
      next.region = next.detected || next.region || "US";
    }
    window.CM_PRICING = next;
    document.querySelectorAll("[data-region-label]").forEach((el) => {
      el.textContent = next.mode === "auto" ? "Auto" : next.region;
    });
    document.querySelectorAll("[data-region-select]").forEach((sel) => {
      sel.value = next.mode === "auto" ? "auto" : next.region;
      const autoOpt = sel.querySelector('option[value="auto"]');
      if (autoOpt) {
        autoOpt.textContent = `Auto (${next.detected || next.region || "US"})`;
      }
    });
  };

  const parseOfficialPrices = (el) => {
    try {
      const raw = el.getAttribute("data-official-prices") || "{}";
      const parsed = JSON.parse(raw);
      return parsed && typeof parsed === "object" ? parsed : {};
    } catch {
      return {};
    }
  };

  const rateFor = (currency, rates) => {
    const code = String(currency || "USD").toUpperCase();
    if (code === "USD") return 1;
    const rate = Number(rates?.[code]);
    if (Number.isFinite(rate) && rate > 0) return rate;
    const fallback = {
      MMK: 4300, EUR: 0.92, GBP: 0.79, INR: 83, SGD: 1.34, THB: 35, MYR: 4.7,
      IDR: 15800, PHP: 58, VND: 25400, JPY: 150, KRW: 1350, CNY: 7.2,
      AUD: 1.52, CAD: 1.36, AED: 3.67, SAR: 3.75, BDT: 110,
    };
    return fallback[code] || 1;
  };

  const formatMoneyAmount = (amount, currency, symbol) => {
    const code = String(currency || "USD").toUpperCase();
    const whole = ["JPY", "KRW", "VND", "IDR", "MMK", "BDT"].includes(code);
    const formatted = Number(amount).toLocaleString("en-US", {
      maximumFractionDigits: whole ? 0 : 2,
      minimumFractionDigits: whole ? 0 : 2,
    });
    if (code === "MMK") return `Ks ${formatted}`;
    if (["$", "£", "€", "¥", "₩", "₹", "฿", "₱", "₫", "৳"].includes(symbol)) {
      return `${symbol}${formatted}`;
    }
    return `${symbol} ${formatted}`;
  };

  const formatPrice = (usd, mode = "card", officialMap = null) => {
    const state = pricingState();
    const official = officialMap && typeof officialMap === "object" ? officialMap[state.region] : null;
    const noStore = (state.noAppleStore || []).includes(state.region);

    if (official && Number(official.amount) > 0 && !noStore) {
      const label = official.label || formatMoneyAmount(official.amount, official.currency, state.regions[state.region]?.symbol || "$");
      return {
        myanmar: false,
        source: "apple_store",
        sourceLabel: "Apple Store",
        sourceUrl: official.url || "",
        text: mode === "detail" ? label : `From ${label}`,
        html: "",
      };
    }

    if (usd == null || usd === "" || !Number.isFinite(Number(usd)) || Number(usd) <= 0) {
      return {
        text: mode === "detail" ? "Varies by region" : "Price varies",
        myanmar: false,
        source: "estimate",
        sourceLabel: "Listed price",
        html: mode === "detail" ? "Varies by region" : "Price varies",
      };
    }
    const meta = state.regions[state.region] || { currency: "USD", symbol: "$", locale: "en-US" };
    const currency = meta.currency || "USD";
    const symbol = meta.symbol || "$";
    const amount = Number(usd) * rateFor(currency, state.rates);

    if (state.region === "MM") {
      const factor = Number(state.ceir?.taxFactor) > 1 ? Number(state.ceir.taxFactor) : 1.12;
      const unpaid = Math.round(amount);
      const paid = Math.round(unpaid * factor);
      const unpaidLabel = formatMoneyAmount(unpaid, "MMK", "Ks");
      const paidLabel = formatMoneyAmount(paid, "MMK", "Ks");
      const ceirUrl = state.ceir?.url || "https://ceir.gov.mm";
      return {
        myanmar: true,
        unpaidLabel,
        paidLabel,
        ceirUrl,
        source: "estimate",
        sourceLabel: "Estimate",
        // Cards stay short; detail mode renders the full CEIR block.
        text: mode === "detail" ? `Unpaid ${unpaidLabel} · Paid est. ${paidLabel}` : unpaidLabel,
        html: "",
      };
    }

    const rounded = ["JPY", "KRW", "VND", "IDR", "MMK", "BDT"].includes(currency)
      ? Math.round(amount)
      : Math.round(amount * 100) / 100;
    const label = formatMoneyAmount(rounded, currency, symbol);
    return {
      myanmar: false,
      source: "estimate",
      sourceLabel: "Listed price",
      text: mode === "detail" ? label : `From ${label}`,
      html: "",
    };
  };

  const renderPriceNode = (el) => {
    if (!el) return;
    const usdRaw = el.getAttribute("data-price-usd");
    const mode = el.getAttribute("data-price-mode") || "card";
    const usd = usdRaw === "" || usdRaw == null ? null : Number(usdRaw);
    const officialMap = parseOfficialPrices(el);
    const priced = formatPrice(Number.isFinite(usd) ? usd : null, mode, officialMap);

    if (mode === "detail" && priced.myanmar) {
      el.innerHTML = `
        <div class="price-ceir">
          <div class="price-ceir-row"><span>CEIR Unpaid</span><strong data-price-unpaid>${esc(priced.unpaidLabel)}</strong></div>
          <div class="price-ceir-row"><span>CEIR Paid (est.)</span><strong data-price-paid>${esc(priced.paidLabel)}</strong></div>
          <p class="price-ceir-note">Live FX + ~12% CEIR tax stack. Penalties may apply.
            <a href="${esc(priced.ceirUrl)}" target="_blank" rel="noopener">ceir.gov.mm</a>
          </p>
        </div>`;
      return;
    }

    if (mode === "detail") {
      el.innerHTML = `<strong data-price-main>${esc(priced.text)}</strong><span data-price-source>${esc(priced.sourceLabel || "Listed price")}</span>`;
      return;
    }

    el.textContent = priced.text;
  };

  const refreshAllPrices = () => {
    document.querySelectorAll(".js-price").forEach((el) => renderPriceNode(el));
    refreshBudgetLabels();
  };

  const niceBudgetAmount = (amount, currency) => {
    const code = String(currency || "USD").toUpperCase();
    const n = Number(amount);
    if (!Number.isFinite(n) || n <= 0) return 0;
    if (["JPY", "KRW", "VND", "IDR", "MMK", "BDT"].includes(code)) {
      if (n >= 1000000) return Math.round(n / 50000) * 50000;
      if (n >= 100000) return Math.round(n / 5000) * 5000;
      if (n >= 10000) return Math.round(n / 500) * 500;
      return Math.round(n / 50) * 50;
    }
    if (n >= 1000) return Math.round(n / 50) * 50;
    if (n >= 100) return Math.round(n / 10) * 10;
    return Math.round(n);
  };

  const formatBudgetBand = (usd, compact = false) => {
    const state = pricingState();
    const meta = state.regions[state.region] || { currency: "USD", symbol: "$" };
    const currency = meta.currency || "USD";
    const symbol = meta.symbol || "$";
    const local = niceBudgetAmount(Number(usd) * rateFor(currency, state.rates), currency);
    if (compact && currency === "USD" && local >= 1000) {
      const k = local / 1000;
      return `$${Number.isInteger(k) ? k : k.toFixed(1)}K`;
    }
    return formatMoneyAmount(local, currency, symbol).replace(/\.00$/, "");
  };

  const refreshBudgetLabels = () => {
    document.querySelectorAll("[data-budget-label][data-budget-usd]").forEach((el) => {
      const usd = Number(el.getAttribute("data-budget-usd"));
      if (!Number.isFinite(usd) || usd <= 0) return;
      const compact = el.getAttribute("data-budget-compact") === "1";
      const prefix = el.getAttribute("data-budget-prefix") || "";
      el.textContent = `${prefix}${formatBudgetBand(usd, compact)}`;
    });
  };

  const detectClientCountry = async () => {
    // Prefer browser-side geo - shared hosting IP/CDN country is often wrong.
    try {
      const trace = await fetch("https://www.cloudflare.com/cdn-cgi/trace", { credentials: "omit" }).then((r) => r.text());
      const loc = (trace.match(/(?:^|\n)loc=([A-Z]{2})/i) || [])[1];
      if (loc && /^[A-Z]{2}$/i.test(loc) && loc.toUpperCase() !== "XX" && loc.toUpperCase() !== "T1") {
        return loc.toUpperCase();
      }
    } catch {
      /* try next */
    }
    try {
      const data = await fetch("https://api.country.is/", { credentials: "omit" }).then((r) => r.json());
      const loc = String(data?.country || "").toUpperCase();
      if (/^[A-Z]{2}$/.test(loc) && loc !== "XX") return loc;
    } catch {
      /* ignore */
    }
    return "";
  };

  const applyAutoCountry = async (country) => {
    const code = String(country || "").toUpperCase();
    if (!/^[A-Z]{2}$/.test(code) || code === "XX") return null;
    const next = await api("/api/geo", { method: "POST", body: JSON.stringify({ country: code }) });
    applyPricingBoot({ ...next, mode: "auto" });
    document.cookie = `cm_region_mode=auto;path=/;max-age=31536000;samesite=lax`;
    document.cookie = `cm_region=${encodeURIComponent(next.detected || next.region || code)};path=/;max-age=31536000;samesite=lax`;
    document.cookie = `cm_geo_hint=${encodeURIComponent(code)};path=/;max-age=86400;samesite=lax`;
    refreshAllPrices();
    return next;
  };

  const setRegionPreference = async (value) => {
    const boot = window.CM_PRICING || (window.CM_PRICING = {});
    if (value === "auto") {
      boot.mode = "auto";
      document.cookie = `cm_region_mode=auto;path=/;max-age=31536000;samesite=lax`;
      try {
        const loc = await detectClientCountry();
        if (loc) {
          await applyAutoCountry(loc);
        } else {
          const fresh = await api("/api/geo");
          applyPricingBoot({ ...fresh, mode: "auto" });
          document.cookie = `cm_region=${encodeURIComponent(fresh.detected || fresh.region || "US")};path=/;max-age=31536000;samesite=lax`;
          refreshAllPrices();
        }
      } catch {
        const detected = boot.detected || "US";
        boot.region = detected;
        document.cookie = `cm_region=${encodeURIComponent(detected)};path=/;max-age=31536000;samesite=lax`;
        applyPricingBoot(boot);
        refreshAllPrices();
      }
    } else {
      boot.mode = "manual";
      boot.region = value;
      document.cookie = `cm_region_mode=manual;path=/;max-age=31536000;samesite=lax`;
      document.cookie = `cm_region=${encodeURIComponent(value)};path=/;max-age=31536000;samesite=lax`;
      applyPricingBoot(boot);
      refreshAllPrices();
    }
    try {
      window.dispatchEvent(new CustomEvent("cm:regionchange", { detail: { region: (window.CM_PRICING || {}).region, mode: (window.CM_PRICING || {}).mode } }));
    } catch {
      /* ignore */
    }
  };

  const syncAutoRegion = async () => {
    const boot = window.CM_PRICING || {};
    if ((boot.mode || "auto") !== "auto") return;
    try {
      const loc = await detectClientCountry();
      if (loc) {
        await applyAutoCountry(loc);
        return;
      }
      const next = await api("/api/geo");
      if (next && next.region) {
        applyPricingBoot({ ...next, mode: "auto" });
        document.cookie = `cm_region_mode=auto;path=/;max-age=31536000;samesite=lax`;
        document.cookie = `cm_region=${encodeURIComponent(next.detected || next.region)};path=/;max-age=31536000;samesite=lax`;
        refreshAllPrices();
      }
    } catch {
      /* keep server-rendered region */
    }
  };

  document.querySelectorAll("[data-region-select]").forEach((sel) => {
    sel.addEventListener("change", () => setRegionPreference(sel.value));
  });
  // Normalize Auto → detected region before first paint of converted labels.
  if ((window.CM_PRICING?.mode || "auto") === "auto" && window.CM_PRICING?.detected) {
    window.CM_PRICING.region = window.CM_PRICING.detected;
  }
  refreshAllPrices();
  syncAutoRegion();
  window.addEventListener("cm:regionchange", () => refreshAllPrices());

  const showcaseSrc = (_category) => {
    return `${base}/assets/img/mascots/empty.png?v=20261126m`;
  };

  const menuBtn = document.querySelector("[data-menu-toggle]");
  const nav = document.getElementById("primary-nav");
  const backdrop = document.querySelector("[data-menu-close]");
  const setOpen = (open) => {
    if (!nav || !menuBtn) return;
    nav.classList.toggle("is-open", open);
    menuBtn.classList.toggle("is-open", open);
    menuBtn.setAttribute("aria-expanded", open ? "true" : "false");
    menuBtn.setAttribute("aria-label", open ? "Close menu" : "Menu");
    const label = menuBtn.querySelector("[data-menu-label]");
    if (label) label.textContent = open ? "Close" : "Menu";
    if (backdrop) {
      backdrop.hidden = !open;
      backdrop.setAttribute("aria-hidden", open ? "false" : "true");
    }
    document.documentElement.classList.toggle("nav-open", open);
    document.body.style.overflow = open ? "hidden" : "";
  };
  // Always start unlocked - never leave a stale overlay from a prior open state.
  setOpen(false);
  menuBtn?.addEventListener("click", () => setOpen(!nav.classList.contains("is-open")));
  backdrop?.addEventListener("click", () => setOpen(false));
  nav?.querySelectorAll("a").forEach((link) => {
    link.addEventListener("click", () => setOpen(false));
  });
  window.addEventListener("resize", () => {
    if (window.matchMedia("(min-width: 1101px)").matches) setOpen(false);
  });
  window.addEventListener("keydown", (event) => {
    if (event.key === "Escape") setOpen(false);
  });
  document.addEventListener("visibilitychange", () => {
    if (document.visibilityState === "hidden") setOpen(false);
  });

  /* --- Theme (system / light / dark) --- */
  const THEME_KEY = "cm-theme";
  const themeToggle = document.querySelector("[data-theme-toggle]");
  const themeMq = window.matchMedia("(prefers-color-scheme: dark)");
  const themeLabels = {
    system: "Theme: matching your device. Click for light mode.",
    light: "Theme: light. Click for dark mode.",
    dark: "Theme: dark. Click to match your device.",
  };

  const readThemePref = () => {
    try {
      const pref = localStorage.getItem(THEME_KEY) || "system";
      return pref === "light" || pref === "dark" || pref === "system" ? pref : "system";
    } catch {
      return "system";
    }
  };

  const resolvedDark = (pref) => pref === "dark" || (pref === "system" && themeMq.matches);

  const applyTheme = (pref) => {
    const dark = resolvedDark(pref);
    const root = document.documentElement;
    root.dataset.theme = pref;
    root.classList.toggle("theme-dark", dark);
    root.style.colorScheme = dark ? "dark" : "light";
    // Keep browser / installed-app chrome aligned with the page (never brand orange).
    const themeColor = dark ? "#0B0B10" : "#FFFFFF";
    document.querySelectorAll('meta[name="theme-color"]').forEach((meta) => {
      meta.setAttribute("content", themeColor);
    });
    if (themeToggle) {
      themeToggle.dataset.mode = pref;
      themeToggle.setAttribute("aria-label", themeLabels[pref] || themeLabels.system);
      themeToggle.title =
        pref === "system" ? "Match device" : pref === "light" ? "Light mode" : "Dark mode";
    }
  };

  const cycleTheme = () => {
    const order = ["system", "light", "dark"];
    const current = readThemePref();
    const next = order[(order.indexOf(current) + 1) % order.length];
    try {
      localStorage.setItem(THEME_KEY, next);
    } catch {
      /* ignore quota / private mode */
    }
    applyTheme(next);
  };

  applyTheme(readThemePref());
  themeToggle?.addEventListener("click", cycleTheme);
  const onSystemTheme = () => {
    if (readThemePref() === "system") applyTheme("system");
  };
  if (typeof themeMq.addEventListener === "function") {
    themeMq.addEventListener("change", onSystemTheme);
  } else if (typeof themeMq.addListener === "function") {
    themeMq.addListener(onSystemTheme);
  }

  /* --- Recommend --- */
  const recommendForm = document.getElementById("recommend-form");
  const recommendOut = document.getElementById("recommend-results");
  const recommendError = document.getElementById("recommend-error");
  const recommendSubmit = document.getElementById("recommend-submit");

  const syncChipActive = (root = recommendForm) => {
    root?.querySelectorAll(".chip, .scenario-card").forEach((el) => {
      const input = el.querySelector("input");
      el.classList.toggle("active", !!input?.checked);
    });
  };

  const selectedScenario = () => {
    const input = recommendForm?.querySelector('input[name="scenario"]:checked');
    return input
      ? { id: input.value, label: input.dataset.label || input.value }
      : null;
  };

  const syncRecommendCta = () => {
    if (!recommendSubmit) return;
    const scenario = selectedScenario();
    recommendSubmit.disabled = !scenario;
    recommendSubmit.textContent = scenario
      ? `Recommend for ${String(scenario.label).toLowerCase()} ↗`
      : "Pick a use case first";
  };

  const syncRecommendFilters = () => {
    if (!recommendForm) return;
    const category = String(new FormData(recommendForm).get("category") || "all");
    recommendForm.querySelectorAll(".scenario-card").forEach((card) => {
      const input = card.querySelector('input[name="scenario"]');
      const cats = String(input?.dataset.categories || "")
        .split(",")
        .filter(Boolean);
      const visible = category === "all" || cats.includes(category);
      card.hidden = !visible;
      if (!visible && input?.checked) input.checked = false;
    });
    recommendForm.querySelectorAll("[data-must-categories]").forEach((chip) => {
      const cats = String(chip.dataset.mustCategories || "")
        .split(",")
        .filter(Boolean);
      chip.hidden = !(category === "all" || cats.includes(category));
      if (chip.hidden) {
        const box = chip.querySelector('input[type="checkbox"]');
        if (box) box.checked = false;
      }
    });
    syncChipActive();
    syncRecommendCta();
  };

  recommendForm?.addEventListener("change", (event) => {
    if (!(event.target instanceof HTMLInputElement || event.target instanceof HTMLSelectElement)) return;
    if (event.target.name === "category") {
      // Changing category clears the use-case so CTA resets like workers.dev.
      recommendForm.querySelectorAll('input[name="scenario"]').forEach((el) => {
        el.checked = false;
      });
      if (recommendOut) {
        recommendOut.hidden = true;
        recommendOut.innerHTML = "";
      }
      syncRecommendFilters();
      return;
    }
    syncChipActive();
    syncRecommendCta();
  });

  syncRecommendFilters();

  recommendForm?.addEventListener("submit", async (event) => {
    event.preventDefault();
    const fd = new FormData(recommendForm);
    const scenario = fd.get("scenario");
    if (!scenario) {
      if (recommendError) {
        recommendError.hidden = false;
        recommendError.textContent = "Pick a use case first.";
      }
      return;
    }
    const body = {
      scenario,
      category: fd.get("category") || "all",
      budgetMax: fd.get("budgetMax") ? Number(fd.get("budgetMax")) : null,
      mustHave: fd.getAll("mustHave"),
      brands: fd.getAll("brands"),
      includeOlder: fd.get("includeOlder") === "on",
      limit: 8,
    };
    if (recommendError) recommendError.hidden = true;
    if (recommendSubmit) {
      recommendSubmit.disabled = true;
      recommendSubmit.textContent = "Analyzing the catalog…";
    }
    recommendOut.hidden = false;
    recommendOut.innerHTML = `<div class="empty-state">${renderMascot("loading", "Scoring the catalog…", { size: "sm" })}</div>`;
    try {
      const payload = await api("/api/recommend", { method: "POST", body: JSON.stringify(body) });
      const data = payload.data || {};
      const rows = data.recommendations || [];
      const scenarioLabel = data.scenario?.label || selectedScenario()?.label || body.scenario;
      const narrative = data.narrative || payload.meta?.ai?.summary || payload.meta?.ai?.narrative || null;
      const narrativeHtml = narrative
        ? `<div class="ai-narrative"><span>AI</span><p>${esc(String(narrative))}</p></div>`
        : "";
      if (!rows.length) {
        recommendOut.innerHTML = `
          <div class="recommend-results-heading">
            <div>
              <span class="section-kicker">Ranked for ${esc(String(scenarioLabel).toLowerCase())}</span>
              <h2>No devices matched</h2>
            </div>
            <div class="catalog-count"><strong>${Number(data.considered || 0).toLocaleString()}</strong><span>devices considered</span></div>
          </div>
          ${narrativeHtml}
          <div class="empty-state">
            ${renderMascot("empty", "Nothing fits those limits. Try widening the budget.")}
            <p>Try widening the budget, removing a must-have, or including older devices.</p>
          </div>`;
        return;
      }
      recommendOut.innerHTML = `
        <div class="recommend-results-heading">
          <div>
            <span class="section-kicker">Ranked for ${esc(String(scenarioLabel).toLowerCase())}</span>
            <h2>Your top ${rows.length} picks</h2>
          </div>
          <div class="catalog-count"><strong>${Number(data.considered || 0).toLocaleString()}</strong><span>devices considered</span></div>
        </div>
        ${narrativeHtml}
        <div class="recommend-list">
          ${rows
            .map((row, index) => {
              const d = row.device || {};
              const photoSrc = d.image?.cardUrl || d.image?.url || "";
              const img = photoSrc
                ? `<img class="device-card-banner-photo" src="${esc(photoSrc)}" alt="${esc(`${d.brand || ""} ${d.model || ""}`)}" loading="lazy" />`
                : `<img class="catalog-photo-showcase" src="${esc(showcaseSrc(d.category || "phone"))}" alt="" aria-hidden="true" loading="lazy" />`;
              const topTwo = rows.slice(0, 2).map((item) => item.device).filter(Boolean);
              const compareDevices = topTwo.some((item) => item.id === d.id)
                ? topTwo
                : [d, rows[0]?.device].filter(Boolean);
              const uniqueNames = [...new Set(compareDevices.map((item) => {
                const brand = String(item.brand || "").trim();
                const model = String(item.model || "").trim();
                if (brand && model && !model.toLowerCase().startsWith(brand.toLowerCase())) {
                  return `${brand} ${model}`;
                }
                return model || brand || String(item.id || "");
              }).filter(Boolean))].slice(0, 2);
              const uniqueCompare = uniqueNames.map((name) => encodeURIComponent(name).replace(/%20/g, "+")).join(",");
              return `<article class="recommend-card">
                <span class="recommend-rank">#${index + 1}</span>
                <a class="recommend-photo" href="${esc(deviceHref(d))}">${img}</a>
                <div class="recommend-card-body">
                  <div class="eyebrow-row"><span>${esc(d.brand || "")}</span><small class="js-price" data-price-usd="${d.startingPrice != null ? esc(String(d.startingPrice)) : ""}" data-price-mode="card">${esc(money(d.startingPrice))}</small></div>
                  <h3><a href="${esc(deviceHref(d))}">${esc(d.model || d.id || "Device")}</a></h3>
                  <div class="fit-score">
                    <div class="score-bar-track"><i style="width:${Math.min(100, Number(row.score) || 0)}%"></i></div>
                    <b>${Math.round(Number(row.score) || 0)}/100 fit</b>
                  </div>
                  <ul class="recommend-reasons">${(row.reasons || []).map((r) => `<li>${esc(r)}</li>`).join("")}</ul>
                  <div class="card-actions">
                    <a class="text-link" href="${esc(deviceHref(d))}">Full specs &amp; photos <span>↗</span></a>
                    <a class="compare-add" href="${esc(`${base}/compare?devices=${uniqueCompare}`)}">+ Compare</a>
                  </div>
                </div>
              </article>`;
            })
            .join("")}
        </div>`;
      recommendOut.scrollIntoView({ behavior: "smooth", block: "start" });
    } catch (err) {
      recommendOut.hidden = false;
      recommendOut.innerHTML = `<div class="empty-state">${renderMascot("error", "Something went wrong. Please try again.")}</div>`;
      if (recommendError) {
        recommendError.hidden = false;
        recommendError.textContent = "The recommendation engine is temporarily unavailable. Please try again.";
      }
    } finally {
      syncRecommendCta();
    }
  });

  /* --- Compare (workers.dev parity) --- */
  const compareRoot = document.querySelector("[data-cm-compare]");
  const compareTable = document.getElementById("compare-table");
  const compareError = document.getElementById("compare-error");
  const PRIORITY_META = {
    camera: "Camera",
    battery: "Battery",
    performance: "Gaming",
    display: "Display",
    build: "Durability",
    value: "Value",
  };

  if (compareRoot && compareTable) {
    const readCompareBootstrap = () => {
      const el = document.getElementById("compare-bootstrap");
      if (!el) return {};
      try {
        return JSON.parse(el.textContent || "{}") || {};
      } catch {
        return {};
      }
    };

    const bootstrap = readCompareBootstrap();
    let compareOptions = Array.isArray(bootstrap.options) ? bootstrap.options : [];
    const initialDevices = Array.isArray(bootstrap.initialDevices) ? bootstrap.initialDevices : [];
    const deviceMap = Object.fromEntries(initialDevices.filter((d) => d?.id).map((d) => [d.id, d]));
    let selectedIds = initialDevices.map((d) => d.id).filter(Boolean).slice(0, 4);
    let activePriority = "camera";
    let activePriorityLabel = "Camera";
    let loadingId = null;
    let draftOpen = false;
    let searchTimer = null;
    let openPickerKey = null;

    const reviewBadge = bootstrap.reviewBadge && bootstrap.reviewBadge.src
      ? bootstrap.reviewBadge
      : { id: "gemini", label: "Gemini", src: "assets/img/gemini.png", note: "Powered by Gemini" };

    const priorityStrengthHint = {
      camera: /photo|camera|light|zoom|portrait|shot|lens/i,
      battery: /battery|charg|unplug|percent|lunch|flight/i,
      performance: /game|speed|apps|memory|fast|composed|flinch/i,
      display: /screen|scroll|oled|contrast|night|panel/i,
      build: /hand|rain|sink|plastic|feel|pocket|water|jeans/i,
      value: /price|money|mid-ranger|budget|cheque|flagship|bargain/i,
    };

    const firstPersonTake = (device, priority) => {
      const take = device?.reviewTake || {};
      const who = String(take.whoFor || device?.summary || "").trim();
      const strengths = Array.isArray(take.strengths) && take.strengths.length
        ? take.strengths
        : Array.isArray(device?.pros)
          ? device.pros
          : [];
      const hint = priorityStrengthHint[priority];
      const matched = hint ? strengths.find((line) => hint.test(String(line))) : "";
      return String(matched || who || strengths[0] || "").trim();
    };

    const reviewBadgeHtml = () => {
      const id = String(reviewBadge.id || "gemini");
      return `<div class="recommendation-label">
          <span class="ai-provider ai-provider-${esc(id)}">
            <img src="${esc(reviewBadge.src)}" alt="${esc(reviewBadge.label || "Review")}" width="32" height="32">
          </span>
          <strong>Priority verdict</strong>
        </div>`;
    };

    const sourceChipHtml = (device) => {
      const src = device?.sourceAttr || {};
      const label = String(src.label || "").trim() || "GSMArena";
      const url = String(src.url || "").trim();
      if (url) {
        return `<a class="source-chip compare-source-chip" href="${esc(url)}" target="_blank" rel="noopener noreferrer">${esc(label)}</a>`;
      }
      return `<span class="source-chip compare-source-chip">${esc(label)}</span>`;
    };

    const parseSpecNumber = (text) => {
      const raw = String(text || "").replace(/,/g, "").trim();
      if (!raw || /^not listed/i.test(raw)) return null;
      const unit = raw.match(/(\d+(?:\.\d+)?)\s*(mah|hz|mp|w|gb|tb|mm|nm|g|h|inch|in|")\b/i);
      if (unit) {
        let n = Number(unit[1]);
        const u = unit[2].toLowerCase();
        if (u === "tb") n *= 1024;
        return Number.isFinite(n) ? n : null;
      }
      if (/[x×]/i.test(raw)) {
        const parts = [...raw.matchAll(/(\d+(?:\.\d+)?)/g)].map((m) => Number(m[1]));
        if (parts.length >= 2) return parts[0] * parts[1];
      }
      const only = raw.match(/^(\d+(?:\.\d+)?)/);
      return only ? Number(only[1]) : null;
    };

    const cameraModuleRank = (text) => {
      const t = String(text || "").toLowerCase();
      if (/\bquad\b/.test(t)) return 4;
      if (/\btriple\b/.test(t)) return 3;
      if (/\bdual\b/.test(t)) return 2;
      if (/\bsingle\b/.test(t)) return 1;
      return null;
    };

    const videoRank = (text) => {
      const t = String(text || "").toLowerCase();
      if (/\b8k\b/.test(t)) return 8000;
      if (/\b4k\b|2160/.test(t)) return 4000;
      if (/\b1440\b|qhd/.test(t)) return 1440;
      if (/\b1080\b|fhd/.test(t)) return 1080;
      if (/\b720\b|hd\b/.test(t)) return 720;
      return parseSpecNumber(text);
    };

    const advantageFlags = (values, label) => {
      const list = values || [];
      const none = list.map(() => false);
      const field = String(label || "");
      const lowerBetter = /weight|thickness|nm\b|height|width|depth/i.test(field);

      const nums = list.map((item) => {
        if (/video/i.test(field)) return videoRank(item?.value);
        const module = cameraModuleRank(item?.value);
        if (module != null && !/\d/.test(String(item?.value || ""))) return module;
        return parseSpecNumber(item?.value);
      });
      const usable = nums.filter((n) => n != null && n > 0);
      if (usable.length >= 2) {
        const unique = new Set(usable.map((n) => Number(n)));
        if (unique.size >= 2) {
          const best = lowerBetter ? Math.min(...usable) : Math.max(...usable);
          return nums.map((n) => n != null && n === best);
        }
      }

      const yesNo = list.map((item) => {
        const t = String(item?.value || "").trim().toLowerCase();
        if (!t || t === "not listed" || t === "-" || t === "-") return null;
        if (/^(no|none|n\/a)$/i.test(t)) return 0;
        if (/^(yes|true)$/i.test(t)) return 1;
        return null;
      });
      if (yesNo.every((n) => n != null) && new Set(yesNo).size >= 2) {
        const best = Math.max(...yesNo);
        return yesNo.map((n) => n === best);
      }

      return none;
    };

    const labelOf = (option) => `${option?.brand || ""} ${option?.model || ""}`.trim();

    const compareNameOf = (device) => {
      let brand = String(device?.brand || "").trim();
      const model = String(device?.model || "").trim();
      if (/-\d{3,5}$/.test(brand)) brand = "";
      if (brand && model) {
        if (model.toLowerCase().startsWith(brand.toLowerCase())) return model;
        return `${brand} ${model}`;
      }
      return model || brand || String(device?.id || "");
    };

    const encodeCompareName = (name) => encodeURIComponent(name).replace(/%20/g, "+");

    const comparePathFromDevices = (devices) => {
      const names = [...new Set(devices.map(compareNameOf).filter(Boolean))];
      if (!names.length) return `${base}/compare`;
      return `${base}/compare?devices=${names.map(encodeCompareName).join(",")}`;
    };

    const syncCompareUrl = () => {
      const path = comparePathFromDevices(selectedDevices());
      history.replaceState({}, "", path);
      return path;
    };

    const rememberOption = (item) => {
      if (!item?.id) return;
      if (!compareOptions.some((o) => o.id === item.id)) {
        compareOptions.push({
          id: item.id,
          brand: item.brand || "",
          model: item.model || "",
          category: item.category || "phone",
        });
      }
    };

    for (const device of initialDevices) rememberOption(device);

    const normalizeRemote = (device) => ({
      id: device.id || device.slug || device.sourceSlug,
      brand: device.brand,
      model: device.model,
      category: device.category,
    });

    const priorityScore = (device, key) => {
      if (!device) return null;
      if (key === "value") {
        if (!device.startingPrice) return null;
        return Math.round((Number(device.score || 0) / Number(device.startingPrice)) * 1000) / 10;
      }
      const scores = device.componentScores || {};
      return scores[key] == null ? null : Number(scores[key]);
    };

    const flatSpecs = (device) => {
      const map = new Map();
      for (const group of device?.specifications || []) {
        const groupName = group.name || group.group || "";
        for (const item of group.items || []) {
          map.set(`${groupName}:${item.label}`, { ...item, group: groupName });
        }
      }
      return map;
    };

    const syncShareLink = () => {
      const shareBtn = document.getElementById("compare-share");
      if (!shareBtn) return;
      shareBtn.onclick = async () => {
        const path = comparePathFromDevices(selectedDevices());
        const url = `${location.origin}${path}`;
        try {
          await navigator.clipboard.writeText(url);
          shareBtn.textContent = "Link copied ✓";
          setTimeout(() => {
            shareBtn.textContent = "Copy shareable view ↗";
          }, 1600);
        } catch {
          window.prompt("Copy this compare link", url);
        }
      };
    };

    const selectedDevices = () => selectedIds.map((id) => deviceMap[id]).filter(Boolean);

    const searchLocal = (needle, excludeIds = []) => {
      const q = needle.trim().toLowerCase();
      const blocked = new Set(excludeIds.filter(Boolean));
      const pool = compareOptions.filter((o) => o.id && !blocked.has(o.id));
      if (!q) return pool.filter((o) => o.category === "phone").slice(0, 12);
      const tokens = q.split(/\s+/).filter(Boolean);
      const scored = [];
      for (const o of pool) {
        const label = labelOf(o).toLowerCase();
        const hay = `${label} ${o.id}`.toLowerCase();
        if (!tokens.every((token) => hay.includes(token))) continue;
        let score = 0;
        if (label.startsWith(q) || hay.includes(` ${q}`)) score += 80;
        if ((o.brand || "").toLowerCase().startsWith(tokens[0])) score += 40;
        if ((o.model || "").toLowerCase().includes(q)) score += 30;
        if ((o.category || "") === "phone") score += 5;
        score += Math.max(0, 20 - Math.min(20, label.length / 4));
        scored.push({ o, score });
      }
      scored.sort((a, b) => b.score - a.score || labelOf(a.o).localeCompare(labelOf(b.o)));
      return scored.slice(0, 20).map((row) => row.o);
    };

    const pickerMarkup = (key, current, excludeIds) => {
      const open = openPickerKey === key;
      const query = open ? compareRoot.dataset.searchQuery || "" : "";
      const searching = compareRoot.dataset.searching === key;
      let remote = [];
      try {
        remote = JSON.parse(compareRoot.dataset.remoteHits || "[]");
      } catch {
        remote = [];
      }
      const localHits = searchLocal(open ? query : "", excludeIds);
      const seen = new Set(localHits.map((item) => item.id));
      const merged = [...localHits];
      for (const item of remote) {
        if (!item?.id || seen.has(item.id) || excludeIds.includes(item.id)) continue;
        if (current && item.id === current.id) continue;
        seen.add(item.id);
        merged.push(item);
      }
      const suggestions = merged.slice(0, 24);
      const inputValue = open || !current ? query : labelOf(current);
      return `<div class="compare-search ${open ? "is-open" : ""}" data-search-root data-picker-key="${esc(key)}">
        <div class="compare-search-field">
          <span aria-hidden="true">⌕</span>
          <input type="search" role="combobox" aria-expanded="${open ? "true" : "false"}"
            autocomplete="off" ${loadingId ? "disabled" : ""}
            placeholder="${current ? esc(labelOf(current)) : "Search brand or model"}"
            value="${esc(inputValue)}" data-picker-input="${esc(key)}" />
        </div>
        ${
          open
            ? `<ul class="compare-search-results" role="listbox">
                ${
                  suggestions.length
                    ? suggestions
                        .map(
                          (o) => `<li><button type="button" role="option" data-pick-id="${esc(o.id)}" data-pick-key="${esc(key)}">
                            <strong>${esc(o.model || o.id)}</strong>
                            <small>${esc(o.brand || "")} · ${esc(o.category || "device")}</small>
                          </button></li>`
                        )
                        .join("")
                    : `<li class="compare-search-empty">${
                        searching
                          ? "Searching live catalog…"
                          : query.trim()
                            ? "No matching devices"
                            : "Type a brand or model"
                      }</li>`
                }
              </ul>`
            : ""
        }
      </div>`;
    };

    const renderTable = () => {
      const devices = selectedDevices();
      const deviceCols = Math.max(devices.length + (draftOpen && devices.length < 4 ? 1 : 0), 1);
      compareTable.style.setProperty("--compare-count", String(deviceCols));
      compareTable.dataset.deviceCount = String(devices.length);
      compareTable.dataset.cols = String(deviceCols);

      const scores = devices.map((d) => priorityScore(d, activePriority));
      const bestScore = Math.max(...scores.map((s) => s ?? -1), -1);
      const winnerIndex = bestScore > 0 ? scores.findIndex((s) => s === bestScore) : -1;
      const winner = winnerIndex >= 0 ? devices[winnerIndex] : null;

      const maps = devices.map(flatSpecs);
      const rowKeys = [...new Set(maps.flatMap((map) => [...map.keys()]))];
      const rows = rowKeys.map((key) => ({
        key,
        group: key.split(":")[0],
        label: key.split(":").slice(1).join(":"),
        values: maps.map((map) => map.get(key)),
      }));

      const products = devices
        .map((device, index) => {
          const remote = String(device.image?.sourceUrl || device.image?.remoteUrl || "").trim();
          const imgSrc = device.image?.cardUrl || device.image?.url;
          const img = imgSrc
            ? `<img src="${esc(imgSrc)}" alt="${esc(`${device.brand || ""} ${device.model || ""}`)}" loading="lazy" decoding="async" data-remote="${esc(remote)}" onerror="(function(el){const r=el.getAttribute('data-remote')||'';if(r&&el.src!==r){el.src=r;return;}el.onerror=null;el.style.display='none';})(this)" />`
            : `<div class="device-visual" style="--device-accent:${esc(device.accent || "#ff7a3d")}"></div>`;
          return `<div class="compare-product ${index === winnerIndex ? "priority-winner" : ""}" data-device-col="${index}">
            <div class="compare-photo">${img}</div>
            ${pickerMarkup(`slot-${index}`, device, selectedIds.filter((_, i) => i !== index))}
            <strong>${device.score != null ? Number(device.score).toFixed(1) : "-"}</strong>
            <small class="js-price" data-price-usd="${device.startingPrice != null ? esc(String(device.startingPrice)) : ""}" data-price-mode="card">${esc(money(device.startingPrice))}</small>
            ${sourceChipHtml(device)}
            ${
              devices.length > 2
                ? `<button type="button" class="compare-draft-cancel" data-remove-id="${esc(device.id)}">Remove</button>`
                : ""
            }
          </div>`;
        })
        .join("");

      const draft =
        draftOpen && devices.length < 4
          ? `<div class="compare-product compare-product-draft">
              <div class="compare-photo compare-photo-empty" aria-hidden="true"><span>⌕</span></div>
              ${pickerMarkup("draft", null, selectedIds)}
              <button type="button" class="compare-draft-cancel" data-cancel-draft>Cancel</button>
            </div>`
          : "";

      const addBtn =
        devices.length < 4 && !draftOpen
          ? `<button class="add-compare-column" type="button" id="compare-add-slot" ${loadingId ? "disabled" : ""}>
              <span>+</span>${loadingId ? "Loading…" : "Add device"}
            </button>`
          : "";

      const verdict = winner
        ? `<strong>Best for ${esc(activePriorityLabel.toLowerCase())}: ${esc(compareNameOf(winner))}</strong>
           <span>${esc(
             firstPersonTake(winner, activePriority) ||
               `I'd pick the ${compareNameOf(winner)} for ${activePriorityLabel.toLowerCase()} in this group - that's the one I'd actually keep.`
           )}</span>`
        : `<strong>Not enough evidence for a ${esc(activePriorityLabel.toLowerCase())} verdict.</strong>
           <span>I'd wait until these models have a complete record before calling a winner.</span>`;

      compareTable.innerHTML = `
        <div class="compare-toolbar">
          <div class="compare-corner"><strong>${devices.length} devices</strong><span>Search to pick 2-4 models</span></div>
          ${addBtn}
        </div>
        <div class="compare-devices">${products}${draft}</div>
        <div class="compare-verdict">
          ${reviewBadgeHtml()}
          <div class="recommendation-content">${verdict}</div>
        </div>
        <div class="compare-specs">
        ${rows
          .map(
            (row) => {
              const leads = advantageFlags(row.values, row.label);
              const hasLead = leads.some(Boolean);
              return `<div class="compare-row-wrap">
              <div class="compare-row${hasLead ? " has-advantage" : ""}" style="--compare-count:${Math.max(devices.length, 1)}">
                <div class="compare-row-label"><small>${esc(row.group)}</small><strong>${esc(row.label)}</strong></div>
                <div class="compare-row-values">
                ${row.values
                  .map(
                    (value, index) =>
                      `<div class="compare-row-value${leads[index] ? " is-advantage" : ""}">${
                        `<em class="advantage-tag${leads[index] ? "" : " is-placeholder"}"${leads[index] ? "" : " aria-hidden=\"true\""}>Lead</em>`
                      }<span>${esc(value?.value ?? "Not listed")}</span></div>`
                  )
                  .join("")}
                </div>
              </div>
            </div>`;
            }
          )
          .join("")}
        </div>`;

      syncShareLink();
      if (compareError) compareError.hidden = true;
      if (openPickerKey) {
        const input = compareTable.querySelector(`[data-picker-input="${openPickerKey}"]`);
        if (input) {
          input.value = compareRoot.dataset.searchQuery || "";
          input.focus();
        }
        updateOpenPickerResults();
      }
    };

    const loadDevice = async (id) => {
      if (deviceMap[id]) return deviceMap[id];
      loadingId = id;
      renderTable();
      try {
        const payload = await api(`/api/devices/${encodeURIComponent(id)}`);
        const device = payload.data;
        if (!device?.id) return null;
        deviceMap[id] = device;
        deviceMap[device.id] = device;
        rememberOption(device);
        return device;
      } catch {
        return null;
      } finally {
        loadingId = null;
      }
    };

    const updateSlot = async (index, id) => {
      const loaded = await loadDevice(id);
      if (!loaded) {
        if (compareError) {
          compareError.hidden = false;
          compareError.textContent = "Could not load that device. Try another model.";
        }
        renderTable();
        return;
      }
      selectedIds = selectedIds.map((item, itemIndex) => (itemIndex === index ? loaded.id : item));
      selectedIds = selectedIds.filter((item, itemIndex, array) => array.indexOf(item) === itemIndex);
      openPickerKey = null;
      compareRoot.dataset.searchQuery = "";
      compareRoot.dataset.remoteHits = "[]";
      syncCompareUrl();
      renderTable();
    };

    const addDevice = async (id) => {
      if (selectedIds.length >= 4) return;
      const loaded = await loadDevice(id);
      if (!loaded) {
        if (compareError) {
          compareError.hidden = false;
          compareError.textContent = "Could not load that device. Try another model.";
        }
        renderTable();
        return;
      }
      if (!selectedIds.includes(loaded.id)) selectedIds = [...selectedIds, loaded.id].slice(0, 4);
      draftOpen = false;
      openPickerKey = null;
      compareRoot.dataset.searchQuery = "";
      compareRoot.dataset.remoteHits = "[]";
      syncCompareUrl();
      renderTable();
    };

    const excludeForKey = (key) => {
      if (key === "draft") return [...selectedIds];
      if (key.startsWith("slot-")) {
        const index = Number(key.slice(5));
        return selectedIds.filter((_, i) => i !== index);
      }
      return [...selectedIds];
    };

    const currentForKey = (key) => {
      if (!key.startsWith("slot-")) return null;
      const index = Number(key.slice(5));
      return deviceMap[selectedIds[index]] || null;
    };

    const buildSuggestions = (key) => {
      const query = compareRoot.dataset.searchQuery || "";
      const excludeIds = excludeForKey(key);
      const current = currentForKey(key);
      let remote = [];
      try {
        remote = JSON.parse(compareRoot.dataset.remoteHits || "[]");
      } catch {
        remote = [];
      }
      const localHits = searchLocal(query, excludeIds);
      const seen = new Set(localHits.map((item) => item.id));
      const merged = [...localHits];
      for (const item of remote) {
        if (!item?.id || seen.has(item.id) || excludeIds.includes(item.id)) continue;
        if (current && item.id === current.id) continue;
        seen.add(item.id);
        merged.push(item);
      }
      return merged.slice(0, 24);
    };

    const updateOpenPickerResults = () => {
      if (!openPickerKey) return;
      const root = compareTable.querySelector(`[data-picker-key="${CSS.escape(openPickerKey)}"]`);
      if (!root) return;
      root.classList.add("is-open");
      const input = root.querySelector("[data-picker-input]");
      if (input) input.setAttribute("aria-expanded", "true");
      let list = root.querySelector(".compare-search-results");
      if (!list) {
        list = document.createElement("ul");
        list.className = "compare-search-results";
        list.setAttribute("role", "listbox");
        root.appendChild(list);
      }
      const query = compareRoot.dataset.searchQuery || "";
      const searching = compareRoot.dataset.searching === openPickerKey;
      const suggestions = buildSuggestions(openPickerKey);
      if (!suggestions.length) {
        list.innerHTML = `<li class="compare-search-empty">${
          searching ? "Searching live catalog…" : query.trim() ? "No matching devices" : "Type a brand or model"
        }</li>`;
        return;
      }
      list.innerHTML = suggestions
        .map(
          (o) => `<li><button type="button" role="option" data-pick-id="${esc(o.id)}" data-pick-key="${esc(openPickerKey)}">
            <strong>${esc(o.model || o.id)}</strong>
            <small>${esc(o.brand || "")} · ${esc(o.category || "device")}</small>
          </button></li>`
        )
        .join("");
    };

    const closeOpenPicker = () => {
      if (!openPickerKey) return;
      const root = compareTable.querySelector(`[data-picker-key="${CSS.escape(openPickerKey)}"]`);
      if (root) {
        root.classList.remove("is-open");
        const input = root.querySelector("[data-picker-input]");
        const current = currentForKey(openPickerKey);
        if (input) {
          input.setAttribute("aria-expanded", "false");
          input.value = current ? labelOf(current) : "";
        }
        root.querySelector(".compare-search-results")?.remove();
      }
      openPickerKey = null;
      compareRoot.dataset.searchQuery = "";
      compareRoot.dataset.remoteHits = "[]";
      compareRoot.dataset.searching = "";
    };

    const runRemoteSearch = (key, needle) => {
      clearTimeout(searchTimer);
      if (needle.trim().length < 2) {
        compareRoot.dataset.remoteHits = "[]";
        compareRoot.dataset.searching = "";
        if (openPickerKey === key) updateOpenPickerResults();
        return;
      }
      compareRoot.dataset.searching = key;
      if (openPickerKey === key) updateOpenPickerResults();
      searchTimer = setTimeout(async () => {
        try {
          // Prefer catalog ids, then live hits (same merge as API default).
          const payload = await api(`/api/search?q=${encodeURIComponent(needle.trim())}&limit=24`);
          const remote = (payload.data || []).map(normalizeRemote).filter((item) => item.id);
          for (const item of remote) rememberOption(item);
          compareRoot.dataset.remoteHits = JSON.stringify(remote);
        } catch {
          // Fall back to local catalog-only search if live search fails on host.
          try {
            const payload = await api(`/api/search?q=${encodeURIComponent(needle.trim())}&limit=24&source=catalog`);
            const remote = (payload.data || []).map(normalizeRemote).filter((item) => item.id);
            for (const item of remote) rememberOption(item);
            compareRoot.dataset.remoteHits = JSON.stringify(remote);
          } catch {
            compareRoot.dataset.remoteHits = "[]";
          }
        } finally {
          if (compareRoot.dataset.searching === key) compareRoot.dataset.searching = "";
          if (openPickerKey === key) updateOpenPickerResults();
        }
      }, 220);
    };

    compareRoot.addEventListener("focusin", (event) => {
      const input = event.target.closest("[data-picker-input]");
      if (!input) return;
      openPickerKey = input.dataset.pickerInput;
      compareRoot.dataset.searchQuery = "";
      compareRoot.dataset.remoteHits = "[]";
      input.value = "";
      updateOpenPickerResults();
    });

    compareRoot.addEventListener("input", (event) => {
      const input = event.target.closest("[data-picker-input]");
      if (!input) return;
      openPickerKey = input.dataset.pickerInput;
      compareRoot.dataset.searchQuery = input.value;
      updateOpenPickerResults();
      runRemoteSearch(openPickerKey, input.value);
    });

    compareRoot.addEventListener("keydown", (event) => {
      const input = event.target.closest("[data-picker-input]");
      if (!input) return;
      if (event.key === "Escape") {
        event.preventDefault();
        closeOpenPicker();
      }
      if (event.key === "Enter") {
        const first = compareRoot.querySelector("[data-pick-id]");
        if (first) {
          event.preventDefault();
          first.dispatchEvent(new MouseEvent("mousedown", { bubbles: true, cancelable: true }));
        }
      }
    });

    // Use mousedown so picks register before blur/close (workers.dev pattern).
    compareRoot.addEventListener("mousedown", (event) => {
      const pick = event.target.closest("[data-pick-id]");
      if (pick) {
        event.preventDefault();
        const key = pick.dataset.pickKey || "";
        const id = pick.getAttribute("data-pick-id");
        if (!id) return;
        if (key === "draft") addDevice(id);
        else if (key.startsWith("slot-")) updateSlot(Number(key.slice(5)), id);
        return;
      }
      if (event.target.closest("#compare-add-slot")) {
        draftOpen = true;
        openPickerKey = "draft";
        compareRoot.dataset.searchQuery = "";
        compareRoot.dataset.remoteHits = "[]";
        renderTable();
        return;
      }
      if (event.target.closest("[data-cancel-draft]")) {
        draftOpen = false;
        openPickerKey = null;
        renderTable();
        return;
      }
      const remove = event.target.closest("[data-remove-id]");
      if (remove) {
        const id = remove.getAttribute("data-remove-id");
        selectedIds = selectedIds.filter((item) => item !== id);
        syncCompareUrl();
        renderTable();
      }
    });

    document.addEventListener("mousedown", (event) => {
      if (!openPickerKey) return;
      if (event.target.closest("[data-search-root]") || event.target.closest("[data-pick-id]")) return;
      closeOpenPicker();
    });

    document.getElementById("compare-priorities")?.addEventListener("click", (event) => {
      const btn = event.target.closest("[data-priority]");
      if (!btn) return;
      activePriority = btn.dataset.priority;
      activePriorityLabel = btn.dataset.label || PRIORITY_META[activePriority] || activePriority;
      document.querySelectorAll("#compare-priorities [data-priority]").forEach((el) => {
        el.classList.toggle("active", el === btn);
      });
      renderTable();
    });

    // Warm a larger local pool so typing works even before remote search returns.
    Promise.all([
      api("/api/devices?category=phone&limit=48&source=catalog"),
      api("/api/devices?category=tablet&limit=24&source=catalog"),
      api("/api/devices?category=watch&limit=24&source=catalog"),
    ])
      .then((payloads) => {
        for (const payload of payloads) {
          for (const device of payload.data || []) rememberOption(normalizeRemote(device));
        }
      })
      .catch(() => {});

    renderTable();
    syncCompareUrl();
  }

  /* --- Reviews / admin (unchanged behavior) --- */
  const reviewForm = document.getElementById("user-review-form");
  reviewForm?.addEventListener("submit", async (event) => {
    event.preventDefault();
    const fd = new FormData(reviewForm);
    const status = reviewForm.querySelector(".form-status");
    try {
      await api("/api/user-reviews", {
        method: "POST",
        body: JSON.stringify({
          deviceId: reviewForm.dataset.deviceId,
          rating: Number(fd.get("rating")),
          title: fd.get("title"),
          body: fd.get("body"),
          website: fd.get("website") || "",
        }),
      });
      if (status) {
        status.hidden = false;
        status.textContent = "Thanks - your review is pending moderation.";
      }
      reviewForm.reset();
    } catch (err) {
      if (status) {
        status.hidden = false;
        status.textContent = err.message;
      }
    }
  });

  const importForm = document.getElementById("admin-import-form");
  importForm?.addEventListener("submit", async (event) => {
    event.preventDefault();
    const fd = new FormData(importForm);
    const out = document.getElementById("admin-import-out");
    try {
      const payload = await api("/api/admin/import", {
        method: "POST",
        headers: { Authorization: `Bearer ${fd.get("token")}` },
        body: JSON.stringify({
          provider: fd.get("provider"),
          fullRefresh: fd.get("fullRefresh") === "on",
        }),
      });
      if (out) {
        out.hidden = false;
        out.textContent = JSON.stringify(payload, null, 2);
      }
    } catch (err) {
      if (out) {
        out.hidden = false;
        out.textContent = err.message;
      }
    }
  });

  const verifyForm = document.getElementById("admin-verify-form");
  verifyForm?.addEventListener("submit", async (event) => {
    event.preventDefault();
    const fd = new FormData(verifyForm);
    const out = document.getElementById("admin-verify-out");
    try {
      const payload = await api("/api/admin/verify", {
        method: "POST",
        headers: { Authorization: `Bearer ${fd.get("token")}` },
        body: JSON.stringify({
          deviceId: fd.get("deviceId"),
          fieldPath: fd.get("fieldPath"),
          sourceId: fd.get("sourceId"),
          status: fd.get("status"),
          note: fd.get("note"),
        }),
      });
      if (out) {
        out.hidden = false;
        out.textContent = JSON.stringify(payload, null, 2);
      }
    } catch (err) {
      if (out) {
        out.hidden = false;
        out.textContent = err.message;
      }
    }
  });

  const lightboxRoot = (() => {
    const existing = document.getElementById("cm-lightbox");
    if (existing) return existing;
    const el = document.createElement("div");
    el.id = "cm-lightbox";
    el.className = "cm-lightbox";
    el.hidden = true;
    el.innerHTML = `
      <button type="button" class="cm-lightbox-backdrop" data-lightbox-close aria-label="Close photo"></button>
      <div class="cm-lightbox-dialog" role="dialog" aria-modal="true" aria-label="Product photo">
        <button type="button" class="cm-lightbox-close" data-lightbox-close aria-label="Close">×</button>
        <img alt="" />
      </div>`;
    document.body.appendChild(el);
    return el;
  })();

  const lightboxImg = lightboxRoot.querySelector("img");
  const openLightbox = (src, alt = "") => {
    if (!src || !lightboxImg) return;
    lightboxImg.src = src;
    lightboxImg.alt = alt;
    lightboxRoot.hidden = false;
    document.documentElement.classList.add("lightbox-open");
  };
  const closeLightbox = () => {
    lightboxRoot.hidden = true;
    document.documentElement.classList.remove("lightbox-open");
    if (lightboxImg) lightboxImg.removeAttribute("src");
  };

  document.addEventListener("click", (event) => {
    const trigger = event.target.closest("[data-lightbox-src]");
    if (trigger) {
      event.preventDefault();
      openLightbox(trigger.getAttribute("data-lightbox-src"), trigger.getAttribute("data-lightbox-alt") || "");
      return;
    }
    if (event.target.closest("[data-lightbox-close]")) {
      closeLightbox();
    }
  });
  document.addEventListener("keydown", (event) => {
    if (event.key === "Escape" && !lightboxRoot.hidden) closeLightbox();
  });

  const colorPicker = document.querySelector("[data-color-picker]");
  if (colorPicker) {
    const heroImg = colorPicker.querySelector("[data-hero-photo]");
    const heroTrigger = colorPicker.querySelector(".product-photo-trigger");
    const stage = colorPicker.querySelector("[data-color-stage]");
    const selectedLabel = colorPicker.querySelector("[data-selected-color]");
    const heroCaption = colorPicker.querySelector("[data-hero-caption]");
    const baseSrc = heroImg ? heroImg.getAttribute("src") || "" : "";
    const firstSwatch = colorPicker.querySelector(".color-swatch");

    const applyColor = (swatch) => {
      colorPicker.querySelectorAll(".color-swatch").forEach((other) => {
        other.classList.toggle("is-active", other === swatch);
        other.setAttribute("aria-checked", other === swatch ? "true" : "false");
      });
      const name = swatch.getAttribute("data-color-name") || "";
      const hex = swatch.getAttribute("data-color-hex") || "#888888";
      const wash = swatch.getAttribute("data-wash-mode") || "color";
      const candidate = swatch.getAttribute("data-color-image") || "";
      const fallback = swatch.getAttribute("data-fallback-image") || baseSrc;
      // Only data-real-photo marks a true finish still (never invent wash as "real").
      const realPhoto = swatch.getAttribute("data-real-photo") === "1";
      const isThumb = /\/vv\/bigpic\//i.test(candidate);
      const usableCandidate = Boolean(candidate && !isThumb);
      // First chip restores the lineup / first-pics hero; others swap to finish or wash base.
      const nextSrc = swatch === firstSwatch
        ? baseSrc || fallback
        : usableCandidate
          ? candidate
          : baseSrc || fallback;
      const mode = swatch === firstSwatch || realPhoto ? "off" : wash;
      if (selectedLabel) selectedLabel.textContent = name;
      if (heroCaption && name) heroCaption.textContent = name;
      if (stage) {
        stage.style.setProperty("--color-wash", hex);
        stage.setAttribute("data-wash", mode);
      }
      if (heroImg) {
        if (nextSrc && heroImg.getAttribute("src") !== nextSrc) {
          heroImg.src = nextSrc;
        }
        heroImg.style.filter = "";
        if (heroTrigger) heroTrigger.setAttribute("data-lightbox-src", nextSrc || baseSrc);
      }
    };

    colorPicker.querySelectorAll(".color-swatch").forEach((swatch) => {
      swatch.addEventListener("click", () => applyColor(swatch));
      swatch.addEventListener("keydown", (event) => {
        if (event.key === "Enter" || event.key === " ") {
          event.preventDefault();
          applyColor(swatch);
        }
      });
    });
  }

  /* === Progressive Web App install / open === */
  const INSTALLED_KEY = "cm-pwa-installed";
  const dismissedKey = "cm-pwa-dismissed";
  const rootEl = document.documentElement;
  const isIos = /iphone|ipad|ipod/i.test(window.navigator.userAgent);
  const installButtons = Array.from(document.querySelectorAll("[data-pwa-install]"));
  const mobileInstallButtons = Array.from(document.querySelectorAll(".mobile-install-link"));
  const desktopInstallButtons = Array.from(
    document.querySelectorAll(".header-install, .pwa-install-banner [data-pwa-install]")
  );
  const openButtons = Array.from(document.querySelectorAll("[data-pwa-open]"));
  const mobileOpenButtons = Array.from(document.querySelectorAll(".mobile-open-app"));
  const desktopOpenButtons = Array.from(document.querySelectorAll(".header-open-app"));
  const banner = document.querySelector("[data-pwa-banner]");
  const dismissBtn = document.querySelector("[data-pwa-dismiss]");
  const iosSheet = document.querySelector("[data-pwa-ios]");
  const iosClose = document.querySelector("[data-pwa-ios-close]");
  const openAppUrl = `${base || ""}/`;

  let deferredPrompt = window.CM_DEFERRED_PROMPT || null;
  let relatedInstalled = false;
  let canInstall = !!deferredPrompt;

  const displayInstalled = () =>
    window.matchMedia("(display-mode: standalone)").matches ||
    window.matchMedia("(display-mode: fullscreen)").matches ||
    window.matchMedia("(display-mode: minimal-ui)").matches ||
    window.matchMedia("(display-mode: window-controls-overlay)").matches ||
    window.navigator.standalone === true;

  const readInstalledFlag = () => {
    try {
      return localStorage.getItem(INSTALLED_KEY) === "1";
    } catch {
      return false;
    }
  };

  const markInstalled = () => {
    try {
      localStorage.setItem(INSTALLED_KEY, "1");
    } catch {
      /* ignore */
    }
    rootEl.classList.add("cm-pwa-installed");
    rootEl.classList.remove("cm-pwa-installable");
  };

  const clearInstalledMark = () => {
    try {
      localStorage.removeItem(INSTALLED_KEY);
    } catch {
      /* ignore */
    }
    if (!displayInstalled()) rootEl.classList.remove("cm-pwa-installed");
  };

  const setHidden = (els, hidden) => {
    els.forEach((el) => {
      if (!el) return;
      if (hidden) el.setAttribute("hidden", "");
      else el.removeAttribute("hidden");
    });
  };

  const takeDeferredPrompt = () => {
    if (window.CM_DEFERRED_PROMPT) {
      deferredPrompt = window.CM_DEFERRED_PROMPT;
      canInstall = true;
    }
    return deferredPrompt;
  };

  const syncPwaUi = () => {
    takeDeferredPrompt();
    const inApp = displayInstalled();

    // Already running as the installed app - never show install/open chrome.
    if (inApp) {
      markInstalled();
      rootEl.classList.add("cm-pwa-standalone");
      rootEl.classList.remove("cm-pwa-installable");
      setHidden(installButtons, true);
      setHidden(openButtons, true);
      if (banner) banner.hidden = true;
      if (iosSheet) iosSheet.hidden = true;
      return;
    }

    rootEl.classList.remove("cm-pwa-standalone");

    // Only trust the browser API for "already installed in browser".
    // A localStorage flag alone was hiding Install on desktop (Open is CSS-hidden there).
    if (relatedInstalled) {
      markInstalled();
      rootEl.classList.remove("cm-pwa-installable");
      setHidden(installButtons, true);
      setHidden(mobileOpenButtons, false);
      setHidden(desktopOpenButtons, true);
      if (banner) banner.hidden = true;
      if (iosSheet) iosSheet.hidden = true;
      return;
    }

    // Not installed - always show Install (native prompt when available, guide otherwise).
    clearInstalledMark();
    setHidden(openButtons, true);
    rootEl.classList.add("cm-pwa-installable");
    setHidden(mobileInstallButtons, false);
    setHidden(desktopInstallButtons, false);
    if (banner) {
      banner.hidden = !canInstall || !!localStorage.getItem(dismissedKey);
    }
  };

  const triggerInstall = async () => {
    if (displayInstalled()) {
      syncPwaUi();
      return;
    }

    takeDeferredPrompt();
    if (!deferredPrompt) {
      await new Promise((resolve) => {
        const timer = window.setTimeout(resolve, 1500);
        const onReady = () => {
          window.clearTimeout(timer);
          window.removeEventListener("cm:beforeinstallprompt", onReady);
          resolve();
        };
        window.addEventListener("cm:beforeinstallprompt", onReady);
      });
      takeDeferredPrompt();
    }

    if (deferredPrompt) {
      try {
        deferredPrompt.prompt();
        const choice = await deferredPrompt.userChoice.catch(() => null);
        deferredPrompt = null;
        window.CM_DEFERRED_PROMPT = null;
        canInstall = false;
        if (choice && choice.outcome === "accepted") {
          markInstalled();
          relatedInstalled = true;
          try {
            localStorage.setItem(dismissedKey, "1");
          } catch {
            /* ignore */
          }
        } else if (choice && choice.outcome === "dismissed") {
          // Keep UI in installable state if Chrome re-offers later.
          syncPwaUi();
          return;
        }
      } catch {
        /* ignore */
      }
      syncPwaUi();
      return;
    }

    // No native prompt available yet - show short install steps.
    if (iosSheet) {
      iosSheet.hidden = false;
    }
  };

  openButtons.forEach((el) => {
    el.setAttribute("href", openAppUrl);
    el.addEventListener("click", (event) => {
      event.preventDefault();
      window.location.assign(openAppUrl);
    });
  });

  installButtons.forEach((btn) => {
    btn.addEventListener("click", (e) => {
      e.preventDefault();
      triggerInstall();
    });
  });

  dismissBtn?.addEventListener("click", () => {
    try {
      localStorage.setItem(dismissedKey, "1");
    } catch {
      /* ignore */
    }
    if (banner) banner.hidden = true;
  });

  iosClose?.addEventListener("click", () => {
    if (iosSheet) iosSheet.hidden = true;
  });
  iosSheet?.addEventListener("click", (event) => {
    if (event.target === iosSheet) iosSheet.hidden = true;
  });

  window.addEventListener("appinstalled", () => {
    relatedInstalled = true;
    canInstall = false;
    deferredPrompt = null;
    window.CM_DEFERRED_PROMPT = null;
    markInstalled();
    syncPwaUi();
  });

  const armPrompt = (event) => {
    if (displayInstalled()) {
      deferredPrompt = null;
      window.CM_DEFERRED_PROMPT = null;
      canInstall = false;
      syncPwaUi();
      return;
    }
    // Browser says install is available again (including after uninstall).
    relatedInstalled = false;
    canInstall = true;
    deferredPrompt = event;
    window.CM_DEFERRED_PROMPT = event;
    clearInstalledMark();
    syncPwaUi();
  };

  window.addEventListener("beforeinstallprompt", (event) => {
    event.preventDefault();
    armPrompt(event);
  });

  window.addEventListener("cm:beforeinstallprompt", () => {
    if (window.CM_DEFERRED_PROMPT) armPrompt(window.CM_DEFERRED_PROMPT);
  });

  const refreshRelatedApps = () => {
    if (!navigator.getInstalledRelatedApps) {
      syncPwaUi();
      return Promise.resolve();
    }
    return navigator
      .getInstalledRelatedApps()
      .then((apps) => {
        relatedInstalled = Array.isArray(apps) && apps.length > 0;
        if (relatedInstalled) {
          canInstall = false;
          deferredPrompt = null;
          window.CM_DEFERRED_PROMPT = null;
          markInstalled();
        } else if (!canInstall) {
          // Confirmed not installed - allow Install to return after uninstall.
          clearInstalledMark();
        }
        syncPwaUi();
      })
      .catch(() => syncPwaUi());
  };

  takeDeferredPrompt();
  syncPwaUi();
  refreshRelatedApps();
  window.setTimeout(refreshRelatedApps, 1500);
  window.setTimeout(refreshRelatedApps, 5000);

  if ("serviceWorker" in navigator) {
    const swUrl = `${base}/sw.js?v=4`;
    const registerSw = async () => {
      try {
        const existing = await navigator.serviceWorker.getRegistrations();
        for (const reg of existing) {
          try {
            const script = reg.active?.scriptURL || reg.waiting?.scriptURL || reg.installing?.scriptURL;
            if (!script) continue;
            const res = await fetch(script, { cache: "no-store", credentials: "same-origin" });
            const body = await res.text();
            if (body.includes("slowAES") || body.includes("<html")) {
              await reg.unregister();
            }
          } catch {
            /* ignore */
          }
        }
        await navigator.serviceWorker.register(swUrl, {
          scope: `${base}/` || "/",
          updateViaCache: "none",
        });
      } catch {
        /* ignore */
      }
    };
    registerSw();
  }

})();

console.log("Ribbon JS loaded");

document.addEventListener("DOMContentLoaded", () => {
  const rb = document.querySelector(".rb");
  const tabs = document.querySelectorAll(".rb-tab");
  const pages = document.querySelectorAll(".rb-page");
  const ribbon = document.querySelector(".rb-ribbon");
  const brand = document.querySelector(".rb-brand");
  const rbCollapsedStorageKey = "rb.collapsed";
  const rbRibbonScrollKey = "rb.ribbon.scrollLeft";
  const rbTabsScrollKey = "rb.tabs.scrollLeft";
  const rbActiveTileKey = "rb.tile.activePath";

  const ribbonIconMap = {
    "fi-rr-apps": "/images/ribbon-icons/payroll.png",
    "fi-rr-wallet": "/images/ribbon-icons/payroll.png",
    "fi-rr-money-bills": "/images/ribbon-icons/payroll.png",
    "fi-rr-bank": "/images/ribbon-icons/payroll.png",
    "fi-rr-gear": "/images/ribbon-icons/gear.png",
    "fi-rr-settings": "/images/ribbon-icons/gear.png",
    "fi-rr-clipboard-list": "/images/ribbon-icons/clipboard.png",
    "fi-rr-document": "/images/ribbon-icons/invoice.png",
    "fi-rr-file-invoice-dollar": "/images/ribbon-icons/invoice.png",
    "fi-rr-chart-line-up": "/images/ribbon-icons/chart.png",
    "fi-rr-chart-pie-alt": "/images/ribbon-icons/chart.png",
    "fi-rr-chart-histogram": "/images/ribbon-icons/chart.png",
    "fi-rr-badge-percent": "/images/ribbon-icons/chart.png",
    "fi-rr-house-chimney": "/images/ribbon-icons/house.png",
    "fi-rr-building": "/images/ribbon-icons/house.png",
    "fi-rr-folder-open": "/images/ribbon-icons/folder.png",
    "fi-rr-calendar-lines": "/images/ribbon-icons/calendar.png",
    "fi-rr-calendar-day": "/images/ribbon-icons/calendar.png",
    "fi-rr-calendar-clock": "/images/ribbon-icons/calendar.png",
    "fi-rr-alarm-clock": "/images/ribbon-icons/calendar.png",
    "fi-rr-clock": "/images/ribbon-icons/calendar.png",
    "fi-rr-time-check": "/images/ribbon-icons/calendar.png",
    "fi-rr-time-past": "/images/ribbon-icons/calendar.png",
    "fi-rr-shield-check": "/images/ribbon-icons/shield.png",
    "fi-rr-badge-check": "/images/ribbon-icons/shield.png",
    "fi-rr-user": "/images/ribbon-icons/employee.png",
    "fi-rr-users": "/images/ribbon-icons/employee.png",
    "fi-rr-comment-alt": "/images/ribbon-icons/employee.png",
    "fi-rr-briefcase": "/images/ribbon-icons/briefcase.png",
    "fi-rr-plane": "/images/ribbon-icons/plane.png",
    "fi-rr-plane-alt": "/images/ribbon-icons/plane.png",
    "fi-rr-globe": "/images/ribbon-icons/globe.png",
    "fi-rr-truck-side": "/images/ribbon-icons/truck.png",
    "fi-rr-gift": "/images/ribbon-icons/gift.png",
  };

  const hydrateRibbonIcons = () => {
    const iconTargets = document.querySelectorAll(".rb-brand-mark i, .rb-tab i, .rb-tile i");

    iconTargets.forEach((node) => {
      const iconClass = Array.from(node.classList).find((cls) => cls.startsWith("fi-rr-"));
      const src = node.dataset.rbIcon || (iconClass ? ribbonIconMap[iconClass] : null);

      if (!src) return;

      const img = document.createElement("img");
      img.src = src;
      img.alt = "";
      img.setAttribute("aria-hidden", "true");
      img.decoding = "async";
      img.loading = "eager";

      node.replaceWith(img);
    });
  };


  // keep content from being blocked

  const setHeight = () => {
    if (!rb) return;
    document.documentElement.style.setProperty("--rb-fixed-h", rb.offsetHeight + "px");
  };


  // activate ribbon page
 
  const activate = (key) => {
    tabs.forEach((t) => t.classList.toggle("is-active", t.dataset.ribbon === key));
    pages.forEach((p) => p.classList.toggle("is-active", p.dataset.ribbonPage === key));

    const page = key ? document.querySelector(`.rb-page[data-ribbon-page="${key}"]`) : null;
    const hasOpenPage = Boolean(page);

    if (rb) rb.classList.toggle("rb--menu-closed", !hasOpenPage);
    if (ribbon) ribbon.classList.toggle("is-closed", !hasOpenPage);

    setHeight();

    // if no tile active in this page, keep first tile active for UI
    if (!page) return;

    const hasActive = page.querySelector(".rb-tile.is-active");
    if (!hasActive) {
      const first = page.querySelector(".rb-tile");
      if (first) first.classList.add("is-active");
    }
  };


  // URL helpers
  const path = window.location.pathname;

  const detectKeyFromUrl = () => {
    // Blade already knows which ribbon owns the current route. Prefer that
    // server-rendered value so client-side route detection cannot select a
    // different submenu (for example, Utilities pages under /report).
    const serverActiveRibbon = rb?.dataset.activeRibbon;
    if (serverActiveRibbon) return serverActiveRibbon;

    if (path === "/dashboard" || path === "/") return null;
    if (
      path.startsWith("/report/payroll") ||
      path.startsWith("/report/payslip") ||
      path.startsWith("/report/activitylogs") ||
      path.startsWith("/report/company-issued-items") ||
      path.startsWith("/report/account-charges") ||
      path.startsWith("/report/retention") ||
      path.startsWith("/report/cash-advance") ||
      path.startsWith("/transaction/employee-account-charges") ||
      path.startsWith("/transaction/account-charge") ||
      path.startsWith("/transaction/member_obligatory_deduction") ||
      path.startsWith("/transaction/holiday") ||
      path.startsWith("/transaction/loan") ||
      path.startsWith("/transaction/cash-advance") ||
      path.startsWith("/transaction/retention-requests") ||
      path.startsWith("/transaction/retention-withdrawals")
    ) return "utilities";
    if (path.startsWith("/transaction")) return "transactions";
    if (path.startsWith("/setup")) return "setup";
    if (path.startsWith("/report")) return "reports";
    if (path.startsWith("/employee_page/dashboard")) return "employee-dashboard";
    if (path.startsWith("/employee_page/filling")) return "filling";
    if (path.startsWith("/employee_page/memos")) return "employee-others";
    if (path.startsWith("/employee_page/announcements")) return "employee-others";
    if (path.startsWith("/employee_page/approval")) return "approval";
    if (path.startsWith("/employee_page/employee-mydtr")) return "employee-others";
    if (path.startsWith("/employee_page/employee-pay-slip")) return "employee-others";
    if (path.startsWith("/employee_page/issued-items")) return "employee-others";
    if (path.startsWith("/employee_page/payables")) return "employee-others";
    if (path.startsWith("/employee_page/retention")) return "employee-others";

    return localStorage.getItem("rb.active") || null;
  };

  const markTileFromUrl = () => {
    document.querySelectorAll(".rb-tile").forEach((t) => t.classList.remove("is-active"));

    const tiles = Array.from(document.querySelectorAll(".rb-tile"));
    const activeTile = tiles.find((a) => {
      const href = a.getAttribute("href");
      if (!href || href === "#") return false;
      try {
        return new URL(href, window.location.origin).pathname === path;
      } catch {
        return false;
      }
    });

    if (activeTile) {
      activeTile.classList.add("is-active");
      try {
        localStorage.setItem(rbActiveTileKey, path);
      } catch {}
    }
  };


  // main tabs click

  tabs.forEach((btn) => {
    btn.addEventListener("click", (e) => {
      // if a tab is accidentally an <a href="#">, prevent jump
      if (btn.tagName.toLowerCase() === "a" && btn.getAttribute("href") === "#") {
        e.preventDefault();
      }

      const key = btn.dataset.ribbon;
      if (key) localStorage.setItem("rb.active", key);
      saveMenuScrollState();
      activate(key);
    });
  });


  // tiles click set active tile + remember parent tab

  document.querySelectorAll(".rb-tile").forEach((a) => {
    a.addEventListener("click", (e) => {
      // if tile is a placeholder
      if (a.getAttribute("href") === "#") e.preventDefault();

      const page = a.closest(".rb-page");
      if (!page) return;

      localStorage.setItem("rb.active", page.dataset.ribbonPage);
      saveMenuScrollState();
      try {
        const href = a.getAttribute("href");
        if (href && href !== "#") {
          const p = new URL(href, window.location.origin).pathname;
          localStorage.setItem(rbActiveTileKey, p);
        }
      } catch {}

      page.querySelectorAll(".rb-tile.is-active").forEach((x) => x.classList.remove("is-active"));
      a.classList.add("is-active");
    });
  });


  // USER DROPDOWN 
 
  const userBtn = document.getElementById("rbUserBtn");
  const menu = document.getElementById("rbUserMenu");
  const themeSettingsBtn = document.getElementById("rbThemeSettingsBtn");

  const closeMenu = () => {
    if (!menu || !userBtn) return;
    menu.classList.remove("open");
    userBtn.setAttribute("aria-expanded", "false");
  };

  const toggleMenu = () => {
    if (!menu || !userBtn) return;
    const willOpen = !menu.classList.contains("open");
    menu.classList.toggle("open", willOpen);
    userBtn.setAttribute("aria-expanded", willOpen ? "true" : "false");
  };

  if (userBtn && menu) {
    // toggle on button click
    userBtn.addEventListener("click", (e) => {
      e.preventDefault();
      e.stopPropagation(); //  prevent document click from instantly closing
      toggleMenu();
    });

    //  clicking inside menu should NOT close it
    menu.addEventListener("click", (e) => {
      e.stopPropagation();
    });

    // close when clicking outside
    document.addEventListener("click", () => closeMenu());

    // close on ESC
    document.addEventListener("keydown", (e) => {
      if (e.key === "Escape") closeMenu();
    });
  }

  themeSettingsBtn?.addEventListener("click", (e) => {
    e.preventDefault();
    closeMenu();
    const themeModalElement = document.getElementById("appThemeModal");
    const themeModal = themeModalElement && window.bootstrap?.Modal
      ? window.bootstrap.Modal.getOrCreateInstance(themeModalElement)
      : null;
    themeModal?.show();
  });

  // -----------------------------
  // ribbon horizontal scroll with mouse wheel
  // -----------------------------
  if (ribbon) {
    ribbon.addEventListener(
      "wheel",
      (e) => {
        if (e.deltaY !== 0) {
          e.preventDefault();
          ribbon.scrollLeft += e.deltaY;
        }
      },
      { passive: false }
    );
  }

  // -----------------------------
  // persist/restore menu scroll state
  // -----------------------------
  const rbTabs = document.querySelector(".rb-tabs");

  const restoreMenuScrollState = () => {
    try {
      if (rbTabs) {
        const savedTabs = parseInt(localStorage.getItem(rbTabsScrollKey) || "", 10);
        if (!Number.isNaN(savedTabs)) rbTabs.scrollLeft = savedTabs;
      }
      if (ribbon) {
        const savedRibbon = parseInt(localStorage.getItem(rbRibbonScrollKey) || "", 10);
        if (!Number.isNaN(savedRibbon)) ribbon.scrollLeft = savedRibbon;
      }
    } catch {}
  };

  const saveMenuScrollState = () => {
    try {
      if (rbTabs) localStorage.setItem(rbTabsScrollKey, String(rbTabs.scrollLeft || 0));
      if (ribbon) localStorage.setItem(rbRibbonScrollKey, String(ribbon.scrollLeft || 0));
    } catch {}
  };

  const attachScrollSaver = (el) => {
    if (!el) return;
    let raf = 0;
    el.addEventListener(
      "scroll",
      () => {
        if (raf) return;
        raf = window.requestAnimationFrame(() => {
          raf = 0;
          saveMenuScrollState();
        });
      },
      { passive: true }
    );
  };

  attachScrollSaver(rbTabs);
  attachScrollSaver(ribbon);

  //  RIBBON COLLAPSE TOGGLE (SAFE ADDITION)
 
  const rbToggleBtn = document.getElementById("rbToggle");

  if (rbToggleBtn) {
    rb.classList.remove("collapsed");
    document.body.classList.remove("collapsed");
    localStorage.setItem(rbCollapsedStorageKey, "0");

    rbToggleBtn.addEventListener("click", (e) => {
      e.preventDefault();
      e.stopPropagation();

      if (rb) {
        rb.classList.toggle("collapsed");
        document.body.classList.toggle("collapsed");
        localStorage.setItem(
          rbCollapsedStorageKey,
          rb.classList.contains("collapsed") ? "1" : "0"
        );
        setHeight(); // keep layout correct
      }
    });
  }

 
  //  AUTO DROP RIBBON WHEN CLICKING TABS
  const expandRibbonIfCollapsed = () => {
    if (!rb) return;

    if (rb.classList.contains("collapsed")) {
      rb.classList.remove("collapsed");
      document.body.classList.remove("collapsed");
      setHeight();
    }
  };

  // attach to existing tabs (does NOT replace your old listeners)
  tabs.forEach((btn) => {
    btn.addEventListener("click", () => {
      expandRibbonIfCollapsed();
      saveMenuScrollState();
    });
  });

  if (brand) {
    brand.addEventListener("click", () => {
      try {
        localStorage.removeItem("rb.active");
      } catch {}
    });
  }

  
  restoreMenuScrollState();
  hydrateRibbonIcons();
  setHeight();
  window.addEventListener("resize", setHeight);

  const key = detectKeyFromUrl();
  activate(key);
  markTileFromUrl();

  // Ensure previously active tile is visible in current ribbon page
  try {
    const savedPath = localStorage.getItem(rbActiveTileKey);
    if (savedPath) {
      const tiles = Array.from(document.querySelectorAll(".rb-page.is-active .rb-tile"));
      const tile = tiles.find((a) => {
        const href = a.getAttribute("href");
        if (!href || href === "#") return false;
        try {
          return new URL(href, window.location.origin).pathname === savedPath;
        } catch {
          return false;
        }
      });
      if (tile && tile.scrollIntoView) {
        tile.scrollIntoView({ block: "nearest", inline: "nearest" });
      }
    }
  } catch {}
});

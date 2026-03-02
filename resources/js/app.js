console.log("Ribbon JS loaded");

document.addEventListener("DOMContentLoaded", () => {
  const rb = document.querySelector(".rb");
  const tabs = document.querySelectorAll(".rb-tab");
  const pages = document.querySelectorAll(".rb-page");

  // -----------------------------
  // keep content from being blocked
  // -----------------------------
  const setHeight = () => {
    if (!rb) return;
    document.documentElement.style.setProperty("--rb-fixed-h", rb.offsetHeight + "px");
  };

  // -----------------------------
  // activate ribbon page
  // -----------------------------
  const activate = (key) => {
    tabs.forEach((t) => t.classList.toggle("is-active", t.dataset.ribbon === key));
    pages.forEach((p) => p.classList.toggle("is-active", p.dataset.ribbonPage === key));

    // if no tile active in this page, keep first tile active for UI
    const page = document.querySelector(`.rb-page[data-ribbon-page="${key}"]`);
    if (!page) return;

    const hasActive = page.querySelector(".rb-tile.is-active");
    if (!hasActive) {
      const first = page.querySelector(".rb-tile");
      if (first) first.classList.add("is-active");
    }
  };

  // -----------------------------
  // URL helpers
  // -----------------------------
  const path = window.location.pathname;

  const detectKeyFromUrl = () => {
    if (path.startsWith("/transaction")) return "transactions";
    if (path.startsWith("/setup")) return "setup";
    if (path.startsWith("/report")) return "reports";

    return localStorage.getItem("rb.active") || "reports";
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

    if (activeTile) activeTile.classList.add("is-active");
  };

  // -----------------------------
  // main tabs click
  // -----------------------------
  tabs.forEach((btn) => {
    btn.addEventListener("click", (e) => {
      // if a tab is accidentally an <a href="#">, prevent jump
      if (btn.tagName.toLowerCase() === "a" && btn.getAttribute("href") === "#") {
        e.preventDefault();
      }

      const key = btn.dataset.ribbon;
      localStorage.setItem("rb.active", key);
      activate(key);
    });
  });

  // -----------------------------
  // tiles click (set active tile + remember parent tab)
  // -----------------------------
  document.querySelectorAll(".rb-tile").forEach((a) => {
    a.addEventListener("click", (e) => {
      // if tile is a placeholder
      if (a.getAttribute("href") === "#") e.preventDefault();

      const page = a.closest(".rb-page");
      if (!page) return;

      localStorage.setItem("rb.active", page.dataset.ribbonPage);

      page.querySelectorAll(".rb-tile.is-active").forEach((x) => x.classList.remove("is-active"));
      a.classList.add("is-active");
    });
  });

  // -----------------------------
  // USER DROPDOWN (FIXED)
  // -----------------------------
  const userBtn = document.getElementById("rbUserBtn");
  const menu = document.getElementById("rbUserMenu");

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
      e.stopPropagation(); // ✅ prevent document click from instantly closing
      toggleMenu();
    });

    // ✅ clicking inside menu should NOT close it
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

  // -----------------------------
  // ribbon horizontal scroll with mouse wheel
  // -----------------------------
  const ribbon = document.querySelector(".rb-ribbon");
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
  
    // =============================
  // ✅ RIBBON COLLAPSE TOGGLE (SAFE ADDITION)
  // =============================
  const rbToggleBtn = document.getElementById("rbToggle");

  if (rbToggleBtn) {
    rbToggleBtn.addEventListener("click", (e) => {
      e.preventDefault();
      e.stopPropagation();

      if (rb) {
        rb.classList.toggle("collapsed");
        document.body.classList.toggle("collapsed");
        setHeight(); // keep layout correct
      }
    });
  }

  // =============================
  // ✅ AUTO DROP RIBBON WHEN CLICKING TABS
  // =============================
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
    });
  });

  // -----------------------------
  // init
  // -----------------------------
  setHeight();
  window.addEventListener("resize", setHeight);

  const key = detectKeyFromUrl();
  activate(key);
  markTileFromUrl();
});
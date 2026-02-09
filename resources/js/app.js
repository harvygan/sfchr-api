console.log("Ribbon (categorized) JS loaded");

import "bootstrap/dist/js/bootstrap.bundle";
import "bootstrap/dist/css/bootstrap.min.css";

document.addEventListener("DOMContentLoaded", () => {
  const rb = document.querySelector(".rb");
  const tabs = document.querySelectorAll(".rb-tab");
  const pages = document.querySelectorAll(".rb-page");

  // keep content from being blocked
  const setHeight = () => {
    if (!rb) return;
    document.documentElement.style.setProperty("--rb-fixed-h", rb.offsetHeight + "px");
  };

  const activate = (key) => {
    tabs.forEach((t) => t.classList.toggle("is-active", t.dataset.ribbon === key));
    pages.forEach((p) => p.classList.toggle("is-active", p.dataset.ribbonPage === key));

    // auto mark first tile active in that page (ONLY if no tile matches URL and none is active)
    const page = document.querySelector(`.rb-page[data-ribbon-page="${key}"]`);
    if (!page) return;

    if (!page.querySelector(".rb-tile.is-active")) {
      const first = page.querySelector(".rb-tile");
      if (first) first.classList.add("is-active");
    }
  };

  // --------- helpers: detect active parent & tile from URL ----------
  const path = window.location.pathname;

  const detectKeyFromUrl = () => {
    // ✅ change these prefixes if your routes are different
    if (path.startsWith("/transaction")) return "transactions";
    if (path.startsWith("/setup")) return "setup";
    if (path.startsWith("/reports")) return "reports";

    // fallback: last active tab or default
    return localStorage.getItem("rb.active") || "reports";
  };

  const markTileFromUrl = () => {
    // remove active from all tiles first
    document.querySelectorAll(".rb-tile").forEach((t) => t.classList.remove("is-active"));

    // find tile whose href pathname matches current pathname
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

  // click main tabs
  tabs.forEach((btn) =>
    btn.addEventListener("click", (e) => {
      // if it's a button or href="#", prevent jump
      if (btn.tagName.toLowerCase() === "a" && btn.getAttribute("href") === "#") e.preventDefault();

      localStorage.setItem("rb.active", btn.dataset.ribbon);
      activate(btn.dataset.ribbon);
    })
  );

  // click tiles: active within that page + remember parent
  document.querySelectorAll(".rb-tile").forEach((a) => {
    a.addEventListener("click", (e) => {
      if (a.getAttribute("href") === "#") e.preventDefault();

      const page = a.closest(".rb-page");
      if (!page) return;

      // remember parent so reload stays on the correct top tab
      localStorage.setItem("rb.active", page.dataset.ribbonPage);

      // active tile UI
      page.querySelectorAll(".rb-tile.is-active").forEach((x) => x.classList.remove("is-active"));
      a.classList.add("is-active");
    });
  });

  // profile dropdown
  const userBtn = document.getElementById("rbUserBtn");
  const menu = document.getElementById("rbUserMenu");

  if (userBtn && menu) {
    userBtn.addEventListener("click", (e) => {
      e.stopPropagation();
      menu.classList.toggle("open");
      userBtn.setAttribute("aria-expanded", menu.classList.contains("open") ? "true" : "false");
    });

    document.addEventListener("click", () => {
      menu.classList.remove("open");
      userBtn.setAttribute("aria-expanded", "false");
    });
  }

  // horizontal scroll using mouse wheel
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

  setHeight();
  window.addEventListener("resize", setHeight);

  // ✅ DEFAULT ON LOAD (NO MORE force reports)
  const key = detectKeyFromUrl();
  activate(key);
  markTileFromUrl();
});

// Small progressive enhancements: carousel, toggles, confirmations, modals, toasts.
(function () {
  const $ = (s, r = document) => r.querySelector(s);
  const $$ = (s, r = document) => [...r.querySelectorAll(s)];

  // Toast
  let toastTimer;
  window.toast = (msg) => {
    const t = $(".toast");
    if (!t) return;
    t.textContent = msg;
    t.classList.add("show");
    clearTimeout(toastTimer);
    toastTimer = setTimeout(() => t.classList.remove("show"), 2600);
  };

  // Featured carousel
  const box = $("#featured");
  if (box && $$(".slide", box).length > 1) {
    const slides = $$(".slide", box), dots = $$(".dot", box);
    let idx = 0, playing = true, timer;
    const go = (n) => {
      idx = (n + slides.length) % slides.length;
      slides.forEach((s, i) => s.classList.toggle("active", i === idx));
      dots.forEach((d, i) => d.classList.toggle("active", i === idx));
    };
    const start = () => { clearInterval(timer); if (playing) timer = setInterval(() => go(idx + 1), 6000); };
    $(".prev", box).onclick = () => { go(idx - 1); start(); };
    $(".next", box).onclick = () => { go(idx + 1); start(); };
    dots.forEach((d) => (d.onclick = () => { go(+d.dataset.i); start(); }));
    const pause = $(".pause", box);
    const pauseIcon = pause.innerHTML;
    const playIcon = '<svg class="icon" viewBox="0 0 24 24" aria-hidden="true"><path d="m7 4 13 8-13 8z"/></svg>';
    pause.onclick = () => {
      playing = !playing;
      pause.innerHTML = playing ? pauseIcon : playIcon;
      pause.setAttribute("aria-label", playing ? "Pause carousel" : "Play carousel");
      start();
    };
    if (!window.matchMedia("(prefers-reduced-motion: reduce)").matches) start();
  }

  // Copy-link buttons
  document.addEventListener("click", (e) => {
    const s = e.target.closest(".share[data-url]");
    if (!s) return;
    e.preventDefault();
    const link = new URL(s.dataset.url, location.href).href;
    navigator.clipboard?.writeText(link).then(() => toast("Link copied"), () => toast(link));
  });

  // [data-toggle="id"] shows/hides an element with class "open"
  $$("[data-toggle]").forEach((b) => b.addEventListener("click", () => {
    const el = document.getElementById(b.dataset.toggle);
    const open = el.classList.toggle("open");
    b.setAttribute("aria-expanded", open);
  }));

  // Forms with data-confirm ask before submitting
  document.addEventListener("submit", (e) => {
    const msg = e.target.dataset.confirm;
    if (msg && !confirm(msg)) e.preventDefault();
  });

  // Modals: [data-modal="id"] opens, [data-close] or backdrop closes
  const closeAll = () => $$(".modal.open").forEach((m) => m.classList.remove("open"));
  $$("[data-modal]").forEach((b) => b.addEventListener("click", () => {
    const m = document.getElementById(b.dataset.modal);
    m.classList.add("open");
    m.querySelector("input, select, textarea")?.focus();
  }));
  $$(".modal").forEach((m) => m.addEventListener("click", (e) => {
    if (e.target === m || e.target.closest("[data-close]")) m.classList.remove("open");
  }));
  document.addEventListener("keydown", (e) => { if (e.key === "Escape") closeAll(); });
  $$(".modal[data-open]").forEach((m) => m.classList.add("open"));

  // [data-refresh-select="id"]: reload that dropdown's options from the server without leaving the page
  $$("[data-refresh-select]").forEach((b) => b.addEventListener("click", async () => {
    const sel = document.getElementById(b.dataset.refreshSelect);
    if (!sel) return;
    const keep = sel.value;
    b.disabled = true;
    try {
      const html = await (await fetch(location.href, { credentials: "same-origin" })).text();
      const fresh = new DOMParser().parseFromString(html, "text/html").getElementById(sel.id);
      if (fresh) {
        sel.innerHTML = fresh.innerHTML;
        if ([...sel.options].some((o) => o.value === keep)) sel.value = keep;
        const n = [...sel.options].filter((o) => o.value !== "").length;
        toast(n ? `List updated: ${n} option${n === 1 ? "" : "s"}` : "Still empty. Add one first, then refresh.");
      }
    } catch (e) {
      toast("Couldn't refresh. Check your connection and try again.");
    } finally {
      b.disabled = false;
    }
  }));

  // Show/hide password: an eye button inside every password box.
  // Hidden = slashed eye. Pressing it blinks the eye open and shows the password; pressing again hides it.
  const eyeSvg = '<svg viewBox="0 0 24 24" aria-hidden="true">'
    + '<g class="pw-eye"><path d="M2 12s3.6-6.5 10-6.5S22 12 22 12s-3.6 6.5-10 6.5S2 12 2 12Z" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round"/>'
    + '<circle cx="12" cy="12" r="3.6" fill="none" stroke="currentColor" stroke-width="1.8"/><circle cx="12" cy="12" r="1.7" fill="currentColor"/></g>'
    + '<path class="pw-slash" d="M4 20 20 4" stroke="currentColor" stroke-width="1.9" stroke-linecap="round"/></svg>';
  $$('input[type="password"]').forEach((inp) => {
    const wrap = document.createElement("div");
    wrap.className = "pw-wrap";
    inp.parentNode.insertBefore(wrap, inp);
    wrap.appendChild(inp);
    const btn = document.createElement("button");
    btn.type = "button";
    btn.className = "pw-toggle";
    btn.setAttribute("aria-label", "Show password");
    btn.setAttribute("aria-pressed", "false");
    btn.title = "Show password";
    btn.innerHTML = eyeSvg;
    wrap.appendChild(btn);
    btn.addEventListener("click", () => {
      const show = inp.type === "password";
      inp.type = show ? "text" : "password";
      btn.setAttribute("aria-pressed", String(show));
      btn.setAttribute("aria-label", show ? "Hide password" : "Show password");
      btn.title = show ? "Hide password" : "Show password";
      if (show) { btn.classList.remove("blink"); void btn.offsetWidth; btn.classList.add("blink"); }
      inp.focus({ preventScroll: true });
      const end = inp.value.length; try { inp.setSelectionRange(end, end); } catch (e) {}
    });
  });

  // [data-confirm-button="Are you sure?"]: first click asks on the button itself, second click submits.
  // If there's no second click within 4 seconds, the button goes back to normal.
  $$("[data-confirm-button]").forEach((b) => {
    const original = b.innerHTML;
    let timer;
    const reset = () => { b.classList.remove("is-confirming"); b.innerHTML = original; b.removeAttribute("aria-live"); };
    b.addEventListener("click", (e) => {
      if (b.classList.contains("is-confirming")) { clearTimeout(timer); return; }   // second click: let it submit
      e.preventDefault();
      $$("[data-confirm-button].is-confirming").forEach((other) => other !== b && other.dispatchEvent(new Event("confirm-reset")));
      b.classList.add("is-confirming");
      b.setAttribute("aria-live", "polite");
      b.innerHTML = '<svg class="icon" viewBox="0 0 24 24" aria-hidden="true"><path d="M12 8v5M12 16.5h.01"/><circle cx="12" cy="12" r="9"/></svg> ' + b.dataset.confirmButton;
      timer = setTimeout(reset, 4000);
    });
    b.addEventListener("confirm-reset", () => { clearTimeout(timer); reset(); });
  });

  // Print buttons
  $$("[data-print]").forEach((b) => b.addEventListener("click", () => window.print()));

  // Clear a field's error as the user edits it
  document.addEventListener("input", (e) => {
    const f = e.target.closest(".field.invalid");
    if (f) { f.classList.remove("invalid"); const er = f.querySelector(".err"); if (er && !er.dataset.hint) er.textContent = ""; }
  });
})();

// Dark mode toggle and the side rail on small screens.
(function () {
  const root = document.documentElement;
  const moon = '<svg class="icon" viewBox="0 0 24 24" aria-hidden="true"><path d="M20.5 13.2A8.5 8.5 0 1 1 10.8 3.5a6.6 6.6 0 0 0 9.7 9.7z"/></svg>';
  const sun = '<svg class="icon" viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="4"/><path d="M12 2.5v2M12 19.5v2M4.6 4.6 6 6M18 18l1.4 1.4M2.5 12h2M19.5 12h2M4.6 19.4 6 18M18 6l1.4-1.4"/></svg>';
  const sync = () => {
    const dark = root.dataset.theme === "dark";
    document.querySelectorAll("[data-theme-toggle]").forEach((b) => {
      const svg = b.querySelector("svg"); if (svg) svg.outerHTML = dark ? sun : moon;
      b.setAttribute("aria-label", dark ? "Switch to light mode" : "Switch to dark mode");
    });
    document.querySelectorAll("[data-theme-label]").forEach((l) => (l.textContent = dark ? "Light mode" : "Dark mode"));
  };
  document.addEventListener("click", (e) => {
    if (!e.target.closest("[data-theme-toggle]")) return;
    root.dataset.theme = root.dataset.theme === "dark" ? "light" : "dark";
    localStorage.setItem("sis-theme", root.dataset.theme);
    sync();
  });
  sync();

  const app = document.getElementById("app"), scrim = document.querySelector("[data-rail-close]");
  const openRail = (v) => { if (!app) return; app.classList.toggle("rail-open", v); if (scrim) scrim.hidden = !v; };
  document.addEventListener("click", (e) => {
    if (e.target.closest("[data-rail-open]")) openRail(true);
    else if (e.target.closest("[data-rail-close]")) openRail(false);
  });
  document.addEventListener("keydown", (e) => { if (e.key === "Escape") openRail(false); });
})();

// Design picker, entrance reveal, stat count-up, wave parallax.
(function () {
  const root = document.documentElement;
  const names = { 1: "Ledger", 2: "Poster", 3: "Aurora", 4: "Folio" };
  const reduce = matchMedia("(prefers-reduced-motion: reduce)").matches;

  // ---- Design picker ----
  const dock = document.querySelector("[data-design-dock]");
  const syncDesign = () => {
    const d = root.dataset.design || "1";
    document.querySelectorAll("[data-design-name]").forEach((n) => (n.textContent = `${d} · ${names[d]}`));
    document.querySelectorAll("[data-design-pick]").forEach((b) => b.setAttribute("aria-checked", String(b.dataset.designPick === d)));
  };
  if (dock) {
    const panel = dock.querySelector(".dd-panel"), toggle = dock.querySelector("[data-dd-toggle]");
    const open = (v) => { panel.hidden = !v; toggle.setAttribute("aria-expanded", String(v)); if (v) (panel.querySelector('[aria-checked="true"]') || panel.querySelector("button")).focus(); };
    toggle.addEventListener("click", () => open(panel.hidden));
    panel.addEventListener("click", (e) => {
      const b = e.target.closest("[data-design-pick]"); if (!b) return;
      root.dataset.design = b.dataset.designPick; localStorage.setItem("sis-design", root.dataset.design);
      syncDesign(); replay();
      if (window.toast) toast(`Design ${b.dataset.designPick}: ${names[b.dataset.designPick]}`);
    });
    panel.addEventListener("keydown", (e) => {
      const btns = [...panel.querySelectorAll("[data-design-pick]")]; const i = btns.indexOf(document.activeElement);
      if (e.key === "ArrowDown" || e.key === "ArrowRight") { e.preventDefault(); btns[(i + 1) % btns.length].focus(); }
      if (e.key === "ArrowUp" || e.key === "ArrowLeft") { e.preventDefault(); btns[(i + btns.length - 1) % btns.length].focus(); }
      if (e.key === "Escape") { open(false); toggle.focus(); }
    });
    document.addEventListener("click", (e) => { if (!panel.hidden && !e.target.closest("[data-design-dock]")) open(false); });
    syncDesign();
  }

  // ---- Entrance reveal (content stays visible without JS or with reduced motion) ----
  const targets = () => [...document.querySelectorAll("#main .dash-hero, #main .stat, #main .panel, #main .lp-steps li, #main .lp-feature, #main .lp-program, .auth-shell")];
  let io;
  function replay() {
    if (reduce) return;
    root.classList.add("motion");
    if (io) io.disconnect();
    io = new IntersectionObserver((entries) => entries.forEach((en) => { if (en.isIntersecting) { en.target.classList.add("rv-in"); io.unobserve(en.target); countUp(en.target); } }), { threshold: 0.08 });
    targets().forEach((el, i) => { el.classList.remove("rv-in"); el.style.setProperty("--rv-i", Math.min(i, 8)); void el.offsetWidth; io.observe(el); });
  }

  // ---- Count up the big numbers in stat cards ----
  function countUp(el) {
    if (!el.classList.contains("stat") && !el.matches(".lp-stats > div")) return;
    const b = el.querySelector("b"); if (!b || b.dataset.done) return;
    const m = b.textContent.trim().match(/^(\d+(?:\.\d+)?)(.*)$/); if (!m) return;
    b.dataset.done = "1";
    const end = parseFloat(m[1]), suffix = m[2], dec = (m[1].split(".")[1] || "").length, t0 = performance.now(), dur = 900;
    const step = (t) => { const p = Math.min(1, (t - t0) / dur), e = 1 - Math.pow(1 - p, 3); b.textContent = (end * e).toFixed(dec) + suffix; if (p < 1) requestAnimationFrame(step); };
    requestAnimationFrame(step);
  }
  replay();
  if (!reduce) document.querySelectorAll(".lp-stats > div").forEach((d) => { const ob = new IntersectionObserver((es) => es.forEach((en) => { if (en.isIntersecting) { countUp(en.target); ob.disconnect(); } })); ob.observe(d); });

  // ---- Waves follow the pointer a little ----
  const waves = document.querySelectorAll(".waves svg");
  if (waves.length && !reduce && matchMedia("(pointer: fine)").matches) {
    addEventListener("pointermove", (e) => {
      const x = e.clientX / innerWidth - 0.5, y = e.clientY / innerHeight - 0.5;
      waves.forEach((w) => w.style.setProperty("--px", x.toFixed(3)) || w.style.setProperty("--py", y.toFixed(3)));
    }, { passive: true });
  }
})();

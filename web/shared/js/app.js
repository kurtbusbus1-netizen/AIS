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

  // Print buttons
  $$("[data-print]").forEach((b) => b.addEventListener("click", () => window.print()));

  // Clear a field's error as the user edits it
  document.addEventListener("input", (e) => {
    const f = e.target.closest(".field.invalid");
    if (f) { f.classList.remove("invalid"); const er = f.querySelector(".err"); if (er && !er.dataset.hint) er.textContent = ""; }
  });
})();

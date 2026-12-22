// Small helpers. Every page works without this file; nothing here fetches data except [data-refresh].
const on = (type, sel, fn) => document.addEventListener(type, (e) => { const el = e.target.closest?.(sel); if (el) fn(el, e); });

// Copy buttons: <button data-copy="#id"> copies the text of #id, <button data-copy-text="..."> copies the value.
on("click", "[data-copy],[data-copy-text]", async (b) => {
  const text = b.dataset.copyText ?? document.querySelector(b.dataset.copy).innerText;
  try { await navigator.clipboard.writeText(text); } catch {
    const t = document.createElement("textarea"); t.value = text; document.body.append(t); t.select(); document.execCommand("copy"); t.remove();
  }
  const old = b.dataset.label ??= b.innerHTML;
  b.textContent = b.dataset.done || "Copied";
  setTimeout(() => { b.innerHTML = old; }, 1600);
});

// Confirm dialogs: <form data-confirm="Question"> with optional data-word="DELETE" and data-note="Reason label".
const ask = (form) => new Promise((done) => {
  const d = document.createElement("dialog"), f = document.createElement("form"), { word, note } = form.dataset;
  f.method = "dialog"; f.className = "stack";
  const p = document.createElement("p"); p.textContent = form.dataset.confirm; f.append(p);
  let input;
  if (word || note) {
    const l = document.createElement("label"); l.className = "stack-s"; l.textContent = note || form.dataset.wordLabel || word;
    input = document.createElement("input"); input.autocomplete = "off"; l.append(input); f.append(l);
    if (word) { input.required = true; input.pattern = `\\s*${word}\\s*`; }
  }
  const row = document.createElement("div"); row.className = "row";
  const yes = document.createElement("button"), no = document.createElement("button");
  yes.className = "btn" + (word ? " btn-danger" : ""); yes.value = "yes"; yes.textContent = form.dataset.yes || "OK";
  no.className = "btn btn-quiet"; no.value = "no"; no.type = "button"; no.textContent = document.body.dataset.cancel;
  no.onclick = () => d.close("no"); row.append(yes, no); f.append(row); d.append(f); document.body.append(d);
  d.onclose = () => {
    const ok = d.returnValue === "yes";
    if (ok && input) { const h = document.createElement("input"); h.type = "hidden"; h.name = word ? "confirm_word" : "note"; h.value = input.value.trim(); form.append(h); }
    d.remove(); done(ok);
  };
  d.showModal(); (input || yes).focus();
});
document.addEventListener("submit", async (e) => {
  const form = e.target;
  if (form.dataset.confirm && !form.dataset.sure) {
    e.preventDefault(); const by = e.submitter;
    if (await ask(form)) { form.dataset.sure = 1; form.requestSubmit(by); delete form.dataset.sure; }
    return;
  }
  if (form.method === "post") setTimeout(() => form.querySelectorAll("button:not([type=button])").forEach((b) => b.setAttribute("aria-busy", "true")));
});
addEventListener("pageshow", () => document.querySelectorAll("[aria-busy]").forEach((b) => b.removeAttribute("aria-busy")));

on("change", "[data-submit]", (el) => el.form.requestSubmit());
on("click", "[data-show-password]", (b) => {
  const i = b.parentElement.querySelector("input"), show = i.type === "password";
  i.type = show ? "text" : "password"; b.setAttribute("aria-pressed", show);
});
on("click", "[data-fullscreen]", (b) => { const f = document.querySelector(b.dataset.fullscreen); (f.requestFullscreen || f.webkitRequestFullscreen)?.call(f); });
// Show the field group that belongs to the chosen option: <select data-switch="kind"> and <div data-when="kind:file deck">
const sw = (s) => document.querySelectorAll(`[data-when^="${s.dataset.switch}:"]`).forEach((el) => {
  const hit = el.dataset.when.split(":")[1].split(" ").includes(s.value); el.hidden = !hit;
  el.querySelectorAll("input,select,textarea").forEach((i) => { i.disabled = !hit; });
});
document.querySelectorAll("[data-switch]").forEach(sw); on("change", "[data-switch]", sw);

// "in 12 min": <span data-until="unix seconds">; reloads the page when the time comes, so Join appears.
// Pages were opened at different moments and look every 15 s, so a whole class does not reload in the same second.
const tick = () => document.querySelectorAll("[data-until],[data-reload]").forEach((el) => {
  const at = el.dataset.until || el.dataset.reload, s = at - Date.now() / 1000, m = Math.ceil(s / 60), L = document.body.dataset;
  if (s <= 0) { if (s > -90 && !sessionStorage.getItem("r" + at)) { sessionStorage.setItem("r" + at, 1); location.reload(); } return; }
  if (m < 600 && el.dataset.until) el.textContent = m < 60 ? L.inMin.replace("{n}", m) : L.inHour.replace("{h}", Math.floor(m / 60)).replace("{m}", m % 60);
});
if (document.querySelector("[data-until],[data-reload]")) { tick(); setInterval(tick, 15000); }

// Live parts: <section id="x" data-refresh="30"> is fetched again from the same page every 30 s while visible.
document.querySelectorAll("[data-refresh][id]").forEach((el) => {
  const again = async () => {
    if (!document.hidden) try {
      const r = await fetch(location.href, { headers: { "X-Refresh": el.id } });
      if (r.ok && !r.redirected) { const n = new DOMParser().parseFromString(await r.text(), "text/html").getElementById(el.id); if (n) el.replaceChildren(...n.childNodes); }
    } catch { /* offline: try again next time */ }
    setTimeout(again, el.dataset.refresh * 1000);
  };
  setTimeout(again, el.dataset.refresh * 1000);
});

// Phones: the open tab is in view even when it is the last one.
document.querySelectorAll(".tabs [aria-current]").forEach((a) => { a.parentElement.scrollLeft = a.offsetLeft - 60; });

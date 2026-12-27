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

// Confirm dialogs: data-confirm="Question" on a form or on its button. Optional: data-title, data-yes, data-note="Reason label",
// data-word="DELETE" (must be typed) and data-pick='{"3":"MATH-10"}' (which course; asked only when there are several).
// data-many: tick any number of the picks, sent as courses[]. data-have='[["MATH-10","Revoked"]]' with data-have-label: what is there already.
const make = (tag, props = {}, ...kids) => { const el = Object.assign(document.createElement(tag), props); el.append(...kids); return el; };
const ask = (o) => new Promise((done) => {
  const f = make("form", { method: "dialog", className: "stack" }), picks = Object.entries(JSON.parse(o.pick || "{}"));
  const d = make("dialog", {}, f), h = make("h2", { id: "ask-title", textContent: o.title || o.yes });
  d.setAttribute("aria-labelledby", h.id);
  f.append(make("div", { className: "stack-s" }, h, make("p", { textContent: o.confirm })));
  if (o.haveLabel) f.append(make("div", { className: "row" }, make("span", { className: "small muted", textContent: o.haveLabel }), ...JSON.parse(o.have || "[]").map(([name, state]) =>
    make("span", { className: "tag " + (state ? "tag-warn" : "tag-good"), textContent: state ? `${name}, ${state}` : name }))));
  if (picks.length === 1 && !o.many) f.append(make("p", {}, make("span", { className: "tag", textContent: picks[0][1] })));
  if (picks.length > 1 || o.many) f.append(make("div", { className: "picks" }, ...picks.map(([value, name]) =>
    make("label", { className: "check" }, make("input", o.many ? { type: "checkbox", value, checked: picks.length === 1 } : { type: "radio", name: "course", value, required: true }), make("span", { textContent: name })))));
  let input;
  if (o.word || o.note) {
    input = make("input", { autocomplete: "off", maxLength: 200 });
    if (o.word) Object.assign(input, { required: true, pattern: `\\s*${o.word}\\s*`, title: o.wordLabel || o.word });
    f.append(make("label", { className: "stack-s" }, make("b", { textContent: o.note || o.wordLabel || o.word }), input));
  }
  const no = make("button", { type: "button", className: "btn btn-quiet", textContent: document.body.dataset.cancel, onclick: () => d.close("no") });
  const yes = make("button", { className: "btn" + (o.word ? " btn-danger" : ""), value: "yes", textContent: o.yes || "OK" });
  f.append(make("div", { className: "row ask-end" }, no, yes));
  if (o.many) (f.onchange = () => { yes.disabled = !f.querySelector(":checked"); })();
  d.onmousedown = (e) => { if (e.target === d) d.close("no"); };
  d.onclose = () => {
    const add = {};
    if (o.many) add["courses[]"] = [...f.querySelectorAll(":checked")].map((x) => x.value);
    else if (picks.length) add.course = picks.length > 1 ? f.querySelector(":checked")?.value : picks[0][0];
    if (input) add[o.word ? "confirm_word" : "note"] = input.value.trim();
    d.remove(); done(d.returnValue === "yes" && add);
  };
  document.body.append(d); d.showModal(); (f.querySelector("[type=radio],[type=checkbox]") || input || yes).focus();
});
document.addEventListener("submit", async (e) => {
  const form = e.target, by = e.submitter, o = { ...form.dataset, ...by?.dataset };
  if (o.confirm && !o.sure) {
    e.preventDefault();
    const add = await ask(o);
    if (!add) return;
    const extra = Object.entries(add).flatMap(([name, v]) => [v].flat().map((value) => make("input", { type: "hidden", name, value })));
    form.append(...extra); form.dataset.sure = 1; form.requestSubmit(by);
    delete form.dataset.sure; extra.forEach((x) => x.remove());
    return;
  }
  if (form.method === "post") setTimeout(() => [by, ...form.querySelectorAll("button:not([type=button])")].forEach((b) => b?.setAttribute("aria-busy", "true")));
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
// Opened <details> stay open. It stops when the new copy has no data-refresh any more (the work is done).
document.querySelectorAll("[data-refresh][id]").forEach((el) => {
  const again = async () => {
    if (!document.hidden && !document.querySelector("dialog[open]")) try {
      const r = await fetch(location.href, { headers: { "X-Refresh": el.id } });
      if (r.ok && !r.redirected) { const n = new DOMParser().parseFromString(await r.text(), "text/html").getElementById(el.id); if (n) {
        const was = [...el.querySelectorAll("details")].map((d) => d.open);
        n.querySelectorAll("details").forEach((d, i) => { d.open = was[i] ?? d.open; });
        el.replaceChildren(...n.childNodes);
        if (!n.dataset.refresh) return;
      } }
    } catch { /* offline: try again next time */ }
    setTimeout(again, el.dataset.refresh * 1000);
  };
  setTimeout(again, el.dataset.refresh * 1000);
});

// [data-cover]: a loading sign over the frame beside it. A frame of another site only tells when its page is there, not when its video
// plays, so the sign stays a little longer: more on a slow connection. Without JavaScript there is no sign.
document.querySelectorAll("[data-cover]").forEach((el) => {
  const end = () => el.remove();
  el.hidden = false; setTimeout(end, 30000);
  el.parentElement.querySelector("iframe").addEventListener("load", () => setTimeout(end, Math.min(8000, Math.max(2500, performance.now() * 0.6))), { once: true });
});

// A link to one announcement opens its text.
document.getElementById(location.hash.slice(1))?.querySelector("details")?.setAttribute("open", "");

// Phones: the open tab is in view even when it is the last one.
document.querySelectorAll(".tabs [aria-current]").forEach((a) => { a.parentElement.scrollLeft = a.offsetLeft - 60; });

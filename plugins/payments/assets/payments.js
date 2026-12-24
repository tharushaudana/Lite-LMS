// Ticking students: each row is a normal form. Here it is sent without leaving the page, and the server's new row takes its place.
const list = document.querySelector(".pay"), find = document.querySelector("[data-pay-find]"), show = document.querySelector("[data-pay-show]");
if (list) {
  const none = document.querySelector("[data-pay-none]");
  const filter = () => {
    const words = find.value.toLowerCase().split(/\s+/).filter(Boolean); let n = 0;
    for (const li of list.children) { li.hidden = (show.value && li.dataset.paid !== show.value) || !words.every((w) => li.dataset.find.includes(w)); n += !li.hidden; }
    none.hidden = n > 0;
  };
  find.addEventListener("input", filter); show.addEventListener("change", filter); filter();
  find.addEventListener("focus", () => find.select()); // the next name replaces the last one
  document.addEventListener("submit", async (e) => {
    const form = e.target, by = e.submitter;
    if (e.defaultPrevented || !form.matches("[data-pay]")) return; // prevented = the question "not paid?" is open
    e.preventDefault();
    if ("busy" in form.dataset) return;
    const li = form.closest("li"), body = new FormData(form), had = by && document.activeElement === by;
    if (by?.name) body.set(by.name, by.value); else body.delete("paid");
    form.dataset.busy = ""; li.querySelector(".note")?.remove();
    try {
      const r = await fetch(form.action, { method: "POST", body, headers: { Accept: "application/json" } }), j = await r.json().catch(() => ({}));
      if (!r.ok || !j.row) throw new Error(j.error || list.dataset.fail);
      const t = document.createElement("template"); t.innerHTML = j.row;
      const row = t.content.querySelector("li"); li.replaceWith(row);
      if (had) row.querySelector(".pay-tick").focus({ preventScroll: true });
      document.querySelector("[data-pay-count]").textContent = list.querySelectorAll('[data-paid="1"]').length;
    } catch (x) {
      delete form.dataset.busy; form.reset(); setTimeout(() => form.querySelectorAll("[aria-busy]").forEach((b) => b.removeAttribute("aria-busy")));
      const p = document.createElement("p"); p.className = "note note-bad"; p.setAttribute("role", "alert");
      p.textContent = x instanceof TypeError ? list.dataset.fail : x.message; li.append(p);
    }
  });
}

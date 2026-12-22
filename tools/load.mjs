// Small load test: signed-in people opening pages, with a pause between pages like real people.
// node tools/load.mjs --base https://learn.example.com --cookies cookies.txt --users 30 --seconds 30 --pause 1000 / /courses/1
// cookies.txt: one "name=value" per line. Test your own site only, keep it short: hosts block addresses that send too much.
import fs from "node:fs";
const a = process.argv.slice(2), o = { base: "", cookies: "", users: "20", seconds: "30", pause: "1000", agent: "Mozilla/5.0 (lite-lms load test)" }, paths = [];
for (let i = 0; i < a.length; i++) a[i].startsWith("--") ? o[a[i].slice(2)] = a[++i] : paths.push(a[i]);
const jar = o.cookies ? fs.readFileSync(o.cookies, "utf8").split(/\r?\n/).filter(Boolean) : [""];
const end = Date.now() + o.seconds * 1000, times = [], app = [], codes = {}, nap = (ms) => new Promise((r) => setTimeout(r, ms));
await Promise.all(Array.from({ length: +o.users }, async (_, n) => {
  await nap(Math.random() * o.pause);
  for (let i = n; Date.now() < end; i++) {
    const t = performance.now();
    try {
      const r = await fetch(o.base + paths[i % paths.length], { headers: { cookie: jar[n % jar.length], "user-agent": o.agent }, redirect: "manual" });
      await r.arrayBuffer();
      codes[r.status] = (codes[r.status] || 0) + 1;
      const m = /app;dur=([\d.]+)/.exec(r.headers.get("server-timing") || ""); if (m) app.push(+m[1]);
      if (r.status === 429 || r.status === 403) return;
    } catch (e) { codes.error = (codes.error || 0) + 1; }
    times.push(performance.now() - t);
    await nap(o.pause * (0.5 + Math.random()));
  }
}));
const p = (l, q) => l.length ? l.sort((x, y) => x - y)[Math.min(l.length - 1, Math.floor(l.length * q))].toFixed(0) : "-";
console.log(`${times.length} pages, ${(times.length / o.seconds).toFixed(1)} per second, answers ${JSON.stringify(codes)}\nwhole trip ms: middle ${p(times, .5)}, 95% ${p(times, .95)}, slowest ${p(times, 1)}\nserver ms: middle ${p(app, .5)}, 95% ${p(app, .95)}, slowest ${p(app, 1)}`);

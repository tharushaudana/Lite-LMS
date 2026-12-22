// Screenshots with headless Edge or Chrome (DevTools protocol, no packages). On Windows run it from PowerShell.
// node tools/shoot.mjs --base http://127.0.0.1:8090 --cookie "name=value" --out .tmp --sizes 1280x900,390x844 [--full] [--scheme light] [--do "js to run first, e.g. a click"] name=/path ...
// Prints per page: status, transfer size, requests, first paint, console errors.
import { spawn } from "node:child_process";
import fs from "node:fs";
import os from "node:os";
import path from "node:path";
const a = process.argv.slice(2), opt = { base: "", cookie: "", out: ".tmp", sizes: "1280x900,390x844", scheme: "", wait: "350", do: "" }, pages = [];
let full = false;
for (let i = 0; i < a.length; i++) a[i] === "--full" ? full = true : a[i].startsWith("--") ? opt[a[i].slice(2)] = a[++i] : pages.push(a[i]);
const exe = [process.env.BROWSER_EXE, "C:/Program Files (x86)/Microsoft/Edge/Application/msedge.exe", "C:/Program Files/Google/Chrome/Application/chrome.exe",
  "/usr/bin/google-chrome", "/usr/bin/chromium", "/Applications/Google Chrome.app/Contents/MacOS/Google Chrome"].find((p) => p && fs.existsSync(p));
const prof = fs.mkdtempSync(path.join(os.tmpdir(), "lite-shot-")), port = 9400 + Math.floor(Math.random() * 400);
const br = spawn(exe, ["--headless=new", "--disable-gpu", "--hide-scrollbars", "--no-first-run", `--remote-debugging-port=${port}`, `--user-data-dir=${prof}`, "about:blank"], { stdio: "ignore" });
const sleep = (ms) => new Promise((r) => setTimeout(r, ms));
let t; for (let i = 0; i < 100 && !t; i++) { try { t = (await (await fetch(`http://127.0.0.1:${port}/json/list`)).json()).find((x) => x.type === "page"); } catch { } if (!t) await sleep(150); }
const ws = new WebSocket(t.webSocketDebuggerUrl); await new Promise((r) => ws.addEventListener("open", r, { once: true }));
let id = 0; const waits = new Map(); let ev = [];
ws.addEventListener("message", (m) => { const x = JSON.parse(m.data); if (x.id) { waits.get(x.id)?.(x); waits.delete(x.id); } else ev.push(x); });
const send = (method, params = {}) => new Promise((r) => { waits.set(++id, r); ws.send(JSON.stringify({ id, method, params })); });
for (const d of ["Page", "Network", "Runtime", "Log"]) await send(d + ".enable");
fs.mkdirSync(opt.out, { recursive: true });
if (opt.cookie) { const i = opt.cookie.indexOf("="), https = opt.base.startsWith("https"); await send("Network.setCookie", { name: opt.cookie.slice(0, i), value: opt.cookie.slice(i + 1), url: new URL("/", opt.base).href, path: "/", secure: https, httpOnly: true }); }
if (opt.scheme) await send("Emulation.setEmulatedMedia", { features: [{ name: "prefers-color-scheme", value: opt.scheme }] });
for (const size of opt.sizes.split(",")) {
  const [w, h] = size.split("x").map(Number);
  await send("Emulation.setDeviceMetricsOverride", { width: w, height: h, deviceScaleFactor: 1, mobile: w < 700 });
  for (const p of pages) {
    const name = p.slice(0, p.indexOf("=")), url = opt.base + p.slice(p.indexOf("=") + 1);
    ev = []; await send("Page.navigate", { url });
    for (let i = 0; i < 100 && !ev.some((e) => e.method === "Page.loadEventFired"); i++) await sleep(50);
    await sleep(+opt.wait);
    if (opt.do) { const r = (await send("Runtime.evaluate", { expression: opt.do, returnByValue: true, userGesture: true, awaitPromise: true })).result; if (r?.result?.value !== undefined) console.log(name, r.result.value); await sleep(+opt.wait); }
    const doc = ev.find((e) => e.method === "Network.responseReceived" && e.params.type === "Document")?.params.response;
    const kb = ev.filter((e) => e.method === "Network.loadingFinished").reduce((n, e) => n + e.params.encodedDataLength, 0) / 1024;
    const js = (await send("Runtime.evaluate", { returnByValue: true, expression: `(()=>{const f=performance.getEntriesByName("first-contentful-paint")[0];return {fcp:f?Math.round(f.startTime):null,over:document.documentElement.scrollWidth-innerWidth}})()` })).result.result.value;
    const errs = ev.filter((e) => (e.method === "Runtime.exceptionThrown") || (e.method === "Log.entryAdded" && e.params.entry.level === "error")).map((e) => e.params.entry ? `${e.params.entry.text} ${e.params.entry.url || ""}` : e.params.exceptionDetails.exception?.description || e.params.exceptionDetails.text);
    let clip = {}; if (full) { const m = (await send("Page.getLayoutMetrics")).result.cssContentSize; clip = { captureBeyondViewport: true, clip: { x: 0, y: 0, width: w, height: Math.min(m.height, 6000), scale: 1 } }; }
    const s = await send("Page.captureScreenshot", { format: "png", ...clip });
    fs.writeFileSync(path.join(opt.out, `${name}-${w}.png`), Buffer.from(s.result.data, "base64"));
    console.log(`${name} ${size}: HTTP ${doc?.status}, ${ev.filter((e) => e.method === "Network.responseReceived").length} requests, ${kb.toFixed(0)} KB, first paint ${js.fcp} ms${js.over > 0 ? `, OVERFLOWS by ${js.over}px` : ""}${errs.length ? "\n   " + errs.slice(0, 5).join("\n   ") : ""}`);
  }
}
ws.close(); br.kill(); await sleep(300); try { fs.rmSync(prof, { recursive: true, force: true }); } catch { }

import { beforeAll, describe, expect, it } from "vitest";
import { BASE_URL, BONBON_ACCEPT, frontMatter, get, latestPostUrl } from "./helpers.js";

/** @type {string} */
let postUrl;

beforeAll(async () => {
  postUrl = await latestPostUrl();
});

describe("Einzelpost", () => {
  it("liefert Markdown bei Accept: text/markdown (bonBon-Header)", async () => {
    const { res, body } = await get(postUrl, { Accept: BONBON_ACCEPT });
    expect(res.status).toBe(200);
    expect(res.headers.get("content-type")).toMatch(/^text\/markdown/);
    const fm = frontMatter(body);
    expect(fm.title).toBeTruthy();
    expect(fm.link).toBe(postUrl);
    expect(fm.pubDate).toMatch(/^\d{4}-\d{2}-\d{2}T/);
  });

  it("kürzt description auf 200 Zeichen", async () => {
    const { body } = await get(postUrl, { Accept: "text/markdown" });
    const { description = "" } = frontMatter(body);
    expect([...description].length).toBeLessThanOrEqual(201);
  });

  it(".md-Suffix und ?format=markdown liefern denselben Inhalt", async () => {
    const viaAccept = await get(postUrl, { Accept: "text/markdown" });
    const viaSuffix = await get(`${postUrl.replace(/\/$/, "")}.md`);
    const viaQuery = await get(`${postUrl}?format=markdown`);
    for (const r of [viaSuffix, viaQuery]) {
      expect(r.res.headers.get("content-type")).toMatch(/^text\/markdown/);
      expect(r.body).toBe(viaAccept.body);
    }
  });

  it("sendet ETag, Vary und Cache-Control; If-None-Match ergibt 304", async () => {
    const first = await get(postUrl, { Accept: "text/markdown" });
    const etag = first.res.headers.get("etag");
    expect(etag).toMatch(/^(W\/)?"[0-9a-f]{32}(-\w+)?"$/);
    expect(first.res.headers.get("vary")).toMatch(/Accept/i);
    expect(first.res.headers.get("cache-control")).toContain("no-cache");
    const second = await get(postUrl, { Accept: "text/markdown", "If-None-Match": etag });
    expect(second.res.status).toBe(304);
  });

  it("liefert ohne Markdown-Anfrage weiter HTML mit rel=alternate", async () => {
    const { res, body } = await get(postUrl, { Accept: "text/html" });
    expect(res.headers.get("content-type")).toMatch(/^text\/html/);
    expect(body).toMatch(/<link rel="alternate" type="text\/markdown"/);
  });
});

describe("Listen und llms.txt", () => {
  it("Startseite wird als Markdown mit Front Matter geliefert", async () => {
    const { res, body } = await get(`${BASE_URL}/`, { Accept: BONBON_ACCEPT });
    expect(res.headers.get("content-type")).toMatch(/^text\/markdown/);
    expect(frontMatter(body).title).toBeTruthy();
  });

  it("Suche liefert eine Markdown-Liste mit Links und Datum", async () => {
    const { res, body } = await get(`${BASE_URL}/?s=e`, { Accept: BONBON_ACCEPT });
    expect(res.headers.get("content-type")).toMatch(/^text\/markdown/);
    expect(body).toMatch(/^# .+/m);
  });

  it("/llms.txt listet Posts", async () => {
    const { res, body } = await get(`${BASE_URL}/llms.txt`);
    expect(res.status).toBe(200);
    expect(body).toContain("## Posts");
    expect(body).toMatch(/^- \[.+\]\(https?:\/\/.+\)$/m);
  });

  it("unbekannte URL bleibt 404 und liefert kein Markdown", async () => {
    const { res } = await get(`${BASE_URL}/gibt-es-nicht-wpmd/`, { Accept: "text/markdown" });
    expect(res.status).toBe(404);
    expect(res.headers.get("content-type")).not.toMatch(/^text\/markdown/);
  });
});

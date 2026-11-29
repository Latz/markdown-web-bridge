/** WordPress-Basis-URL der Testsite (Env WP_BASE_URL überschreibt). */
export const BASE_URL = (process.env.WP_BASE_URL ?? "http://localhost/wp").replace(/\/$/, "");

/** Accept-Header, den bonBon sendet. */
export const BONBON_ACCEPT = "text/markdown, text/x-opml";

/**
 * Holt eine URL mit optionalem Accept-Header.
 * @param {string} url
 * @param {Record<string, string>} [headers]
 * @returns {Promise<{res: Response, body: string}>}
 */
export async function get(url, headers = {}) {
  const res = await fetch(url, { headers });
  return { res, body: await res.text() };
}

/**
 * Liest den YAML-Front-Matter-Block (nur `key: "value"`-Zeilen, wie vom Plugin erzeugt).
 * @param {string} md
 * @returns {Record<string, unknown>}
 */
export function frontMatter(md) {
  const block = /^---\n([\s\S]*?)\n---\n/.exec(md)?.[1] ?? "";
  return Object.fromEntries(
    block.split("\n").map((line) => {
      const i = line.indexOf(": ");
      return [line.slice(0, i), JSON.parse(line.slice(i + 2))];
    }),
  );
}

/**
 * Ermittelt die URL des neuesten veröffentlichten Posts über die REST-API.
 * @returns {Promise<string>}
 */
export async function latestPostUrl() {
  const { body } = await get(`${BASE_URL}/?rest_route=/wp/v2/posts&per_page=1&_fields=link`);
  return JSON.parse(body)[0].link;
}

import { execFileSync } from "node:child_process";
import { describe, expect, it } from "vitest";

/** Pfad zur WordPress-Installation, in der Plugin Check aktiv ist (Env WP_PATH überschreibt). */
const WP_PATH = process.env.WP_PATH ?? "/home/latz/www/wp";
const PLUGIN = process.env.WP_PLUGIN ?? "markdown-web-bridge";

describe("Plugin Check (PCP)", () => {
  it("meldet keine Fehler oder Warnungen", () => {
    let out;
    try {
      out = execFileSync(
        "wp",
        [
          "plugin",
          "check",
          PLUGIN,
          `--path=${WP_PATH}`,
          // tests/ ist Dev-only und gehört nicht ins Release-Zip.
          "--exclude-directories=tests",
          "--format=json",
        ],
        { encoding: "utf8", stdio: ["ignore", "pipe", "pipe"] },
      );
    } catch (err) {
      out = `${err.stdout ?? ""}${err.stderr ?? ""}`;
    }
    // PHP-Deprecation-Meldungen anderer Plugins ausblenden; JSON-Zeilen sind Funde.
    const findings = out
      .split("\n")
      .filter((l) => l.trim().startsWith("[") || l.trim().startsWith("{"))
      .join("\n");
    expect(findings, findings).toBe("");
    expect(out).toMatch(/Success|keine Fehler/i);
  });
});

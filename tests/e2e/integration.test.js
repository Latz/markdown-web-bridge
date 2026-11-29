import { execFileSync } from "node:child_process";
import { describe, expect, it } from "vitest";

/** Wurzelordner des Plugins (zwei Ebenen über tests/e2e). */
const PLUGIN_DIR = new URL("../..", import.meta.url).pathname.replace(/\/$/, "");
const WP_PATH = process.env.WP_PATH ?? "/home/latz/www/wp";
const WP_BIN = process.env.WP_BIN ?? "/usr/local/bin/wp";
/** Mindestabdeckung der PHP-Integrationstests in Prozent. */
const MIN_COVERAGE = Number(process.env.WPMD_MIN_COVERAGE ?? 95);

/**
 * Führt tests/integration.php mit WP-CLI und pcov aus.
 * @returns {string} Stdout (bei Fehlern inkl. Stdout des fehlgeschlagenen Prozesses)
 */
function runIntegration() {
  try {
    return execFileSync(
      "php",
      [
        "-d",
        "output_buffering=65536",
        "-d",
        `auto_prepend_file=${PLUGIN_DIR}/tests/pcov-start.php`,
        "-d",
        "pcov.enabled=1",
        "-d",
        `pcov.directory=${PLUGIN_DIR}`,
        WP_BIN,
        "eval-file",
        `${PLUGIN_DIR}/tests/integration.php`,
        `--path=${WP_PATH}`,
      ],
      { encoding: "utf8", stdio: ["ignore", "pipe", "pipe"] },
    );
  } catch (err) {
    return `${err.stdout ?? ""}${err.stderr ?? ""}`;
  }
}

describe("PHP-Integrationstests (WordPress geladen, pcov)", () => {
  it(`bestehen und erreichen mindestens ${MIN_COVERAGE} % Zeilenabdeckung`, () => {
    const out = runIntegration();
    expect(out, out).toMatch(/^OK \(\d+ Prüfungen\)$/m);
    const pct = Number(/Abdeckung gesamt: ([\d.]+) %/.exec(out)?.[1]);
    expect(pct, out).toBeGreaterThanOrEqual(MIN_COVERAGE);
  });
});

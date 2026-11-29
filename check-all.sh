#!/usr/bin/env bash
# Runs all checks (self-test, PHPCS, PHPStan, Plugin Check, SonarCloud incl. PHPUnit coverage; --mutation adds Infection),
# writes one Markdown report per check to reports/ and prints a summary.
# Usage: ./check-all.sh [--mutation]
set -uo pipefail
cd "$(dirname "$0")"
export PATH="$HOME/.config/composer/vendor/bin:$PATH"

logdir=$(mktemp -d)
reports=reports
mkdir -p "$reports"
names=() results=() times=() details=()

# strip_ansi: removes colour codes from stdin.
strip_ansi() { sed 's/\x1b\[[0-9;]*m//g'; }

# report_header <file> <title> <status>
report_header() { printf '# %s\n\nStatus: **%s** · %s\n\n' "$2" "$3" "$(date '+%F %T')" > "$1"; }

# report_log <file> <log>: appends the cleaned log as a code block (for checks without structured output).
report_log() { { echo '```'; strip_ansi < "$2" | tail -n 80; echo '```'; } >> "$1"; }

# run <name> <slug> <detail-regex> <command...>: runs the command, logs output, records status/time/detail, writes reports/<slug>.md.
run() {
  local name=$1 slug=$2 re=$3; shift 3
  local log="$logdir/$slug.log" md="$reports/$slug.md" start=$SECONDS rc status
  echo "▶ $name"
  "$@" >"$log" 2>&1; rc=$?
  status=$([ "$rc" = 0 ] && echo PASS || echo FAIL)
  names+=("$name"); times+=("$((SECONDS - start))s"); results+=("$status")
  report_header "$md" "$name" "$status"
  "report_$slug" "$md" "$log" || report_log "$md" "$log"
  # Detail: last matching log line, else the first line of the report body (e.g. "3 errors").
  detail=$(strip_ansi < "$log" | grep -E "$re" | tail -n1 | cut -c1-90)
  details+=("${detail:-$(sed -n 5p "$md")}")
}

report_selftest() { [ "$(grep -c . "$2")" -gt 0 ] && report_log "$1" "$2"; }
report_infection() { report_log "$1" "$2"; }

# PHPCS: JSON report written by phpcs itself to $logdir/phpcs.json.
report_phpcs() {
  jq -r '[.files|to_entries[]|.key as $f|.value.messages[]|{f:($f|sub(".*/markdown-web-bridge/";"")),line,type,source,message}]
    | if length==0 then "No violations." else
      "\(length) violations\n\n| File | Line | Type | Rule | Message |\n|---|---|---|---|---|",
      (sort_by(.f,.line)[]|"| \(.f) | \(.line) | \(.type) | \(.source) | \(.message|gsub("\\|";"\\|")) |") end' "$logdir/phpcs.json" >> "$1"
}

# PHPStan: JSON on stdout (= log).
report_phpstan() {
  jq -r '[.files|to_entries[]|.key as $f|.value.messages[]|{f:($f|sub(".*/markdown-web-bridge/";"")),line,identifier,message}] as $m
    | ($m|length) as $n | if $n==0 and (.errors|length)==0 then "No errors." else
      "\($n) errors\n\n| File | Line | Identifier | Message |\n|---|---|---|---|",
      ($m|sort_by(.f,.line)[]|"| \(.f) | \(.line) | \(.identifier // "") | \(.message|gsub("\\|";"\\|")) |"),
      (.errors[]|"\n- \(.)") end' "$2" >> "$1"
}

# Plugin Check: wp prints "FILE: <path>" followed by a JSON array per file.
report_plugincheck() {
  local out; out=$(
    f=
    while IFS= read -r line; do
      case $line in
        "FILE: "*) f=${line#FILE: } ;;
        "["*) jq -r --arg f "$f" '.[]|"| \($f) | \(.line) | \(.type) | \(.code) | \(.message|gsub("\\|";"\\|")) |"' <<<"$line" ;;
      esac
    done < "$2")
  if [ -z "$out" ]; then echo "No findings." >> "$1"
  else printf '| File | Line | Type | Code | Message |\n|---|---|---|---|---|\n%s\n' "$out" >> "$1"; fi
}

# SonarCloud: sonar-scanner.sh already writes the issue table.
report_sonarcloud() { if [ -s sonar-issues.md ]; then echo "$(( $(wc -l < sonar-issues.md) - 2 )) open issues"; echo; cat sonar-issues.md; else report_log "$1" "$2"; fi >> "$1"; }

run "Self-test"    selftest    '^OK|FAIL|Fehler'                 make -s test
run "PHPCS"        phpcs       'A TOTAL'                         phpcs --report=summary --report-width=80 --report-json="$logdir/phpcs.json"
run "PHPStan"      phpstan     '^$'                 bash -c 'phpstan analyse --no-progress --no-interaction --error-format=json 2>/dev/null'
run "Plugin Check" plugincheck 'Success|Error|ERROR'             make -s plugincheck PCFORMAT=json
if [ -x sonar-scanner.sh ]; then
  run "SonarCloud" sonarcloud  'open issues|ERROR|FAIL'          ./sonar-scanner.sh
fi
if [ "${1:-}" = "--mutation" ]; then
  run "Infection"  infection   'MSI|Mutation Score'              composer --working-dir=tests/mutation run mutate
fi

echo; echo "══ Summary ═══════════════════════════════════════════════════════"
printf '%-14s %-5s %-6s %s\n' Check Result Time Detail
fail=0
for i in "${!names[@]}"; do
  [ "${results[$i]}" = FAIL ] && fail=1
  printf '%-14s %-5s %-6s %s\n' "${names[$i]}" "${results[$i]}" "${times[$i]}" "${details[$i]}"
done
echo "Reports: $reports/*.md   Logs: $logdir"
exit $fail

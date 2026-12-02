#!/usr/bin/env bash
# Exercise the real test runner with deterministic fake Compose output. No Docker required.
set -Eeuo pipefail
ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
TEMP="$(mktemp -d "${TMPDIR:-/tmp}/xseo-report-test.XXXXXX")"
trap 'rm -rf -- "$TEMP"' EXIT
mkdir -p "$TEMP/bin" "$TEMP/repo"
cp "$ROOT/test.sh" "$TEMP/repo/test.sh"
cat > "$TEMP/bin/docker" <<'DOCKER'
#!/usr/bin/env bash
set -eu
case " $* " in
    *' compose version '*)
        if [[ "$XSEO_REPORT_SCENARIO" == unavailable ]]; then echo 'Docker not installed'; exit 127; fi
        echo 'Earlier Docker check output' ;;
    *' run --rm -T --no-deps unit-tests '*)
        echo 'PASS: unrelated successful check'
        if [[ "$XSEO_REPORT_SCENARIO" == assertions ]]; then
            cat <<'OUT'
FAIL: first failed check
  Expected: 404
  Actual: 200
PASS: another successful check
FAIL: second failed check
  Expected: array (
  0 => 'example',
)
  Actual: NULL

2 passed, 2 failed.
OUT
            exit 1
        fi ;;
    *' run --rm -T --no-deps js-tests '*)
        if [[ "$XSEO_REPORT_SCENARIO" == exception ]]; then
            echo 'AssertionError: unexpected editor output' >&2
            exit 2
        fi ;;
    *' logs --no-color '*) echo 'Container diagnostics only' ;;
    *' down --volumes '*)
        if [[ "$XSEO_REPORT_SCENARIO" == cleanup ]]; then echo 'Could not remove volume' >&2; exit 3; fi ;;
esac
exit 0
DOCKER
chmod +x "$TEMP/bin/docker"
export PATH="$TEMP/bin:$PATH"
REPORT="$TEMP/repo/results.md"
fail() { printf 'FAIL: Test report regression: %s\n' "$1" >&2; exit 1; }
run_case() {
    local scenario="$1" mode="$2" expected="$3" rc=0
    XSEO_REPORT_SCENARIO="$scenario" bash "$TEMP/repo/test.sh" "$mode" > "$TEMP/output" 2>&1 || rc=$?
    [[ "$rc" == "$expected" ]] || fail "$scenario exit status $rc, expected $expected"
    # The appendix must occur strictly after final status, not merely somewhere in the full report.
    awk '/^## Final status$/ {found=1} found' "$REPORT" > "$TEMP/final"
    grep -Fxq '## Final status' "$TEMP/final" || fail "$scenario missing final status"
    [[ -z "$(find "$TEMP/repo/artifacts" -name '.xseo-run.*' -print)" ]] || fail "$scenario temporary files not removed"
}
contains() { grep -Fxq -- "$1" "$TEMP/final" || fail "Missing final report line: $1"; }
run_case assertions unit 1
contains '- Tests: FAILED OR INCOMPLETE'
contains '- Cleanup: PASSED'
contains '- Result: **FAIL**'
contains '## Failures'
contains '### PHP unit tests (exit code 1)'
contains 'FAIL: first failed check'
contains '  Expected: 404'
contains '  Actual: 200'
contains 'FAIL: second failed check'
contains '  Expected: array ('
contains "  0 => 'example',"
contains ')'
contains '  Actual: NULL'
if grep -Eq '^PASS:|Container diagnostics only' "$TEMP/final"; then fail 'Successful checks or unrelated diagnostics repeated'; fi
echo 'PASS: Failed assertions and multiline values appended after final status.'
run_case exception js 2
contains '### JavaScript editor smoke tests (exit code 2)'
contains 'AssertionError: unexpected editor output'
if grep -Fq 'Earlier Docker check output' "$TEMP/final"; then fail 'Earlier successful command output leaked into failed command tail'; fi
echo 'PASS: Non-assertion errors retained in failure appendix.'
run_case unavailable unit 127
contains '- Cleanup: NOT REQUIRED'
contains '### Docker availability (exit code 127)'
contains 'Docker not installed'
echo 'PASS: Docker availability failure captured before startup.'
run_case cleanup unit 1
contains '- Tests: PASSED'
contains '- Cleanup: FAILED'
contains '- Result: **FAIL**'
contains '### Cleanup (exit code 3)'
contains 'Could not remove volume'
echo 'PASS: Cleanup failure appears in appendix even with successful tests.'
run_case success unit 0
contains '- Tests: PASSED'
contains '- Cleanup: PASSED'
contains '- Result: **PASS**'
if grep -Fxq '## Failures' "$REPORT"; then fail 'Successful run contains failure appendix'; fi
echo 'PASS: Successful runs retain normal final status without stale failures.'

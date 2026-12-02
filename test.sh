#!/usr/bin/env bash
# Same isolated test/report/cleanup workflow as Xenios Reservations.
set -Eeuo pipefail
ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
cd "$ROOT"
MODE="${1:-all}"
case "$MODE" in all|unit|integration|js|smoke) ;; *) echo 'Usage: ./test.sh [all|unit|integration|js|smoke]' >&2; exit 2 ;; esac
if (( $# > 1 )); then echo 'Usage: ./test.sh [all|unit|integration|js|smoke]' >&2; exit 2; fi
PROJECT="xseotest-$(date -u +%Y%m%d%H%M%S)-$$"
REPORT="$ROOT/results.md"
mkdir -p "$ROOT/artifacts"
TMP_DIR="$(mktemp -d "$ROOT/artifacts/.xseo-run.XXXXXX")"
export WP_URL=http://wordpress
COMPOSE=(docker compose --ansi never -p "$PROJECT" -f "$ROOT/compose.yaml")
ATTEMPTED=0
TEST_STATUS='NOT RUN'
FAILURES="$TMP_DIR/failures.md"

# Keep a short failure appendix separate from the complete, chronological log.
record_failure() {
    local name="$1" status="$2" log="$3"
    printf '\n### %s (exit code %s)\n\n```text\n' "$name" "$status" >> "$FAILURES"
    # Capture entire assertion blocks, including multiline Expected/Actual values.
    # For infrastructure errors, JS exceptions and other failures without a FAIL
    # marker, preserve the last 60 lines instead of silently omitting the error.
    if ! awk '
        /^FAIL:/ { if (printing) print ""; printing=1; found=1 }
        /^PASS:/ || /^[0-9]+ passed, [0-9]+ failed\.$/ { printing=0 }
        printing { print }
        END { exit !found }
    ' "$log" >> "$FAILURES"; then
        tail -n 60 "$log" >> "$FAILURES"
    fi
    printf '```\n' >> "$FAILURES"
}
{
    printf '# Xenios SEO - Test Results\n\n'
    printf '%s\n' "- Started (UTC): $(date -u +'%Y-%m-%dT%H:%M:%SZ')" "- Suites: $MODE" "- Isolated Compose project: $PROJECT" '- Database: new disposable volume; no published ports'
} > "$REPORT"
finish() {
    local status=$? cleanup='NOT REQUIRED'
    trap - EXIT INT TERM
    if (( ATTEMPTED )); then
        if (( status != 0 )); then
            printf '\n## Container diagnostics\n\n```text\n' >> "$REPORT"
            "${COMPOSE[@]}" logs --no-color --tail=100 bootstrap wordpress db >> "$REPORT" 2>&1 || true
            printf '```\n' >> "$REPORT"
        fi
        local cleanup_status=0
        if "${COMPOSE[@]}" down --volumes --remove-orphans --timeout 20 > "$TMP_DIR/cleanup.log" 2>&1; then
            cleanup='PASSED'
        else
            cleanup_status=$?
            cleanup='FAILED'; status=1
            cat "$TMP_DIR/cleanup.log" >> "$REPORT"
            record_failure 'Cleanup' "$cleanup_status" "$TMP_DIR/cleanup.log"
        fi
    fi
    {
        printf '\n## Final status\n\n- Tests: %s\n- Cleanup: %s\n' "$TEST_STATUS" "$cleanup"
        if (( status == 0 )); then printf '%s\n' '- Result: **PASS**'; else printf '%s\n' '- Result: **FAIL**'; fi
    } >> "$REPORT"
    if (( status != 0 )); then
        printf '\n## Failures\n' >> "$REPORT"
        if [[ -s "$FAILURES" ]]; then
            cat "$FAILURES" >> "$REPORT"
        else
            printf '\nRun stopped before a failure block was captured (exit code %s). See the full log above.\n' "$status" >> "$REPORT"
        fi
    fi
    rm -rf -- "$TMP_DIR"
    printf '\nResults: %s\n' "$REPORT"
    exit "$status"
}
trap finish EXIT
trap 'exit 130' INT
trap 'exit 143' TERM
run_logged() {
    local name="$1"; shift
    printf '\n## %s\n\n```text\n' "$name" >> "$REPORT"
    local status=0 log="$TMP_DIR/suite.log"
    : > "$log"
    "$@" 2>&1 | tee -a "$REPORT" "$log" || status=$?
    printf '```\n' >> "$REPORT"
    if (( status != 0 )); then
        record_failure "$name" "$status" "$log"
    fi
    return "$status"
}
if [[ "$MODE" == all ]]; then
    run_logged 'Production package' bash "$ROOT/tests/package.sh"
    run_logged 'Test report regression' bash "$ROOT/tests/report.sh"
fi
run_logged 'Docker availability' docker compose version
run_logged 'Docker daemon' docker info --format '{{.ServerVersion}}'
run_logged 'Compose configuration' "${COMPOSE[@]}" config -q
ATTEMPTED=1
TEST_STATUS='FAILED OR INCOMPLETE'
if [[ "$MODE" != js ]]; then
    run_logged 'Build WordPress test image' "${COMPOSE[@]}" build wordpress
fi
if [[ "$MODE" == unit || "$MODE" == all ]]; then
    run_logged 'PHP unit tests' "${COMPOSE[@]}" run --rm -T --no-deps unit-tests
fi
if [[ "$MODE" == js || "$MODE" == all ]]; then
    run_logged 'JavaScript editor smoke tests' "${COMPOSE[@]}" run --rm -T --no-deps js-tests
fi
if [[ "$MODE" == integration || "$MODE" == smoke || "$MODE" == all ]]; then
    run_logged 'Start WordPress' "${COMPOSE[@]}" up -d --no-build --wait db wordpress
    run_logged 'Bootstrap' "${COMPOSE[@]}" run --rm -T --no-deps bootstrap
    suite=integration
    [[ "$MODE" != smoke ]] || suite=smoke
    run_logged "WordPress $suite tests" "${COMPOSE[@]}" run --rm -T --no-deps tests "$suite"
fi
TEST_STATUS='PASSED'

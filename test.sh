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
        if "${COMPOSE[@]}" down --volumes --remove-orphans --timeout 20 > "$TMP_DIR/cleanup.log" 2>&1; then
            cleanup='PASSED'
        else
            cleanup='FAILED'; status=1
            cat "$TMP_DIR/cleanup.log" >> "$REPORT"
        fi
    fi
    {
        printf '\n## Final status\n\n- Tests: %s\n- Cleanup: %s\n' "$TEST_STATUS" "$cleanup"
        if (( status == 0 )); then printf '%s\n' '- Result: **PASS**'; else printf '%s\n' '- Result: **FAIL**'; fi
    } >> "$REPORT"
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
    local status=0
    "$@" 2>&1 | tee -a "$REPORT" || status=$?
    printf '```\n' >> "$REPORT"
    return "$status"
}
if [[ "$MODE" == all ]]; then
    run_logged 'Production package' bash "$ROOT/tests/package.sh"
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

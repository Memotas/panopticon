#!/usr/bin/env bash
#
# Orchestrator of the browser (Playwright) test tier.
#
# Builds the WORKING COPY into the web-server test image of tests/WebServer (Apache 2.4 + PHP-FPM) together with an
# ephemeral database and a PHP notice collector, then drives the site with the shared Playwright toolchain
# (../buildfiles/playwright). Run it with `composer test:browser`. It is NOT part of `composer test`: it is slow.
#
# Remote host first: `e2e.docker.host` (or --host=NAME) makes ../buildfiles/docker/e2e/remote.sh run all of this on the
# test host; without one, or when the host cannot be used, it runs on this machine.
#
# Usage:
#   tests/browser/run.sh [options]       (composer test:browser -- [options])
#     --php=X.Y            PHP version (default: 8.4)
#     --db=mysql:X.Y|mariadb:X.Y   Database server (default: mysql:8.0)
#     --matrix             Run the floor / middle / ceiling pairs one after the other
#     --grep=PATTERN       Run only the specs whose title matches
#     --port=NNNN          Host port mapped to Apache :80 (default: 4292)
#     --headed             Show the browser (local runs only)
#     --keep               Leave the stack up afterwards
#     --down               Tear down a left-over stack and exit
#     --host=H, --slot=N   Read by remote.sh
#     --help
#
set -euo pipefail

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
ROOT_DIR="$(cd "$SCRIPT_DIR/../.." && pwd)"
COMPOSE_FILE="$SCRIPT_DIR/docker/compose.yml"
LAUNCHER="$ROOT_DIR/../buildfiles/playwright/run.mjs"
E2E_REMOTE_SH="$ROOT_DIR/../buildfiles/docker/e2e/remote.sh"
PROJECT="panopticon_browsertest"

die() { echo "$*" >&2; exit 2; }

usage() { sed -n '2,/^set -euo/p' "${BASH_SOURCE[0]}" | grep '^#' | sed 's/^# \{0,1\}//'; }

# --- Local or remote host (before anything which needs Docker or sets a trap) ------------------
[ -f "$E2E_REMOTE_SH" ] || die "buildfiles not found: $E2E_REMOTE_SH. Check out akeeba/buildfiles next to this repository."
# shellcheck disable=SC1090
. "$E2E_REMOTE_SH"

E2E_HARNESS_DIR="$SCRIPT_DIR"
E2E_CONFIG_FILE="$SCRIPT_DIR/.env"
E2E_COMPOSE_FILE="$COMPOSE_FILE"
E2E_PORTS=(HTTP_PORT)
# The image is built from the working copy, so the ignored files the application needs have to travel too.
E2E_INCLUDE=(".:vendor" ".:version.php" ".:media/ace" ".:media/altcha" ".:media/choices" ".:media/petite-vue"
	".:media/tinymce" ".:media/webfonts" ".:media/css/fontawesome*.css" ".:media/js/bootstrap.bundle*")
E2E_RESULTS=(tests/browser/results tests/browser/report)
E2E_VERSION_FLAGS=("--php=" "--db=" "--matrix")
E2E_DOWN_HINT="tests/browser/run.sh --down"

e2e_remote "${BASH_SOURCE[0]}" "$@"

# --- The matrix bounds --------------------------------------------------------------------------
# Floor: the lowest PHP composer.json allows and the oldest documented database. Ceiling: the newest stable PHP
# composer.json allows. 8.6 is not released yet.
PHP_OLDEST="$(php -r '
	$c = json_decode(file_get_contents($argv[1]), true);
	echo preg_match("/>=\s*(\d+\.\d+)/", $c["require"]["php"] ?? "", $m) ? $m[1] : "";
' "$ROOT_DIR/composer.json" 2>/dev/null || true)"
PHP_OLDEST="${PHP_OLDEST:-8.3}"
PHP_NEWEST="8.5"
PHP_MIDDLE="8.4"

OPT_PHP="$PHP_MIDDLE"
OPT_DB="mysql:8.0"
OPT_MATRIX=0
OPT_GREP=""
HTTP_PORT="${HTTP_PORT:-4292}"
HEADED=0
KEEP=0
DOWN_ONLY=0

for arg in "$@"; do
	case "$arg" in
		--php=*)      OPT_PHP="${arg#*=}" ;;
		--db=*)       OPT_DB="${arg#*=}" ;;
		--matrix)     OPT_MATRIX=1 ;;
		--grep=*)     OPT_GREP="${arg#*=}" ;;
		--port=*)     HTTP_PORT="${arg#*=}" ;;
		--headed)     HEADED=1 ;;
		--keep)       KEEP=1 ;;
		--down)       DOWN_ONLY=1 ;;
		--host=*|--slot=*|--host|--slot) ;;
		--help|-h)    usage; exit 0 ;;
		*)            die "Unknown option: $arg (see --help)" ;;
	esac
done

e2e_apply_overrides

[[ "$OPT_PHP" =~ ^[0-9]+\.[0-9]+$ ]] || die "Invalid --php '$OPT_PHP' (expected e.g. 8.4)."
[[ "$OPT_DB" =~ ^(mysql|mariadb):[0-9]+\.[0-9]+$ ]] || die "Invalid --db '$OPT_DB' (expected mysql:X.Y or mariadb:X.Y)."
[[ "$HTTP_PORT" =~ ^[0-9]+$ ]] && (( HTTP_PORT >= 1 && HTTP_PORT <= 65535 )) || die "Invalid --port '$HTTP_PORT'."

export HTTP_PORT
export BROWSERTEST_PHP="$OPT_PHP"
export BROWSERTEST_DB_IMAGE="$OPT_DB"
export BROWSERTEST_DB_PLATFORM=""

compose() { docker compose -f "$COMPOSE_FILE" -p "$PROJECT" "$@"; }
scrub() { compose down -v --remove-orphans >/dev/null 2>&1 || true; }

docker compose version >/dev/null 2>&1 || die "Docker with the Compose v2 plugin is required ('docker compose version' failed)."

if [[ "$DOWN_ONLY" -eq 1 ]]; then
	echo "==> Tearing down any $PROJECT stack ..."
	scrub
	exit 0
fi

command -v node >/dev/null 2>&1 || die "'node' is not on PATH (the Playwright runner needs it)."
command -v curl >/dev/null 2>&1 || die "'curl' is not on PATH."
[ -f "$LAUNCHER" ] || die "The shared Playwright launcher is missing: $LAUNCHER (check out akeeba/buildfiles next to this repository and run 'npm install' in it)."

echo "==> Making sure the Playwright browser is installed ..."
node "$LAUNCHER" install

RESULTS_DIR="$SCRIPT_DIR/results"
rm -rf "$RESULTS_DIR" "$SCRIPT_DIR/report"
mkdir -p "$RESULTS_DIR"

cleanup() {
	if [[ "$KEEP" -eq 1 ]]; then
		echo "==> Leaving the stack up (--keep). Tear it down with: tests/browser/run.sh --down"
		return
	fi
	echo "==> Tearing down the stack ..."
	scrub
}
trap cleanup EXIT
trap 'exit 130' INT TERM

# The pairs to run: "PHP|database".
PAIRS=()
if [[ "$OPT_MATRIX" -eq 1 ]]; then
	PAIRS+=("$PHP_OLDEST|mysql:5.7" "$PHP_MIDDLE|mysql:8.0" "$PHP_NEWEST|mariadb:11.8")
else
	PAIRS+=("$OPT_PHP|$OPT_DB")
fi

OVERALL=0
SUMMARY=()

run_pair() {
	local php="$1" db="$2" slug out_dir probe status=0
	slug="php${php}-${db/:/}"
	out_dir="$RESULTS_DIR/$slug"
	mkdir -p "$out_dir"

	export BROWSERTEST_PHP="$php"
	export BROWSERTEST_DB_IMAGE="$db"
	# mysql:5.7 has no arm64 image.
	if [[ "$db" == "mysql:5.7" && "$(uname -m)" != "x86_64" ]]; then
		export BROWSERTEST_DB_PLATFORM="linux/amd64"
	else
		export BROWSERTEST_DB_PLATFORM=""
	fi

	echo
	echo "==> PHP $php · $db"
	scrub

	if ! compose up -d --build --wait; then
		echo "!! The stack for PHP $php / $db did not come up." >&2
		compose logs --no-color > "$out_dir/container-output.log" 2>&1 || true
		SUMMARY+=("PHP $php / $db: STACK DID NOT START (see results/$slug/container-output.log)")
		OVERALL=1
		return
	fi

	# Wait for the application: the entrypoint migrates the database and creates the admin user before Apache starts,
	# so a 200/302 on the login page means everything is provisioned.
	local ready=0 code=""
	for _ in $(seq 1 90); do
		code="$(curl -s -o /dev/null -w '%{http_code}' "http://localhost:${HTTP_PORT}/index.php?view=login" || true)"
		if [[ "$code" == "200" ]]; then ready=1; break; fi
		sleep 2
	done
	if [[ "$ready" -ne 1 ]]; then
		echo "!! The application did not answer 200 on the login page (last code: ${code:-none})." >&2
		compose logs --no-color > "$out_dir/container-output.log" 2>&1 || true
		SUMMARY+=("PHP $php / $db: APPLICATION DID NOT COME UP (see results/$slug/container-output.log)")
		OVERALL=1
		return
	fi

	# Prove the notice collector is alive. A zero-notice report is meaningless without it.
	compose cp "$SCRIPT_DIR/docker/e2e-probe.php" php:/var/www/html/e2e-probe.php
	compose exec -T php chown www-data:www-data /var/www/html/e2e-probe.php
	curl -s -o /dev/null "http://localhost:${HTTP_PORT}/e2e-probe.php" || true
	probe="$(compose exec -T php grep -c 'E2E collector probe' /e2e-log/notices.jsonl 2>/dev/null || true)"
	if [[ "${probe//[^0-9]/}" =~ ^[1-9][0-9]*$ ]]; then
		echo "==> The PHP notice collector is alive (the probe was recorded)."
		COLLECTOR="alive"
	else
		echo "!!!!!!!!!!!!!!!!!!!!!!!!!!!!!!!!!!!!!!!!!!!!!!!!!!!!!!!!!!!!!!!!!!!!!!!!!!!!!!!!!!!!!!!!!!!!!!!!!!!!" >&2
		echo "!! The PHP notice collector recorded nothing for the probe. The notice report below is MEANINGLESS." >&2
		echo "!!!!!!!!!!!!!!!!!!!!!!!!!!!!!!!!!!!!!!!!!!!!!!!!!!!!!!!!!!!!!!!!!!!!!!!!!!!!!!!!!!!!!!!!!!!!!!!!!!!!" >&2
		COLLECTOR="DEAD"
	fi

	local pw_args=(test)
	[[ "$HEADED" -eq 1 ]] && pw_args+=(--headed)
	[[ -n "$OPT_GREP" ]] && pw_args+=(--grep "$OPT_GREP")

	set +e
	(
		cd "$SCRIPT_DIR"
		BROWSERTEST_BASE_URL="http://localhost:${HTTP_PORT}" \
		BROWSERTEST_ADMIN_USER="admin" \
		BROWSERTEST_ADMIN_PASSWORD="Adm1n-P@ssw0rd!" \
		BROWSERTEST_COMPOSE_FILE="$COMPOSE_FILE" \
		BROWSERTEST_PROJECT="$PROJECT" \
		BROWSERTEST_RESULTS_DIR="$out_dir" \
			node "$LAUNCHER" "${pw_args[@]}"
	)
	status=$?
	set -e

	# The notice report. NEVER fails the run: the raw JSONL and the Markdown report are kept next to the results.
	compose exec -T php php /e2e/notices-report.php 2>&1 | tee "$out_dir/notices-summary.txt" || true
	# tmpfs content cannot be copied with `docker compose cp`: read it through exec.
	compose exec -T php cat /e2e-log/notices.jsonl > "$out_dir/notices.jsonl" 2>/dev/null || true
	compose exec -T php cat /e2e-log/notices-report.md > "$out_dir/notices-report.md" 2>/dev/null || true
	compose exec -T php sh -c 'cat /var/log/apache2/error.log 2>/dev/null; cat /var/www/html/log/*.log 2>/dev/null' > "$out_dir/server-logs.txt" 2>/dev/null || true
	compose logs --no-color > "$out_dir/container-output.log" 2>&1 || true

	if [[ "$status" -ne 0 ]]; then
		OVERALL=1
	fi
	SUMMARY+=("PHP $php / $db: Playwright exit $status; collector $COLLECTOR; $(tail -n1 "$out_dir/notices-summary.txt" 2>/dev/null)")
}

for pair in "${PAIRS[@]}"; do
	run_pair "${pair%%|*}" "${pair#*|}"
done

echo
echo "==> Summary"
for line in "${SUMMARY[@]}"; do
	echo "    $line"
done

exit "$OVERALL"

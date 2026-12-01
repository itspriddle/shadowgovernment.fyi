# shellcheck shell=bash
# Shared helpers for bin/seed, bin/fixture and bin/install. Source, don't execute.
# Portable to bash 3.2 (macOS) and GNU/Linux: no associative arrays, no mapfile,
# and empty arrays are expanded with ${arr[@]+"${arr[@]}"} for `set -u`.

sg_info() { printf '%s\n' "$*"; }
sg_step() { printf '\n==> %s\n' "$*"; }
sg_warn() { printf 'Warning: %s\n' "$*" >&2; }
sg_die() { printf 'Error: %s\n' "$*" >&2; exit 1; }

# sg_init_wp <path-or-empty>
# Sets WP_CMD (array) from $WP_CLI (default "wp", may contain extra words such
# as "php /opt/wp-cli.phar --allow-root") and WP_PATH_ARGS for --path.
sg_init_wp() {
  local path="${1:-}"
  # shellcheck disable=SC2206
  read -r -a WP_CMD <<< "${WP_CLI:-wp}"
  if ! command -v "${WP_CMD[0]}" >/dev/null 2>&1; then
    sg_die "WP-CLI not found ('${WP_CMD[0]}'). Install it or set WP_CLI=/path/to/wp."
  fi
  WP_PATH_ARGS=()
  if [ -n "$path" ]; then
    [ -d "$path" ] || sg_die "--path '$path' is not a directory."
    WP_PATH_ARGS=("--path=$path")
  elif [ -n "${SG_ROOT:-}" ] && [ -f "$SG_ROOT/public/wp-load.php" ]; then
    WP_PATH_ARGS=("--path=$SG_ROOT/public")
  fi
}

# Run WP-CLI with the resolved binary and path.
wpc() {
  "${WP_CMD[@]}" ${WP_PATH_ARGS[@]+"${WP_PATH_ARGS[@]}"} "$@"
}

# Print the WordPress path we're operating on (for messages).
sg_wp_path_label() {
  if [ ${#WP_PATH_ARGS[@]} -gt 0 ]; then
    printf '%s' "${WP_PATH_ARGS[0]#--path=}"
  else
    printf '%s' "(WP-CLI default: $(pwd))"
  fi
}

sg_require_installed() {
  if ! wpc core is-installed >/dev/null 2>&1; then
    sg_die "WordPress is not installed at $(sg_wp_path_label). Install it first (or pass --path=DIR)."
  fi
}

# True when a path is a plain local filesystem path (not a stream wrapper like s3://).
sg_is_local_path() {
  case "$1" in
    '' | *://*) return 1 ;;
    /*) [ -d "$1" ] ;;
    *) return 1 ;;
  esac
}

# Run a WP-CLI command and print only the last non-empty line of its output,
# so PHP notices/deprecations printed before the value don't corrupt it.
sg_wp_value() {
  wpc "$@" 2>/dev/null | awk 'NF { last = $0 } END { print last }'
}

sg_uploads_basedir() {
  sg_wp_value eval 'echo wp_upload_dir( null, false )["basedir"];'
}

sg_content_dir() {
  sg_wp_value eval 'echo WP_CONTENT_DIR;'
}

sg_plugin_dir() {
  sg_wp_value eval 'echo WP_PLUGIN_DIR;'
}

sg_now() { date +%s; }

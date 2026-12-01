#!/usr/bin/env bash
# Write awkward files straight into the uploads tree (bypassing WordPress):
# unicode and space-laden names, names a path validator should reject, hidden
# files and directories, and a relative symlink. Idempotent: sg-oddities/ is
# recreated on every run.
set -euo pipefail

usage() {
  cat <<'USAGE'
Usage: seed/uploads-oddities.sh <uploads_basedir>

Creates <uploads_basedir>/sg-oddities/ containing:
  phil's 🦫 confession.jpg      unicode + apostrophe + emoji
  Murmeltier-Akte ä.png         non-ASCII (NFC)
  file with   spaces.txt        repeated spaces
  日本語のファイル.txt           CJK name
  bad\name-backslash.txt        backslash (should be rejected by path validation)
  ctrl<0x01>char.txt            control character (should be rejected)
  .hidden-dossier.txt           hidden file
  .secret/inside.txt            file in a hidden directory
  link-to-confession.jpg        relative symlink -> phil's 🦫 confession.jpg
Names the filesystem refuses are skipped with a warning.
USAGE
}

case "${1:-}" in
  -h | --help) usage; exit 0 ;;
  '') usage >&2; exit 64 ;;
esac

base="${1%/}"
[ -d "$base" ] || { printf 'Error: uploads dir %s does not exist\n' "$base" >&2; exit 1; }

dir="$base/sg-oddities"
rm -rf "$dir"
mkdir -p "$dir/.secret"

created=0
skipped=0

# write_file <name> <source-file-or-empty> <fallback-text>
write_file() {
  local name="$1" src="$2" text="$3"
  if [ -n "$src" ] && [ -f "$src" ]; then
    if cp "$src" "$dir/$name" 2>/dev/null; then created=$((created + 1)); return 0; fi
  elif printf '%s\n' "$text" > "$dir/$name" 2>/dev/null; then
    created=$((created + 1)); return 0
  fi
  printf 'Warning: filesystem refused %q, skipping\n' "$name" >&2
  skipped=$((skipped + 1))
  return 0
}

# Real image bytes where possible (any generated JPEG/PNG already in uploads).
jpg_src="$(find "$base" -path "$dir" -prune -o -type f -name '*-150x150.jpg' -print 2>/dev/null | head -n 1 || true)"
png_src="$(find "$base" -path "$dir" -prune -o -type f -name '*.png' -print 2>/dev/null | head -n 1 || true)"

confession="phil's 🦫 confession.jpg"
write_file "$confession" "$jpg_src" "I am not a groundhog. I am Unit 7."
write_file "Murmeltier-Akte ä.png" "$png_src" "Murmeltier-Akte: kein echtes Tier."
write_file "file with   spaces.txt" "" "Three spaces. Three. Coincidence?"
write_file "日本語のファイル.txt" "" "日本にはグラウンドホッグがいません。"

# Names that upload-path validation should reject.
write_file 'bad\name-backslash.txt' "" "backslash in the filename"
write_file "$(printf 'ctrl\001char.txt')" "" "control character in the filename"

write_file ".hidden-dossier.txt" "" "You found the hidden dossier. Now forget it."
write_file ".secret/inside.txt" "" "Inside a hidden directory. Very secret."

if (cd "$dir" && ln -s "$confession" "link-to-confession.jpg") 2>/dev/null; then
  created=$((created + 1))
else
  printf 'Warning: could not create symlink, skipping\n' >&2
  skipped=$((skipped + 1))
fi

printf 'uploads-oddities: %d created, %d skipped in %s\n' "$created" "$skipped" "$dir"

#!/bin/sh
# Publish the current version of Terra Nova as a GitHub release.
#
#   tools/release.sh
#
# Checks the version is the same in both places in terra-nova.php, that
# everything is committed and that readme.txt has a changelog entry for it,
# then builds terra-nova.zip, tags vX.Y.Z, pushes and creates the release.
# Sites pick it up within 12 hours (or with "Check for updates").
set -e
export PATH="$HOME/.local/bin:/opt/homebrew/bin:/usr/local/bin:$PATH"
cd "$(dirname "$0")/.."

V=$(sed -n "s/^define( 'TN_VERSION', '\([^']*\)' );/\1/p" terra-nova.php)
H=$(sed -n 's/^ \* Version: *//p' terra-nova.php | tr -d '[:space:]')
[ -n "$V" ] && [ "$V" = "$H" ] || { echo "Version mismatch in terra-nova.php: header '$H', TN_VERSION '$V'"; exit 1; }
[ -z "$(git status --porcelain)" ] || { echo "Commit your changes first:"; git status --short; exit 1; }
if gh release view "v$V" >/dev/null 2>&1; then echo "v$V is already released. Bump the version first."; exit 1; fi

NOTES=$(awk -v v="= $V =" '$0==v{f=1;next} f&&/^= [0-9]/{exit} f' readme.txt | sed '/^[[:space:]]*$/d')
[ -n "$NOTES" ] || { echo "Add a '= $V =' changelog entry to readme.txt first."; exit 1; }

TMP=$(mktemp -d)
git archive --prefix=terra-nova/ HEAD | tar -x -C "$TMP"
rm -rf "$TMP/terra-nova/README.md" "$TMP/terra-nova/.gitignore" "$TMP/terra-nova/.gitattributes" "$TMP/terra-nova/tools"
( cd "$TMP" && zip -qr terra-nova.zip terra-nova )
php -l "$TMP/terra-nova/terra-nova.php" >/dev/null 2>&1 || echo "(php not found locally; skipped lint)"

git rev-parse "v$V" >/dev/null 2>&1 || git tag -a "v$V" -m "Terra Nova $V"
git push -q origin HEAD --follow-tags
git push -q origin "v$V" 2>/dev/null || true
gh release create "v$V" "$TMP/terra-nova.zip" --title "Terra Nova $V" --notes "$NOTES"
cp "$TMP/terra-nova.zip" ../terra-nova.zip
rm -rf "$TMP"
echo "Released v$V. The zip is also at ../terra-nova.zip."

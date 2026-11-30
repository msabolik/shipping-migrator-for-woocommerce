#!/usr/bin/env bash
# Publishes one release to the WordPress.org plugin directory: the plugin as git archive ships it goes to SVN's
# trunk/, and trunk is copied to tags/<version>, in a single commit. Run by .github/workflows/wordpress-org.yml when
# the owner publishes a GitHub release; it refuses rather than guesses:
#   - the version must match the plugin header, SMFW_VERSION and readme.txt's "Stable tag";
#   - tags/<version> must not exist yet (a published version is never changed: release a new one).
#
#   SVN_USERNAME=... SVN_PASSWORD=... .github/wordpress-org-release.sh <version> <build dir> [SVN URL]
set -euo pipefail

SLUG=shipping-migrator-for-woocommerce
version="${1:?version, e.g. 2.0.3}"
build="${2:?the folder git archive was extracted to}"
url="${3:-https://plugins.svn.wordpress.org/$SLUG}"
: "${SVN_USERNAME:?}" "${SVN_PASSWORD:?}"

stop() { echo "error: $*" >&2; exit 1; }

[[ "$version" =~ ^[0-9]+\.[0-9]+\.[0-9]+$ ]] || stop "\"$version\" is not a version like 2.0.3 (the tag is v<version>)"
grep -qE "^ \* Version: +${version//./\\.}\$" "$build/$SLUG.php" || stop "the plugin header's Version is not $version"
grep -qF "define( 'SMFW_VERSION', '$version' );" "$build/$SLUG.php" || stop "SMFW_VERSION is not $version"
grep -qx "Stable tag: $version" "$build/readme.txt" || stop "readme.txt's Stable tag is not $version"

svn_() { svn --non-interactive --no-auth-cache "$@"; }

if svn_ ls "$url/tags/$version" >/dev/null 2>&1; then
	stop "tags/$version is already in the directory: a published version is never changed, release a new one"
fi

work="$(mktemp -d)"
trap 'rm -rf "$work"' EXIT
svn_ checkout --quiet --depth immediates "$url" "$work"
svn_ update --quiet --set-depth infinity "$work/trunk"

# trunk becomes exactly the release: new files added, files the release no longer has removed. --checksum:
# a changed file can have the same size and time as the checked-out one.
rsync -a --checksum --delete --exclude=.svn "$build/" "$work/trunk/"
cd "$work"
svn_ add --quiet --force trunk
svn_ status trunk | awk '/^!/ { sub(/^![[:space:]]+/, ""); print }' | while IFS= read -r gone; do
	svn_ delete --quiet "$gone"
done
svn_ copy --quiet trunk "tags/$version"

echo "Committing trunk and tags/$version:"
svn_ status
svn_ commit --quiet --username "$SVN_USERNAME" --password "$SVN_PASSWORD" -m "Release $version"
echo "Released $version: https://wordpress.org/plugins/$SLUG/"

#!/usr/bin/env bash
# Builds the cPanel upload zip (docs/deploy-cpanel.md, step 0) from a commit, not from the working
# copy, so the zip is exactly what that commit holds. Needs only git (2.40 or newer).
#
#   deploy/cpanel/build-zip.sh            # from HEAD
#   deploy/cpanel/build-zip.sh main       # from another branch, tag or commit
#
# Writes build/ecosync-app-<commit>.zip with one folder, ecosync-app/:
#   public/ src/ database/ scenarios/ bin/ composer.json README.md   the app, as in the commit
#   public/.htaccess   deploy/cpanel/.htaccess (security headers, no dotfiles, no listings)
#   public/.user.ini   deploy/cpanel/.user.ini (PHP error display off)
#   .htaccess          the repo's deny-all file, in case the document root is set one level too high
#   env.production     deploy/cpanel/env.production, the template for .env
set -euo pipefail

ref="${1:-HEAD}"
cd "$(git rev-parse --show-toplevel)"
commit="$(git rev-parse --short "$ref^{commit}")"
out="build/ecosync-app-$commit.zip"
mkdir -p build

# A file of the commit as a virtual file at ecosync-app/<target> (git archive does not prefix those).
# $(...) drops the final newline, so it is added back: the file stays byte-identical.
extra=()
virtual() { extra+=("--add-virtual-file=ecosync-app/$1:$(git show "$commit:$2")"$'\n'); }
virtual public/.htaccess deploy/cpanel/.htaccess
virtual public/.user.ini deploy/cpanel/.user.ini
virtual .htaccess .htaccess
virtual env.production deploy/cpanel/env.production

git archive --format=zip --prefix=ecosync-app/ -o "$out" "${extra[@]}" \
    "$commit" -- public src database scenarios bin composer.json README.md ':(exclude)public/.htaccess'

echo "$out"

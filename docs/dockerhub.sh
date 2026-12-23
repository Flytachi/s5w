#!/bin/sh
# The Docker Hub page as it is published: docs/dockerhub.md with {{version}} (the newest
# release tag), {{minor}} (its 2.0 line) and {{updated}} filled in.
set -eu
cd "$(dirname "$0")/.."

version="$(git tag --list 'v*' --sort=-v:refname | grep -E '^v[0-9]+\.[0-9]+\.[0-9]+$' | head -1 | cut -c2-)"
[ -n "$version" ] || { echo 'no release tag: fetch the tags first' >&2; exit 1; }

sed -e "s/{{version}}/$version/g" \
    -e "s/{{minor}}/${version%.*}/g" \
    -e "s/{{updated}}/$(date -u +%Y-%m-%d)/g" docs/dockerhub.md

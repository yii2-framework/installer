#!/bin/sh
# Installs the yii-installer binary of a release.
#
# Usage: curl -fsSL https://raw.githubusercontent.com/yii2-framework/installer/main/install.sh | sh
#
# Environment:
#   YII_INSTALLER_VERSION      Release to install: "latest" (default) or a tag such as "0.1.0".
#   YII_INSTALLER_INSTALL_DIR  Directory to install into. Default: /usr/local/bin.
#   YII_INSTALLER_REPOSITORY   GitHub repository that holds the releases. Default: yii2-framework/installer.

set -eu

repository=${YII_INSTALLER_REPOSITORY:-yii2-framework/installer}
version=${YII_INSTALLER_VERSION:-latest}
directory=${YII_INSTALLER_INSTALL_DIR:-/usr/local/bin}
name=yii-installer

fail() {
    printf 'install.sh: %s\n' "$1" >&2
    exit 1
}

for tool in curl tar sha256sum install mktemp; do
    command -v "$tool" > /dev/null 2>&1 || fail "\"$tool\" is required and was not found."
done

system=$(uname -s)
machine=$(uname -m)

case "$system" in
    Linux) ;;
    *) fail "No binary is published for $system yet; use the PHAR of the release instead." ;;
esac

case "$machine" in
    x86_64 | amd64) asset="$name-linux-amd64.tar.gz" ;;
    *) fail "No binary is published for Linux on $machine yet; use the PHAR of the release instead." ;;
esac

case "$version" in
    latest) base="https://github.com/$repository/releases/latest/download" ;;
    *) base="https://github.com/$repository/releases/download/$version" ;;
esac

workspace=$(mktemp -d)
trap 'rm -rf "$workspace"' EXIT INT TERM

curl -fsSL --retry 3 -o "$workspace/SHA256SUMS" "$base/SHA256SUMS" \
    || fail "Could not download the checksums of the release \"$version\" of $repository."
curl -fsSL --retry 3 -o "$workspace/$asset" "$base/$asset" \
    || fail "Could not download $asset of the release \"$version\" of $repository."

expected=$(awk -v asset="$asset" '$2 == asset || $2 == "*" asset { print $1; exit }' "$workspace/SHA256SUMS")

[ -n "$expected" ] || fail "The checksums of the release do not list $asset."

actual=$(sha256sum "$workspace/$asset" | awk '{ print $1 }')

[ "$actual" = "$expected" ] || fail "The checksum of $asset does not match; nothing was installed."

tar -xzf "$workspace/$asset" -C "$workspace" "$name"

if [ ! -f "$workspace/$name" ] || [ -L "$workspace/$name" ]; then
    fail "$asset does not contain the file \"$name\"."
fi

if [ -d "$directory" ] && [ -w "$directory" ]; then
    install -m 0755 "$workspace/$name" "$directory/$name"
elif mkdir -p "$directory" 2> /dev/null && [ -w "$directory" ]; then
    install -m 0755 "$workspace/$name" "$directory/$name"
else
    command -v sudo > /dev/null 2>&1 || fail "\"$directory\" is not writable and \"sudo\" was not found."
    printf 'Installing into %s needs administrator rights.\n' "$directory"
    sudo mkdir -p "$directory"
    sudo install -m 0755 "$workspace/$name" "$directory/$name"
fi

printf 'Installed %s in %s.\n' "$name" "$directory"

case ":$PATH:" in
    *":$directory:"*) ;;
    *) printf 'Add %s to your PATH to run "%s" from anywhere.\n' "$directory" "$name" ;;
esac

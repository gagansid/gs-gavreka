#!/usr/bin/env bash
# One-time (repeatable) VPS setup for GitHub Actions deploys of Gavreka:
#   sudo bash setup-ci.sh <public-key-file>
# Creates `gavreka-ci`, whose key can only send a release: no shell, PTY, or forwarding.
set -euo pipefail
umask 022

CI_USER=gavreka-ci
CI_HOME=/var/lib/gavreka-ci
here="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
die() { echo "GAGAL: $*" >&2; exit 1; }

[[ "$EUID" -eq 0 ]] || die "jalankan dengan sudo"
[[ $# -eq 1 && -f "$1" ]] || die "pemakaian: setup-ci.sh <file-kunci-publik>"
[[ -f /var/www/gavreka/shared/.env ]] || die "Gavreka belum disiapkan di server ini"
[[ "$(grep -c . "$1")" -eq 1 ]] || die "file harus berisi tepat satu kunci publik"
read -r type key _ <"$1" || true
[[ "$type" == ssh-ed25519 && "$key" =~ ^[A-Za-z0-9+/=]+$ ]] || die "kunci harus ssh-ed25519 publik"
ssh-keygen -l -f "$1" >/dev/null || die "kunci tidak bisa dibaca"

id -u "$CI_USER" >/dev/null 2>&1 || useradd --system --home-dir "$CI_HOME" --no-create-home --shell /bin/sh "$CI_USER"
passwd -l "$CI_USER" >/dev/null

install -m 0755 -o root -g root "$here/gavreka-deploy" /usr/local/sbin/gavreka-deploy
install -m 0755 -o root -g root "$here/gavreka-deploy-ssh" /usr/local/sbin/gavreka-deploy-ssh

tmp="$(mktemp)"
trap 'rm -f "$tmp"' EXIT
echo "$CI_USER ALL=(root) NOPASSWD: /usr/local/sbin/gavreka-deploy deploy *" >"$tmp"
visudo -cf "$tmp" >/dev/null || die "sudoers tidak valid"
install -m 0440 -o root -g root "$tmp" /etc/sudoers.d/gavreka-ci

# Owned by root, so the CI account cannot change its own restrictions.
install -d -m 0755 -o root -g root "$CI_HOME" "$CI_HOME/.ssh"
printf 'restrict,command="/usr/local/sbin/gavreka-deploy-ssh" %s %s github-actions-gavreka\n' "$type" "$key" >"$tmp"
install -m 0644 -o root -g root "$tmp" "$CI_HOME/.ssh/authorized_keys"

echo "Selesai. Kunci ini hanya bisa mengirim rilis Gavreka."

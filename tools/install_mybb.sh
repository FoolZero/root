#!/usr/bin/env bash
# Install the verified official MyBB 1.8.41 distribution under the public /forum/ URL.
# Run manually from a trusted shell on Cloud86; MyBB web setup is a separate step.
set -Eeuo pipefail
cd "$(dirname "${BASH_SOURCE[0]}")/.."
root="$PWD"
target="$root/v2/nl/forum"
url='https://resources.mybb.com/downloads/mybb_1841.zip'
sha512='00d4c742782e23319698c758293cd272d5fc9a6093caad739403fc99963331d8d7cfaafbd25d3acdf003c64b29b4f471568ce5c388b469947f756fee7917933e'
for cmd in curl unzip sha512sum mktemp cp; do command -v "$cmd" >/dev/null || { echo "Ontbrekend programma: $cmd" >&2; exit 1; }; done
if [[ -e "$target" ]]; then echo "Forum-map bestaat al: $target. Stop; bestaand forum wordt niet overschreven." >&2; exit 1; fi
work="$(mktemp -d)"; trap 'rm -rf "$work"' EXIT
curl --proto '=https' --tlsv1.2 --fail --location --silent --show-error --retry 2 "$url" -o "$work/mybb.zip"
printf '%s  %s\n' "$sha512" "$work/mybb.zip" | sha512sum --check --status || { echo 'MyBB SHA-512 controle mislukt; installatie afgebroken.' >&2; exit 1; }
unzip -q "$work/mybb.zip" -d "$work/extract"
if [[ ! -f "$work/extract/Upload/index.php" || ! -f "$work/extract/Upload/install/index.php" ]]; then
    echo 'Onverwachte pakketstructuur; installatie afgebroken.' >&2; exit 1
fi
# Only the verified MyBB Upload directory is copied; never merge into an existing forum.
mkdir "$target"
cp -a "$work/extract/Upload/." "$target/"
# MyBB installer needs these writable; customize owner/permissions for your host.
for d in cache cache/themes uploads uploads/avatars; do
    if [[ -d "$target/$d" ]]; then chmod 775 "$target/$d"; fi
done
for f in inc/settings.php inc/config.php; do
    if [[ -f "$target/$f" ]]; then chmod 664 "$target/$f"; fi
done
printf '\nMyBB-bestanden staan in %s\n' "$target"
printf 'Ga naar https://www.bowlingathletes.nl/forum/install/ en volg MYBB_INSTALLATIE.md.\n'
printf 'Verwijder de installer na afloop, configureer eigen MyBB-accounts en controleer de rechten.\n'

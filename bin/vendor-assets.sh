#!/usr/bin/env bash
# (c) 2026: 975L <contact@975l.com>
# (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
#
# This source file is subject to the MIT license that is bundled
# with this source code in the file LICENSE.

# Lists the shipped and published versions of the vendored 3D tree libraries, or fetches one: bin/vendor-assets.sh [three 0.186.0]

set -euo pipefail

ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
MANIFEST="$ROOT/config/vendor-assets.json"

if [ ! -f "$MANIFEST" ]; then
    echo "Manifeste introuvable : $MANIFEST" >&2
    exit 1
fi

# The latest version published on the npm registry, read without npm itself
published() {
    curl -sS -f "https://registry.npmjs.org/$1/latest" | php -r 'echo json_decode(stream_get_contents(STDIN), true)["version"] ?? "?";'
}

# Each library of the manifest with its shipped and latest versions
check() {
    php -r '
        $manifest = json_decode(file_get_contents($argv[1]), true);
        foreach ($manifest as $library) {
            echo $library["name"], " ", $library["version"], " ", $library["scope"], "\n";
        }
    ' "$MANIFEST" | while read -r name version scope; do
        latest="$(published "$name" || echo '?')"

        [ "$scope" = "tests" ] && suffix=' (fixture de test)' || suffix=''

        if [ "$latest" = "$version" ]; then
            printf '  %-24s %-10s à jour%s\n' "$name" "$version" "$suffix"
        else
            printf '  %-24s %-10s → %s%s\n' "$name" "$version" "$latest" "$suffix"
        fi
    done
}

# Fetches the files of a library at the version given, then updates the manifest
update() {
    local name="$1" version="$2"

    # Paths and urls read from the manifest, the single source of truth
    php -r '
        $manifest = json_decode(file_get_contents($argv[1]), true);
        foreach ($manifest as $library) {
            if ($library["name"] !== $argv[2]) {
                continue;
            }
            foreach ($library["files"] as $path => $url) {
                echo $path, " ", str_replace("%version%", $argv[3], $url), "\n";
            }
            exit(0);
        }
        fwrite(STDERR, sprintf("Aucune bibliothèque nommée \"%s\" dans le manifeste.\n", $argv[2]));
        exit(1);
    ' "$MANIFEST" "$name" "$version" | while read -r path url; do
        echo "→ $path"
        # Creates the target folder, which curl does not
        mkdir -p "$(dirname "$ROOT/$path")"
        curl -sS -f -o "$ROOT/$path" "$url"
    done

    # Bumps the version once the files are fetched, with the digest of a library printing no version
    php -r '
        $manifest = json_decode(file_get_contents($argv[1]), true);
        foreach ($manifest as &$library) {
            if ($library["name"] !== $argv[2]) {
                continue;
            }
            $library["version"] = $argv[3];
            if (null === $library["marker"]) {
                $library["sha256"] = hash_file("sha256", dirname($argv[1], 2) . "/" . array_key_first($library["files"]));
            }
        }
        file_put_contents($argv[1], json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "\n");
    ' "$MANIFEST" "$name" "$version"

    echo
    echo "✔ $name en $version. Relancer la suite : le test refuse un fichier qui ne porte pas la version annoncée."
}

if [ $# -eq 0 ]; then
    echo "Bibliothèques servies par GenealogyBundle :"
    check
    exit 0
fi

if [ $# -ne 2 ]; then
    echo "Usage : bin/vendor-assets.sh [<nom> <version>]" >&2
    exit 1
fi

update "$1" "$2"

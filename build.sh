#!/bin/sh
# Builds dist/pkg_jdwebp-<version>.zip, the one file to install in Joomla 3.8 to 6.
set -e
cd "$(dirname "$0")"
VERSION=$(sed -n 's:.*<version>\(.*\)</version>.*:\1:p' pkg_jdwebp.xml)
rm -rf dist build && mkdir -p dist build/packages
(cd plugins/content/jdwebp && zip -qr ../../../build/packages/plg_content_jdwebp.zip . && cd ../../.. && zip -qj build/packages/plg_content_jdwebp.zip LICENSE)
(cd plugins/editors-xtd/jdwebp && zip -qr ../../../build/packages/plg_editors-xtd_jdwebp.zip . && cd ../../.. && zip -qj build/packages/plg_editors-xtd_jdwebp.zip LICENSE)
cp pkg_jdwebp.xml script.php LICENSE build/
(cd build && zip -qr ../dist/pkg_jdwebp-$VERSION.zip .)
rm -rf build
echo "dist/pkg_jdwebp-$VERSION.zip"

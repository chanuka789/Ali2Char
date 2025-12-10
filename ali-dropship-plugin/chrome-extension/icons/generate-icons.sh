#!/bin/bash
# Generate PNG icons from SVG
# Requires ImageMagick or Inkscape

# Using ImageMagick
if command -v convert &> /dev/null; then
    convert -background none icon.svg -resize 16x16 icon16.png
    convert -background none icon.svg -resize 48x48 icon48.png
    convert -background none icon.svg -resize 128x128 icon128.png
    echo "Icons generated using ImageMagick"
# Using Inkscape
elif command -v inkscape &> /dev/null; then
    inkscape -w 16 -h 16 icon.svg -o icon16.png
    inkscape -w 48 -h 48 icon.svg -o icon48.png
    inkscape -w 128 -h 128 icon.svg -o icon128.png
    echo "Icons generated using Inkscape"
# Using rsvg-convert
elif command -v rsvg-convert &> /dev/null; then
    rsvg-convert -w 16 -h 16 icon.svg -o icon16.png
    rsvg-convert -w 48 -h 48 icon.svg -o icon48.png
    rsvg-convert -w 128 -h 128 icon.svg -o icon128.png
    echo "Icons generated using rsvg-convert"
else
    echo "No SVG to PNG converter found. Please install ImageMagick, Inkscape, or librsvg."
    echo "Or use an online converter like https://cloudconvert.com/svg-to-png"
    exit 1
fi

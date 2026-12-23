<?php
// Simple script to attempt converting white background to transparent for a PNG using GD.
// Usage: open in browser or run via PHP CLI: php tools/remove_white_bg.php
// It reads images/BCP.png and writes images/BCP_transparent.png

$src = __DIR__ . '/../images/BCP.png';
$dest = __DIR__ . '/../images/BCP_transparent.png';
if (!file_exists($src)) {
    echo "Source image not found: $src\n";
    exit(1);
}

if (!function_exists('imagecreatefrompng')) {
    echo "GD library not available.\n";
    exit(1);
}

$img = imagecreatefrompng($src);
if (!$img) {
    echo "Failed to load PNG.\n";
    exit(1);
}

imagesavealpha($img, true);
$w = imagesx($img);
$h = imagesy($img);

for ($x = 0; $x < $w; $x++) {
    for ($y = 0; $y < $h; $y++) {
        $rgba = imagecolorat($img, $x, $y);
        $a = ($rgba >> 24) & 0x7F;
        $r = ($rgba >> 16) & 0xFF;
        $g = ($rgba >> 8) & 0xFF;
        $b = $rgba & 0xFF;
        // consider near-white as background
        if ($r >= 240 && $g >= 240 && $b >= 240) {
            // make fully transparent
            imagesetpixel($img, $x, $y, imagecolorallocatealpha($img, 0, 0, 0, 127));
        }
    }
}

if (imagepng($img, $dest)) {
    echo "Created transparent image: $dest\n";
} else {
    echo "Failed to write output file.\n";
}
imagedestroy($img);

return 0;

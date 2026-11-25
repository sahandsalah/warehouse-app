<?php

/*
 * Draws the home-screen icons for the installable app (PWA) into public/icons/.
 * Run once from the project root:  bin\php.cmd bin\make-icons.php
 * A teal square with the white "box" symbol used in the app header.
 */

$out = __DIR__.'/../public/icons';
if (! is_dir($out)) {
    mkdir($out, 0775, true);
}

/** @param float $scale size of the symbol relative to the icon (smaller for "maskable" icons) */
function drawIcon(int $size, float $scale, string $file): void
{
    $img = imagecreatetruecolor($size, $size);
    imagesavealpha($img, true);
    $teal = imagecolorallocate($img, 15, 118, 110);    // #0f766e
    $white = imagecolorallocate($img, 255, 255, 255);
    imagefill($img, 0, 0, $teal);

    $s = $size * $scale;                 // symbol size
    $x0 = ($size - $s) / 2;
    $y0 = ($size - $s) / 2;
    $stroke = max(2, (int) round($s * 0.07));
    imagesetthickness($img, $stroke);

    // Lid: a wide flat rectangle on top.
    $lidH = $s * 0.22;
    imagerectangle($img, (int) $x0, (int) ($y0 + $s * 0.12), (int) ($x0 + $s), (int) ($y0 + $s * 0.12 + $lidH), $white);
    // Body: slightly narrower box below the lid.
    $bx0 = $x0 + $s * 0.07;
    $bx1 = $x0 + $s * 0.93;
    imagerectangle($img, (int) $bx0, (int) ($y0 + $s * 0.12 + $lidH), (int) $bx1, (int) ($y0 + $s * 0.9), $white);
    // Handle slot in the middle of the body.
    $hy = (int) ($y0 + $s * 0.5);
    imageline($img, (int) ($x0 + $s * 0.38), $hy, (int) ($x0 + $s * 0.62), $hy, $white);

    imagepng($img, $file);
    imagedestroy($img);
    echo "wrote $file\n";
}

drawIcon(192, 0.62, "$out/icon-192.png");
drawIcon(512, 0.62, "$out/icon-512.png");
drawIcon(512, 0.48, "$out/icon-maskable-512.png");   // symbol inside the safe zone for round masks
drawIcon(180, 0.62, "$out/apple-touch-icon.png");    // iPhone "Add to Home Screen"
drawIcon(32, 0.70, "$out/favicon-32.png");

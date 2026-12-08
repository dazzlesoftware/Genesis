<?php

declare(strict_types=1);

/**
 * Generates the deterministic, local media of the Genesis Particle Showcase (tests/showcase/fixtures/media/showcase):
 * images with known sizes and aspect ratios (labelled, so a wrong crop or stretch is visible in a screenshot), an SVG,
 * a small PDF. No remote resources. The showcase build adds a short video and audio file of the bundled themes
 * (ShowcaseMedia::VIDEO, ::AUDIO) without copying them into the repository.
 *
 *   php tests/showcase/fixtures/generate.php
 *
 * Needs GD. The files are committed; run it again only to change them.
 */

$root = dirname(__DIR__, 3);
$out = __DIR__ . '/media/showcase';
if (!is_dir($out)) {
    mkdir($out, 0777, true);
}
if (!function_exists('imagecreatetruecolor')) {
    fwrite(STDERR, "GD is needed.\n");
    exit(1);
}

$images = [
    'landscape' => [1600, 900, [51, 102, 255], [20, 40, 120]],
    'portrait' => [800, 1200, [230, 90, 60], [110, 30, 20]],
    'square' => [1000, 1000, [40, 160, 110], [10, 70, 50]],
    'wide' => [2400, 600, [140, 80, 200], [50, 20, 90]],
    'tall' => [500, 1500, [220, 170, 40], [120, 80, 10]],
    'small' => [120, 80, [90, 90, 90], [30, 30, 30]],
    'avatar' => [400, 400, [200, 120, 160], [90, 40, 70]],
    'logo' => [480, 120, [255, 255, 255], [230, 230, 230]],
];

foreach ($images as $name => [$width, $height, $from, $to]) {
    $image = imagecreatetruecolor($width, $height);
    // Vertical gradient.
    for ($y = 0; $y < $height; $y++) {
        $t = $height > 1 ? $y / ($height - 1) : 0;
        $colour = imagecolorallocate($image, (int) round($from[0] + ($to[0] - $from[0]) * $t), (int) round($from[1] + ($to[1] - $from[1]) * $t), (int) round($from[2] + ($to[2] - $from[2]) * $t));
        imageline($image, 0, $y, $width - 1, $y, $colour);
    }
    // A grid every 10 % shows stretching and cropping.
    $line = $name === 'logo' ? imagecolorallocate($image, 200, 200, 200) : imagecolorallocatealpha($image, 255, 255, 255, 90);
    for ($i = 1; $i < 10; $i++) {
        imageline($image, (int) ($width * $i / 10), 0, (int) ($width * $i / 10), $height, $line);
        imageline($image, 0, (int) ($height * $i / 10), $width, (int) ($height * $i / 10), $line);
    }
    // Border and a centred circle (an ellipse means the image was stretched).
    $edge = $name === 'logo' ? imagecolorallocate($image, 51, 102, 255) : imagecolorallocate($image, 255, 255, 255);
    imagerectangle($image, 0, 0, $width - 1, $height - 1, $edge);
    $diameter = (int) (min($width, $height) * 0.5);
    imageellipse($image, intdiv($width, 2), intdiv($height, 2), $diameter, $diameter, $edge);
    // Label: name and size, with GD's built-in font (no font file needed), scaled up.
    $label = strtoupper($name) . " {$width}x{$height}";
    $font = 5;
    $textWidth = imagefontwidth($font) * strlen($label);
    $textHeight = imagefontheight($font);
    $text = imagecreatetruecolor($textWidth, $textHeight);
    imagesavealpha($text, true);
    imagefill($text, 0, 0, imagecolorallocatealpha($text, 0, 0, 0, 127));
    imagestring($text, $font, 0, 0, $label, $name === 'logo' ? imagecolorallocate($text, 51, 102, 255) : imagecolorallocate($text, 255, 255, 255));
    $scale = max(1, (int) floor(min($width * 0.8 / $textWidth, $height * 0.15 / $textHeight)));
    imagecopyresized($image, $text, intdiv($width - $textWidth * $scale, 2), intdiv($height - $textHeight * $scale, 2), 0, 0, $textWidth * $scale, $textHeight * $scale, $textWidth, $textHeight);
    imagedestroy($text);

    $name === 'logo' ? imagepng($image, "{$out}/{$name}.png", 9) : imagejpeg($image, "{$out}/{$name}.jpg", 80);
    imagedestroy($image);
    echo "{$name}\n";
}

file_put_contents("{$out}/logo.svg", <<<'SVG'
<svg xmlns="http://www.w3.org/2000/svg" width="240" height="60" viewBox="0 0 240 60" role="img" aria-label="Showcase logo"><rect width="240" height="60" rx="8" fill="#3366ff"/><circle cx="30" cy="30" r="16" fill="#fff"/><text x="56" y="38" font-family="Arial, sans-serif" font-size="22" fill="#fff">Showcase</text></svg>
SVG . "\n");

// A one-page PDF, written by hand (no library): "Genesis showcase document".
$stream = "BT /F1 18 Tf 72 720 Td (Genesis showcase document) Tj ET";
$objects = [
    '<< /Type /Catalog /Pages 2 0 R >>',
    '<< /Type /Pages /Kids [3 0 R] /Count 1 >>',
    '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 612 792] /Contents 4 0 R /Resources << /Font << /F1 5 0 R >> >> >>',
    '<< /Length ' . strlen($stream) . " >>\nstream\n{$stream}\nendstream",
    '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>',
];
$pdf = "%PDF-1.4\n";
$offsets = [];
foreach ($objects as $i => $object) {
    $offsets[] = strlen($pdf);
    $pdf .= ($i + 1) . " 0 obj\n{$object}\nendobj\n";
}
$xref = strlen($pdf);
$pdf .= "xref\n0 " . (count($objects) + 1) . "\n0000000000 65535 f \n";
foreach ($offsets as $offset) {
    $pdf .= sprintf("%010d 00000 n \n", $offset);
}
$pdf .= "trailer\n<< /Size " . (count($objects) + 1) . " /Root 1 0 R >>\nstartxref\n{$xref}\n%%EOF\n";
file_put_contents("{$out}/document.pdf", $pdf);

echo "done\n";

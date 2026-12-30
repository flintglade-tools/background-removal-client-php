<?php

// Against a rembg server on this machine: php tests/rembg.php photo.jpg
require __DIR__ . '/../vendor/autoload.php';

use Mtownsend\RemoveBg\RemoveBg;

$url = 'https://raw.githubusercontent.com/danielgatis/rembg/main/examples/animal-1.jpg';
$results = [
    'file' => (new RemoveBg())->file($argv[1])->get(),
    'base64' => (new RemoveBg())->base64(base64_encode(file_get_contents($argv[1])))->get(),
    'color' => (new RemoveBg())->file($argv[1])->body(['bg_color' => '81d4fa'])->get(),
    'mask' => (new RemoveBg())->file($argv[1])->body(['channels' => 'alpha'])->get(),
    'url' => (new RemoveBg())->url($url)->get(),
];
foreach ($results as $what => $picture) {
    $size = getimagesizefromstring($picture);
    if (!$size || $size['mime'] !== 'image/png') {
        fwrite(STDERR, "$what: not a PNG\n");
        exit(1);
    }
    echo "$what $size[0]x$size[1] ", strlen($picture), " bytes\n";
}
if (count(array_unique(array_map('md5', $results))) < 3) {
    fwrite(STDERR, "color, mask and cutout should differ\n");
    exit(1);
}

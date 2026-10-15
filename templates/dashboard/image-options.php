<?php
declare(strict_types=1);
$imageFilters = [
    'none' => 'Original', 'clarendon' => 'Clarendon', 'gingham' => 'Gingham', 'juno' => 'Juno', 'lark' => 'Lark', 'ludwig' => 'Ludwig', 'valencia' => 'Valencia',
    'mono' => 'Schwarzweiß', 'noir' => 'Noir', 'sepia' => 'Sepia', 'warm' => 'Warm', 'cool' => 'Kühl', 'vivid' => 'Kräftig',
    'vintage' => 'Vintage', 'soft' => 'Soft', 'matte' => 'Matt', 'cinema' => 'Kino', 'invert' => 'Negativ',
];
$imageAdjustments = ['brightness' => ['Helligkeit', -50, 50], 'contrast' => ['Kontrast', -50, 50], 'saturation' => ['Sättigung', -100, 100], 'warmth' => ['Wärme', -100, 100], 'hue' => ['Farbton', -180, 180], 'sharpness' => ['Schärfe', 0, 100], 'blur' => ['Weichzeichnen', 0, 100], 'vignette' => ['Vignette', 0, 100]];

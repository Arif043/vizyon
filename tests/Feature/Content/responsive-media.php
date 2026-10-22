<?php

declare(strict_types=1);

// Runs inside the isolated sections fixture with its in-memory ORM and private media directory.
$input['elements']['image'] = ['upload' => 'f0', 'alt' => 'Desktop', 'mobile' => ['upload' => 'f1', 'alt' => 'Mobil']];
[$status, $body] = $send($input, ['f0' => $upload('desktop.png'), 'f1' => $upload('mobile.png')], $csrf);
authCheck($status === 200, 'Desktop and mobile images must save atomically: ' . json_encode($body));
$input = $payload($body['data']); $responsive = $input['elements']['image'];
authCheck(count($body['data']['media']) === 2, 'Read responses must expose both optimized variants.');
foreach ([$responsive['mediaId'], $responsive['mobile']['mediaId']] as $id) {
    authCheck(is_file($storage->path($id, 'webp')) && !is_file($storage->path($id, 'source')), 'Every variant keeps only its optimized derivative.');
}
foreach ([['mediaId' => str_repeat('f', 32)], ['upload' => 'f0'], ['mediaId' => $responsive['mediaId'], 'mobile' => $responsive['mobile']]] as $invalid) {
    $bad = $input; $bad['elements']['image']['mobile'] = [...$invalid, 'alt' => 'Mobile Variante'];
    [$status, $error] = $send($bad, [], $csrf);
    authCheck($status === 422 && isset($error['error']['fields']['elements.image.mobile']), 'Forged, missing and nested variant references must fail on the mobile field.');
}
$beforeFiles = glob($directory . '/media/*') ?: [];
$bad = $input; $bad['elements']['image'] = ['upload' => 'f0', 'alt' => 'New', 'mobile' => ['upload' => 'f1', 'alt' => 'Mobile Variante']];
file_put_contents($directory . '/invalid-mobile', 'invalid image');
[$status] = $send($bad, ['f0' => $upload('responsive-rollback.png'),
    'f1' => new \Slim\Psr7\UploadedFile($directory . '/invalid-mobile', 'bad.png', 'image/png', 13)], $csrf);
authCheck($status === 422 && (glob($directory . '/media/*') ?: []) === $beforeFiles, 'An invalid mobile file must discard the staged desktop derivative too.');
$input['elements']['image']['mobile'] = ['upload' => 'f0', 'alt' => 'Neue Mobile-Variante'];
[$status, $body] = $send($input, ['f0' => $upload('mobile-replacement.png')], $csrf);
authCheck($status === 200 && is_file($storage->path($responsive['mediaId'], 'webp'))
    && !is_file($storage->path($responsive['mobile']['mediaId'], 'webp')), 'Mobile replacement deletes only its unreferenced previous file.');
$input = $payload($body['data']); $mobileId = $input['elements']['image']['mobile']['mediaId'];
$input['elements']['image']['mobile'] = null;
[$status, $body] = $send($input, [], $csrf);
authCheck($status === 200 && !is_file($storage->path($mobileId, 'webp')), 'Removing the mobile variant must purge its derivative.');
$input = $payload($body['data']);
authCheck(!isset($input['elements']['image']['mobile']), 'Legacy desktop-only values remain canonical.');
$input['elements']['image'] = null;
[$status, $body] = $send($input, [], $csrf);
authCheck($status === 200 && !is_file($storage->path($responsive['mediaId'], 'webp')), 'Removing the remaining desktop image must purge it.');
$input = $payload($body['data']);

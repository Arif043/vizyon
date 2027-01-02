<?php

declare(strict_types=1);

// Sets up the empty Vizyon of the Docker setup with the example website: test administrator, German, the starting
// texts from content/, an appointment type, two lead magnets, one newsletter sign-up, one application funnel with their own pages, one sales funnel, and one post.
//   docker compose exec app php docker/site/seed.php
// Refuses to run without VIZYON_DEV_USERNAME (compose.yaml) and on an installation that is set up already.

$username = getenv('VIZYON_DEV_USERNAME') ?: '';
$password = getenv('VIZYON_DEV_PASSWORD') ?: '';
if ($username === '' || $password === '') {
    fwrite(STDERR, "Only for the Docker setup: VIZYON_DEV_USERNAME and VIZYON_DEV_PASSWORD come from compose.yaml.\n");
    exit(1);
}

$cookies = tempnam(sys_get_temp_dir(), 'vizyon-seed-');
$csrf = '';
/** Sends one request to the local Apache and returns the `data` of the answer. */
$request = static function (string $method, string $path, array $body = [], array $files = []) use ($cookies, &$csrf): array {
    $curl = curl_init('http://localhost:8080' . $path);
    $headers = ['Accept: application/json', 'X-CSRF-Token: ' . $csrf];
    if ($method === 'POST') {
        $json = json_encode($body === [] ? new stdClass() : $body, JSON_THROW_ON_ERROR);
        if ($files === [] && !isset($body['elements'])) { $headers[] = 'Content-Type: application/json'; $payload = $json; }
        else { $payload = ['payload' => $json]; foreach ($files as $key => $file) $payload[$key] = new CURLFile($file, 'application/pdf', basename($file)); }
        curl_setopt($curl, CURLOPT_POSTFIELDS, $payload);
    }
    curl_setopt_array($curl, [CURLOPT_CUSTOMREQUEST => $method, CURLOPT_HTTPHEADER => $headers, CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 60, CURLOPT_COOKIEFILE => $cookies, CURLOPT_COOKIEJAR => $cookies]);
    $raw = curl_exec($curl);
    $status = curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
    if (!in_array($status, [200, 201, 202], true)) throw new RuntimeException("$method $path: HTTP $status " . substr((string) $raw, 0, 600));
    return json_decode((string) $raw, true, 64, JSON_THROW_ON_ERROR)['data'] ?? [];
};

/** A one-page PDF with a heading and lines of text. */
$pdf = static function (string $name, string $heading, array $lines): string {
    $text = "BT /F1 20 Tf 60 770 Td (" . $heading . ") Tj ET\n";
    foreach ($lines as $index => $line) $text .= 'BT /F1 12 Tf 60 ' . (730 - $index * 22) . ' Td (' . $line . ") Tj ET\n";
    $objects = ['<</Type/Catalog/Pages 2 0 R>>', '<</Type/Pages/Kids[3 0 R]/Count 1>>',
        '<</Type/Page/Parent 2 0 R/MediaBox[0 0 595 842]/Contents 4 0 R/Resources<</Font<</F1 5 0 R>>>>>>',
        '<</Length ' . strlen($text) . ">>\nstream\n" . $text . "endstream", '<</Type/Font/Subtype/Type1/BaseFont/Helvetica>>'];
    $body = "%PDF-1.4\n"; $offsets = [];
    foreach ($objects as $index => $object) { $offsets[] = strlen($body); $body .= ($index + 1) . " 0 obj\n$object\nendobj\n"; }
    $xref = strlen($body);
    $body .= "xref\n0 6\n0000000000 65535 f \n";
    foreach ($offsets as $offset) $body .= sprintf("%010d 00000 n \n", $offset);
    $body .= "trailer\n<</Size 6/Root 1 0 R>>\nstartxref\n$xref\n%%EOF\n";
    $file = sys_get_temp_dir() . '/' . $name;
    file_put_contents($file, $body);
    return $file;
};

/** Saves one lead magnet with its own page and returns its id. */
$offer = static function (array $values, string $file) use ($request): string {
    $saved = $request('POST', '/api/v1/admin/funnels/settings', ['version' => 0, 'locale' => 'de-DE', 'requiresEmail' => true, 'published' => true,
        'consentText' => 'Wir nutzen deine E-Mail-Adresse, um dir den Link zum Download zu senden.',
        'newsletterText' => 'Ja, ich möchte weitere E-Mails von Klarwerk zum Thema bekommen. Abmelden geht jederzeit.', ...$values], ['file' => $file]);
    foreach ($request('GET', '/api/v1/admin/funnels/settings')['funnels'] as $row) if ($row['title'] === $values['title']) return $row['id'];
    throw new RuntimeException('The saved lead magnet is missing: ' . substr(json_encode($saved), 0, 300));
};

/** Saves one page of a funnel: template, address, contents and deviations per hook. */
$page = static function (string $id, string $role, array $input, array $files = []) use ($request): void {
    $current = array_column($request('GET', '/api/v1/admin/funnels?days=30')['funnels'], null, 'id')[$id]
        ?? throw new RuntimeException('The funnel of the page is missing.');
    $request('POST', "/api/v1/admin/funnels/$id/pages/$role?days=30", ['version' => $current['version'], ...$input], $files);
};

/** Rebuilds a funnel's diagram: sources, the offers after signing up and confirming, the goal and the follow-up e-mails. */
$funnel = static function (string $id, array $sources, array $thanks, array $mails, array $welcome = []) use ($request): void {
    $current = null;
    foreach ($request('GET', '/api/v1/admin/funnels?days=30')['funnels'] as $row) if ($row['id'] === $id) $current = $row;
    if ($current === null) throw new RuntimeException('The funnel of the lead magnet is missing.');
    $nodes = []; $edges = $current['edges'];
    foreach ($current['nodes'] as $node) {
        if ($node['type'] === 'welcome') $node['settings'] = [...$node['settings'], ...$welcome];
        if ($node['type'] === 'thanks') $node['settings'] = [...$node['settings'], ...$thanks];
        if (!in_array($node['type'], ['goal', 'mail'], true)) $nodes[] = array_diff_key($node, ['fixed' => true]);
    }
    foreach ($sources as $index => [$title, $kind, $target]) {
        $key = 's' . substr(hash('sha256', $id . $target), 0, 8);
        $nodes[] = ['id' => $key, 'type' => 'source', 'title' => $title, 'x' => 40, 'y' => 220 + $index * 140, 'settings' => ['kind' => $kind, 'target' => $target]];
        $edges[] = ['from' => $key, 'to' => 'optin'];
    }
    $nodes[] = ['id' => 'goal', 'type' => 'goal', 'title' => 'Erstgespräch', 'x' => 1340, 'y' => 40, 'settings' => ['url' => '/termin']];
    $edges[] = ['from' => 'thanks', 'to' => 'goal'];
    // The follow-up refers to reusable e-mails of the area "E-Mails".
    foreach ($mails as $index => $mail) {
        [$day, $subject, $body] = $mail;
        $email = $request('POST', '/api/v1/admin/emails', ['name' => mb_substr($current['name'] . ': ' . $subject, 0, 120), 'subject' => $subject, 'body' => $body, 'link' => $mail[3] ?? ''])['id'];
        $nodes[] = ['id' => "m$index", 'type' => 'mail', 'title' => "Tag $day: $subject", 'x' => 1340 + $index * 300, 'y' => 320,
            'settings' => ['day' => $day, 'email' => $email]];
        $edges[] = ['from' => $index === 0 ? 'thanks' : 'm' . ($index - 1), 'to' => "m$index"];
    }
    $request('POST', "/api/v1/admin/funnels/$id?days=30", ['version' => $current['version'], 'nodes' => $nodes, 'edges' => $edges]);
};

try {
    $csrf = $request('GET', '/api/v1/auth/session')['csrfToken'];
    $request('POST', '/api/v1/auth/setup', ['username' => $username, 'password' => $password, 'fullName' => 'Test Admin', 'tablePrefix' => '']);
    $csrf = $request('GET', '/api/v1/auth/session')['csrfToken'];
    $csrf = $request('POST', '/api/v1/auth/login', ['username' => $username, 'password' => $password])['csrfToken'];
    $request('POST', '/api/v1/admin/general/presentation', ['language' => 'de-DE', 'languages' => ['de-DE'],
        'timezone' => 'Europe/Berlin', 'dateFormat' => 'iso', 'timeFormat' => '24h']);
    echo "Administrator $username angelegt, Sprache Deutsch.\n";

    passthru('cd ' . escapeshellarg(__DIR__) . ' && php /app/bin/vizyon content:import --apply', $status);
    if ($status !== 0) throw new RuntimeException('Der Import der Startinhalte ist fehlgeschlagen.');

    $types = $request('POST', '/api/v1/admin/appointments/types', ['version' => 0, 'duration' => 30, 'leadMinutes' => 60, 'windowDays' => 30, 'position' => 0, 'location' => 'Telefon', 'active' => true,
        'texts' => ['de-DE' => ['name' => 'Erstgespräch', 'description' => '30 Minuten am Telefon, kostenlos.']]])['types'];
    foreach ([1, 2, 3, 4, 5] as $weekday) foreach (['10:00', '14:00'] as $start) {
        $request('POST', '/api/v1/admin/appointments/slots', ['weekday' => $weekday, 'start' => $start, 'typeId' => $types[0]['id']]);
    }
    echo "Terminart Erstgespräch mit Terminen Montag bis Freitag.\n";

    $checklist = $offer(['title' => 'Checkliste Website-Start', 'description' => 'Zehn Punkte, die vor dem Start einer Website stehen sollten.',
        // Two hooks: the first shows the page as it is, the second deviates with its own texts.
        'hooks' => [['name' => 'Zehn Punkte', 'temperature' => 'warm', 'channelText' => "Kurz vor dem Website-Start? Meine Checkliste mit zehn Punkten liegt für dich bereit."],
            ['name' => 'Keine Anfragen', 'temperature' => 'cold', 'channelText' => "Deine Website ist online, aber das Telefon bleibt still? Meist liegt es an drei Dingen."]]],
        $pdf('checkliste-website-start.pdf', 'Checkliste Website-Start', ['1. Ziel der Website in einem Satz', '2. Ein Angebot je Seite',
            '3. Startseite, Angebot, Ueber uns, Kontakt, Impressum', '4. Texte in der Sprache der Kunden', '5. Ein klarer naechster Schritt je Seite',
            '6. Ladezeit unter zwei Sekunden', '7. Lesbar auf dem Handy', '8. Impressum und Datenschutz', '9. Eine Messung der Anfragen', '10. Ein Termin fuer die erste Ueberarbeitung']));
    $template = $offer(['title' => 'Vorlage Angebots-E-Mail', 'description' => 'Eine E-Mail, mit der du ein Angebot nachfasst, ohne zu drängen.'],
        $pdf('vorlage-angebots-e-mail.pdf', 'Vorlage Angebots-E-Mail', ['Betreff: Kurze Frage zu meinem Angebot', '', 'Hallo [Name],',
            'vor einer Woche habe ich dir mein Angebot geschickt.', 'Passt es so, oder soll ich etwas aendern?', 'Ein kurzes Ja oder Nein genuegt mir.', '', 'Viele Gruesse']));
    $hooks = array_column(array_column($request('GET', '/api/v1/admin/funnels?days=30')['funnels'], null, 'id')[$checklist]['nodes'], null, 'id')['optin']['settings']['hooks'];
    $page($checklist, 'optin', ['path' => '/checkliste', 'seoTitle' => 'Checkliste Website-Start · Klarwerk', 'seoDescription' => 'Zehn Punkte vor dem Website-Start, kostenlos als PDF.',
        'values' => ['eyebrow' => 'Kostenlose Checkliste', 'heading' => 'Zehn Punkte vor dem Website-Start',
            'intro' => 'Die Checkliste zeigt auf einer Seite, was vor dem Start stehen sollte, damit die Website Anfragen bringt.',
            'contents' => "Ziel und Angebot der Website\nDie fünf Seiten, die jede Website braucht\nWas vor dem Start rechtlich stehen muss", 'facts' => 'PDF, eine Seite'],
        'variants' => [$hooks[1]['id'] => ['heading' => 'Deine Website ist online, aber niemand meldet sich?', 'intro' => 'Prüfe mit zehn Punkten, woran es liegt.']]]);
    $page($template, 'optin', ['path' => '/vorlage', 'seoTitle' => 'Vorlage Angebots-E-Mail · Klarwerk', 'seoDescription' => 'Eine E-Mail zum Nachfassen von Angeboten, kostenlos als PDF.',
        'values' => ['eyebrow' => 'Kostenlose Vorlage', 'heading' => 'Angebote nachfassen, ohne zu drängen',
            'intro' => 'Eine kurze E-Mail zum Kopieren: freundlich, klar und mit einem einzigen nächsten Schritt.',
            'contents' => "Betreff, der geöffnet wird\nDrei Sätze, die genügen\nDer richtige Zeitpunkt", 'facts' => 'PDF, eine Seite']]);
    echo "Zwei Lead-Magnete mit eigener Seite: /checkliste und /vorlage.\n";

    $funnel($checklist, [['LinkedIn', 'link', 'linkedin'], ['Startseite', 'page', '/'], ['Ratgeber: Website-Start', 'page', '/ratgeber/drei-fehler-beim-website-start']],
        ['heading' => 'Sollen wir deine Website gemeinsam durchgehen?', 'text' => 'Im Erstgespräch gehen wir die Checkliste an deiner Website durch. 30 Minuten, kostenlos.', 'label' => 'Erstgespräch buchen'],
        [[0, 'Deine Checkliste und der wichtigste Punkt', "Hallo,\n\ndanke für dein Interesse an „{title}“. Wenn du nur einen Punkt umsetzt, nimm Punkt 2: ein Angebot je Seite.\n\nViele Grüße\nKlarwerk"],
         [2, 'Der häufigste Fehler beim Website-Start', "Hallo,\n\ndie meisten Websites starten ohne klaren nächsten Schritt. Besucher lesen und gehen wieder.\n\nWenn du magst, sehen wir uns deine Seite gemeinsam an: {link}\n\nViele Grüße\nKlarwerk", '/termin']]);
    $funnel($template, [['Newsletter', 'link', 'newsletter']],
        ['heading' => 'Mehr Angebote, die angenommen werden?', 'text' => 'Im Erstgespräch sehen wir uns an, wie deine Website dir die Vorarbeit abnimmt.', 'label' => 'Erstgespräch buchen'],
        [[1, 'So setzt du die Vorlage ein', "Hallo,\n\nschick die E-Mail aus „{title}“ sieben Tage nach deinem Angebot, nicht früher.\n\nViele Grüße\nKlarwerk"]]);
    echo "Funnels eingerichtet: Quellen, Angebot auf der Dankeseite, Ziel /termin und Follow-up-E-Mails.\n";

    (require __DIR__ . '/seed-newsletter.php')($request, $funnel, $page);
    (require __DIR__ . '/seed-application.php')($request, $page);
    (require __DIR__ . '/seed-sale.php')($request, $checklist, $page);

    $post = $request('POST', '/api/v1/posts?pageKey=guide&locale=de-DE', ['body' => "Viele Websites gehen online und bringen keine Anfragen. Meist liegt es an drei Dingen.\n\n"
        . "Erstens fehlt ein klares Angebot. Zweitens gibt es mehrere Ziele je Seite. Drittens fehlt der nächste Schritt.\n\nDie Checkliste unten hilft, alle drei zu vermeiden.",
        'elements' => ['title' => 'Drei Fehler beim Website-Start', 'excerpt' => 'Warum viele Websites keine Anfragen bringen.', 'download' => $checklist]]);
    echo 'Beitrag im Ratgeber: ' . ($post['post']['slug'] ?? $post['slug'] ?? '?') . "\n";

    // The start page embeds the form for the second hook, so its sign-ups count there.
    $hookId = '';
    foreach ($request('GET', '/api/v1/admin/funnels?days=30')['funnels'] as $entry) {
        if ($entry['id'] === $checklist) $hookId = array_column($entry['nodes'], null, 'id')['optin']['settings']['hooks'][1]['id'];
    }

    (require __DIR__ . '/seed-costs.php')($request, $checklist);
    (require __DIR__ . '/seed-chain.php')($request, $checklist, $template);

    (require __DIR__ . '/seed-landing.php')($request, $offer, $pdf, $page);

    $home = $request('GET', '/api/v1/admin/content/home?locale=de-DE');
    $request('POST', '/api/v1/admin/content/home/sections/offer?locale=de-DE', ['version' => $home['values']['version'], 'schemaHash' => $home['schemaHash'],
        'elements' => ['heading' => 'Checkliste zum Website-Start', 'text' => 'Zehn Punkte, die vor dem Start einer Website stehen sollten. Kostenlos, als PDF.', 'download' => "$checklist:$hookId"]]);
    echo "Startseite zeigt die Checkliste. Anmeldung: /admin mit VIZYON_DEV_USERNAME und VIZYON_DEV_PASSWORD aus compose.yaml.\n";
} catch (Throwable $error) {
    fwrite(STDERR, $error->getMessage() . "\n");
    exit(1);
} finally {
    unlink($cookies);
}

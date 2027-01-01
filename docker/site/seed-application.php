<?php

declare(strict_types=1);

// The application part of seed.php: "Website-Projekt anfragen" with a case study page /projekt, questions and preparation.

/** @param Closure $request the API client of seed.php */
return static function (Closure $request, Closure $page): void {
    $email = $request('POST', '/api/v1/admin/emails', ['name' => 'Website-Projekt: Noch nicht beworben', 'subject' => 'Passt ein Projekt zu dir?',
        'body' => "Hallo,\n\ndu hast dir die Fallstudie angesehen. Wenn deine Website ähnlich mehr Anfragen bringen soll, beantworte drei kurze Fragen: die Bewerbung dauert zwei Minuten.\n\nViele Grüße\nKlarwerk", 'link' => ''])['id'];
    $request('POST', '/api/v1/admin/funnels/settings', ['version' => 0, 'locale' => 'de-DE', 'application' => true, 'published' => true, 'requiresEmail' => true,
        'title' => 'Website-Projekt anfragen', 'description' => 'Wie ein Handwerksbetrieb mit einer neuen Website dreimal so viele Anfragen bekam.',
        'consentText' => 'Wir nutzen deine Angaben, um dir die Fallstudie zu schicken und deine Anfrage zu bearbeiten.',
        'newsletterText' => 'Ja, erinnert mich per E-Mail, falls ich mich noch nicht beworben habe. Abmelden geht jederzeit.',
        'series' => ['enabled' => true, 'stopOnBooking' => true, 'mails' => [['day' => 2, 'email' => $email]]]]);
    $current = null;
    foreach ($request('GET', '/api/v1/admin/funnels?days=30')['funnels'] as $row) if ($row['name'] === 'Website-Projekt anfragen') $current = $row;
    if ($current === null) throw new RuntimeException('The application funnel is missing.');
    $question = static fn (string $id, string $label, string $kind, array $more = []): array => ['id' => $id, 'label' => $label, 'kind' => $kind, 'required' => true, ...$more];
    $application = [...array_diff_key($current['application'], ['won' => 1, 'services' => 1, 'appointments' => 1]), 'questions' => [
        $question('b1000001', 'Was soll deine neue Website erreichen?', 'text'),
        $question('b1000002', 'Welches Budget hast du in Euro?', 'number', ['min' => 2000]),
        $question('b1000003', 'Wann soll die Website online sein?', 'choice', ['options' => ['In den nächsten 3 Monaten', 'Dieses Jahr', 'Ich schaue mich nur um'], 'fit' => ['In den nächsten 3 Monaten', 'Dieses Jahr']]),
    ]];
    $request('POST', "/api/v1/admin/funnels/{$current['id']}?days=30", ['version' => $current['version'], 'nodes' => array_map(static fn (array $node): array => array_diff_key($node, ['fixed' => true]), $current['nodes']),
        'edges' => $current['edges'], 'application' => $application]);
    $page($current['id'], 'optin', ['path' => '/projekt', 'seoTitle' => 'Website-Projekt anfragen · Klarwerk', 'seoDescription' => 'Fallstudie und Bewerbung für ein Website-Projekt.',
        'values' => ['eyebrow' => 'Fallstudie', 'heading' => 'Dreimal so viele Anfragen in vier Monaten',
            'intro' => 'Ein Malerbetrieb hatte eine schöne Website, aber kaum Anfragen. Wir haben ein Angebot je Seite und einen klaren nächsten Schritt gebaut.',
            'contents' => "Die Ausgangslage\nWas wir geändert haben\nDie Zahlen nach vier Monaten", 'facts' => 'Für Projekte ab 2.000 Euro']]);
    echo "Bewerbungs-Funnel \"Website-Projekt anfragen\" mit Fallstudie unter /projekt.\n";
};

<?php

declare(strict_types=1);

namespace Vizyon\Feature\General\Service;

use DateTimeZone;
use Throwable;
use Vizyon\Feature\Auth\Model\User;
use Vizyon\Feature\General\Model\MailTexts;
use Vizyon\Shared\Http\ApiException;

/** Serves the e-mail texts to the editor and the effective texts and website time zone to the mails. */
final class MailTextService
{
    /** Reads the website settings; public requests and the mail worker use them read-only. */
    public function __construct(private GeneralService $general) {}

    /** Returns the effective texts of a website locale. */
    public function texts(string $locale): array
    {
        $language = MailTexts::language($locale);
        return MailTexts::effective($language, $this->general->get()->mailTexts());
    }

    /** Returns the website's time zone for dates in e-mails, UTC while none is set. */
    public function zone(): DateTimeZone
    {
        try { return new DateTimeZone($this->general->get()->presentation()['timezone'] ?? 'UTC'); }
        catch (Throwable) { return new DateTimeZone('UTC'); }
    }

    /** Editor state: the mails, the text languages the website uses, current texts and defaults. */
    public function read(): array
    {
        $stored = $this->general->get()->mailTexts(); $languages = $this->languages(); $texts = []; $defaults = [];
        foreach ($languages as $language) {
            $texts[$language['code']] = MailTexts::effective($language['code'], $stored);
            $defaults[$language['code']] = MailTexts::defaults($language['code']);
        }
        return ['languages' => $languages, 'mails' => MailTexts::catalog(), 'texts' => $texts, 'defaults' => $defaults];
    }

    /** Validates and stores one language's texts. */
    public function save(User $actor, mixed $input): array
    {
        $language = is_array($input) ? ($input['language'] ?? null) : null;
        if (!is_string($language) || !isset(MailTexts::LANGUAGES[$language])) {
            throw new ApiException(422, 'invalid_mail_texts', 'Bitte die Sprache der Texte mitsenden.');
        }
        $this->general->saveMailTexts($actor, $language, MailTexts::validate($input['texts'] ?? null, $language));
        return $this->read();
    }

    /** German and/or English, depending on the website languages; both before the website has languages. */
    private function languages(): array
    {
        $locales = $this->general->get()->presentation()['languages'] ?? [];
        $codes = $locales === [] ? array_keys(MailTexts::LANGUAGES) : array_values(array_unique(array_map(MailTexts::language(...), $locales)));
        $default = MailTexts::language($this->general->get()->presentation()['language'] ?? 'de-DE');
        usort($codes, static fn (string $a, string $b): int => ($b === $default) <=> ($a === $default));
        return array_map(static fn (string $code): array => ['code' => $code, 'label' => MailTexts::LANGUAGES[$code],
            'locales' => array_values(array_filter($locales, static fn (string $locale): bool => MailTexts::language($locale) === $code))], $codes);
    }
}

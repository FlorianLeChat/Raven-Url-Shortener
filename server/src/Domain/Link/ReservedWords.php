<?php

declare(strict_types=1);

namespace App\Domain\Link;

/**
 * Finds the reserved word a custom slug holds, written as it is, cut by dashes, glued to other words or disguised with
 *  characters that look like its letters.
 *
 * @author Claude
 */
final class ReservedWords
{
    /**
     * Length from which a reserved word is searched anywhere in a slug, as `paypal` in `paypallogin`: a shorter one
     *  shows up inside too many words.
     *
     * @author Claude
     */
    private const int MIN_SEARCHED_LENGTH = 6;

    /**
     * Length from which a reserved word is recognized with look-alike characters: `up5` must not pass for `ups`.
     *
     * @author Claude
     */
    private const int MIN_DISGUISED_LENGTH = 4;

    /**
     * Reserved words long enough to be searched anywhere, but which other words hold: `support` in `supporters`,
     *  `signin` in `designing`, `revolut` in `revolution`. They are only refused as whole words.
     *
     * @author Claude
     */
    private const array COMMON_WORDS = [
        'account', 'amende', 'amendes', 'banque', 'compte', 'connexion', 'discord', 'paiement', 'payment', 'revolut',
        'secure', 'security', 'signin', 'support', 'verification', 'verify'
    ];

    /**
     * Words harmless alone, which phishing glues to a brand: `appleid`, `mondhl`, `cpamservice`.
     *
     * @author Claude
     */
    private const array COMPANION_WORDS = [
        'alert', 'client', 'clients', 'colis', 'facture', 'help', 'id', 'info', 'infos', 'livraison', 'mes', 'mon', 'my',
        'online', 'pay', 'service', 'services', 'suivi', 'update'
    ];

    /**
     * Characters of a slug that pass for a letter, by letter. An uppercase `I` passes for an `l`.
     *
     * @author Claude
     */
    private const array LOOK_ALIKES = [
        'a' => '4', 'b' => '8', 'e' => '3', 'g' => '9', 'i' => '1', 'l' => '1I', 'o' => '0', 's' => '5', 't' => '7',
        'z' => '2'
    ];

    /**
     * Pairs of letters of a slug that pass for a single one, by letter.
     *
     * @author Claude
     */
    private const array LOOK_ALIKE_PAIRS = ['m' => 'rn', 'w' => 'vv'];

    /**
     * Writes the pattern matching a character of a reserved word, in both cases.
     *
     * @author Claude
     */
    private static function buildCharacter(string $character, bool $isDisguised): string
    {
        $lookAlikes = $isDisguised ? self::LOOK_ALIKES[$character] ?? '' : '';
        $class = '[' . $character . strtoupper($character) . $lookAlikes . ']';
        $pair = $isDisguised ? self::LOOK_ALIKE_PAIRS[$character] ?? null : null;

        return $pair !== null ? '(?:' . $class . '|' . $pair . ')' : $class;
    }

    /**
     * Writes the pattern matching a word made of letters and digits, look-alike characters included when it is long
     *  enough.
     *
     * @author Claude
     */
    private static function buildWord(string $word): string
    {
        $isDisguised = strlen($word) >= self::MIN_DISGUISED_LENGTH;

        return implode('', array_map(
            static fn (string $character): string => self::buildCharacter($character, $isDisguised),
            str_split($word)
        ));
    }

    /**
     * Lists the parts of the slug between its dashes, and the words its neighbouring parts make once joined:
     *  `la-poste-colis` gives `la`, `laposte`, `lapostecolis`, `poste`...
     *
     * @return string[]
     *
     * @author Claude
     */
    private static function listWords(string $slug): array
    {
        $words = [];
        $parts = explode('-', $slug);

        foreach (array_keys($parts) as $start) {
            $word = '';

            foreach (array_slice($parts, $start) as $part) {
                $word .= $part;
                $words[] = $word;
            }
        }

        return $words;
    }

    /**
     * Keeps the reserved words found somewhere in the slug once the dashes are out, a handful at most: only these go
     *  through the pattern of findWhole(), which a list of hundreds of words would make too large for PCRE.
     *
     * @param string[] $reservedWords
     * @return string[]
     *
     * @author Claude
     */
    private static function listPresent(string $slug, array $reservedWords): array
    {
        $joinedSlug = str_replace('-', '', $slug);

        return array_filter(
            $reservedWords,
            static fn (string $reservedWord): bool
                => preg_match('/' . self::buildWord($reservedWord) . '/', $joinedSlug) === 1
        );
    }

    /**
     * Finds the reserved word a word of the slug is made of, alone or glued to other reserved or companion words, as
     *  `apple` in `applelogin`.
     *
     * @param string[] $presentWords
     *
     * @author Claude
     */
    private static function findWhole(string $slug, array $presentWords): ?string
    {
        $reserved = implode('|', array_map(self::buildWord(...), $presentWords));
        $companions = implode('|', array_map(self::buildWord(...), self::COMPANION_WORDS));
        $pattern = "/^(?:$companions)*($reserved)(?:$reserved|$companions)*$/D";

        foreach (self::listWords($slug) as $word) {
            if (preg_match($pattern, $word, $matches) === 1) {
                return array_find(
                    $presentWords,
                    static fn (string $reservedWord): bool
                        => preg_match('/^' . self::buildWord($reservedWord) . '$/D', $matches[1]) === 1
                );
            }
        }

        return null;
    }

    /**
     * Finds the long word among those present, which is refused anywhere in the slug, the common ones left aside.
     *
     * @param string[] $presentWords
     *
     * @author Claude
     */
    private static function findInside(array $presentWords): ?string
    {
        return array_find(
            $presentWords,
            static fn (string $reservedWord): bool => strlen($reservedWord) >= self::MIN_SEARCHED_LENGTH
                && !in_array($reservedWord, self::COMMON_WORDS, true)
        );
    }

    /**
     * Finds the reserved word the slug holds, null when it holds none.
     *
     * @param string[] $reservedWords Words in lowercase, letters and digits only (see LinkSettings::$reservedSlugs).
     *
     * @author Claude
     */
    public static function find(string $slug, array $reservedWords): ?string
    {
        $presentWords = self::listPresent($slug, $reservedWords);

        if ($presentWords === []) {
            return null;
        }

        return self::findWhole($slug, $presentWords) ?? self::findInside($presentWords);
    }
}
